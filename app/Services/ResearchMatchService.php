<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\LecturerProfile;
use App\Models\Work;
use App\Repositories\MaestroRepository;
use App\Repositories\SdgRepository;
use App\Support\SdgKeywords;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Riset Match: mencari dosen yang cocok diajak berkolaborasi. Topik yang bisa dipilih adalah 17 SDG.
 * Sebuah karya masuk suatu SDG bila admin menandainya dengan SDG itu atau judulnya memuat matching
 * words SDG tersebut (SdgKeywords). Kata kunci bebas (dipisah koma) dicocokkan dari awal kata di judul,
 * catatan road map, dan keywords artikel; saran kata kunci diambil dari keywords artikel itu.
 * Hanya dosen publik dan karya penelitian/PkM yang ikut.
 *
 * Skor (0-100) = 75% bukti + 25% fokus. Bukti: tiap SDG atau kata kunci bernilai penuh bila ada
 * 3 karya yang cocok (1 karya = sepertiga); bila SDG dan kata kunci dipilih bersama, SDG berbobot 70%.
 * Fokus: porsi karya dosen (sesuai filter jenis) yang cocok dengan salah satu pilihan.
 * Indeksnya di-cache; perubahan dosen, karya, dan impor menghapus cache ini.
 */
class ResearchMatchService
{
    public const CACHE_KEY = 'riset-match.index.v5';

    private const CACHE_SECONDS = 3600;

    private const MAX_RESULTS = 12;

    private const MIN_SCORE_PERCENT = 20;

    private const MAX_KEYWORDS = 12;

    private const MAX_KEYWORD_SUGGESTIONS = 8;

    /** Keywords baru disarankan bila dipakai sedikitnya sekian karya, supaya yang muncul memang umum. */
    private const MIN_SUGGESTION_WORKS = 2;

    /** Jumlah karya yang cocok agar satu SDG atau kata kunci bernilai penuh. */
    private const FULL_EVIDENCE_WORKS = 3;

    private const EVIDENCE_WEIGHT = 0.75;

    private const SDG_WEIGHT_WITH_KEYWORDS = 0.7;

    /** Kata yang paling sering cocok, ditampilkan sebagai alasan kecocokan per SDG. */
    private const SHOWN_WORDS = 3;

    private const STOPWORDS = [
        'dengan', 'untuk', 'pada', 'dalam', 'yang', 'dari', 'dan', 'atau', 'terhadap', 'melalui', 'antara',
        'sebagai', 'oleh', 'serta', 'studi', 'kasus', 'analisis', 'pengaruh', 'penerapan', 'pengembangan',
        'perancangan', 'pelatihan', 'pendampingan', 'penyuluhan', 'sosialisasi', 'kelompok', 'keahlian',
        'berbasis', 'based', 'with', 'using', 'from', 'that', 'this', 'their', 'into', 'toward', 'towards',
        'between', 'through', 'study', 'analysis', 'effect', 'effects', 'development', 'evaluation',
        'review', 'literature', 'approach', 'case', 'model', 'system', 'application', 'design',
        'implementation', 'framework', 'supporting', 'assessment', 'field', 'applications',
        'menggunakan', 'meningkatkan', 'peningkatan', 'upaya', 'bagi', 'the', 'and', 'for',
        'training', 'workshop', 'sdgs', 'sdg',
    ];

    public function __construct(
        private readonly MaestroRepository $maestro,
        private readonly SdgRepository $sdgs,
    ) {}

    /**
     * @param  array{sdgs?: array<int, int|string>|null, q?: string|null, kind?: string|null, prodi?: string|null, new_only?: bool}  $filters
     * @return array<string, mixed>|null null bila $slug diberikan tetapi dosennya tidak ada atau tidak publik.
     *                                   Tanpa $slug (pencarian umum) semua dosen publik ikut dan tidak ada rekomendasi awal.
     */
    public function search(?string $slug, array $filters): ?array
    {
        $index = $this->index();
        $me = null;
        if ($slug !== null) {
            $me = collect($index['people'])->firstWhere('slug', $slug);
            if ($me === null) {
                return null;
            }
        }

        $sdgs = $this->cleanSdgs($filters['sdgs'] ?? []);
        $keywords = $this->terms((string) ($filters['q'] ?? ''));
        $kind = $filters['kind'] ?? null;
        $prodi = (string) ($filters['prodi'] ?? '');
        $newOnly = (bool) ($filters['new_only'] ?? false);

        $myWorkIds = $me === null ? [] : array_flip(array_column($me['works'], 'id'));
        $results = [];

        if ($sdgs !== [] || $keywords !== []) {
            foreach ($index['people'] as $person) {
                if (($me !== null && $person['id'] === $me['id']) || ($prodi !== '' && $person['prodi'] !== $prodi)) {
                    continue;
                }

                $collaborated = $myWorkIds !== [] && array_filter($person['works'], fn (array $work): bool => isset($myWorkIds[$work['id']])) !== [];
                if ($newOnly && $collaborated) {
                    continue;
                }

                $works = array_values($kind !== null ? array_filter($person['works'], fn (array $work): bool => $work['kind'] === $kind) : $person['works']);
                $match = $this->score($works, $sdgs, $keywords);
                if ($match === null || $match['score'] < self::MIN_SCORE_PERCENT) {
                    continue;
                }

                $results[] = [
                    'score' => $match['score'],
                    'matched' => $match['labels'],
                    'matched_works' => $match['matched_works'],
                    'collab' => $collaborated,
                    'works' => $match['samples'],
                    'slug' => $person['slug'],
                    'name' => $person['name'],
                    'rank' => $person['rank'],
                    'prodi' => $person['prodi'],
                    'photo' => $person['photo'] === null ? null : asset($person['photo']),
                    'initials' => $person['initials'],
                    'h_index' => $person['h'],
                    'scopus_docs' => $person['docs'],
                    'citations' => $person['citations'],
                    'work_count' => count($works),
                ];
            }

            usort($results, fn (array $a, array $b): int => [$b['score'], $b['matched_works'], $b['h_index']] <=> [$a['score'], $a['matched_works'], $a['h_index']]);
        }

        return [
            'topics' => $this->topics($index['lecturersPerSdg']),
            'suggested' => $me === null ? [] : $this->suggested($me),
            'keyword_suggestions' => $this->keywordSuggestions($index['people'], $sdgs, $keywords, $kind),
            'programs' => $index['programs'],
            'count' => count($results),
            'results' => array_slice($results, 0, self::MAX_RESULTS),
        ];
    }

    /**
     * Skor kecocokan satu dosen, atau null bila tidak ada karya yang cocok sama sekali.
     *
     * @param  array<int, array<string, mixed>>  $works
     * @param  array<int, int>  $sdgs
     * @param  array<int, string>  $keywords
     * @return array{score: int, matched_works: int, labels: array<int, string>, samples: array<int, array{title: string, year: int, kind: string}>}|null
     */
    private function score(array $works, array $sdgs, array $keywords): ?array
    {
        if ($works === []) {
            return null;
        }

        $sdgHits = array_fill_keys($sdgs, 0);
        $sdgWords = array_fill_keys($sdgs, []);
        $keywordHits = array_fill_keys($keywords, 0);
        $perWork = [];

        foreach ($works as $i => $work) {
            $hits = 0;
            foreach ($sdgs as $number) {
                if (isset($work['sdgs'][$number])) {
                    $sdgHits[$number]++;
                    $hits++;
                    foreach ($work['sdgs'][$number] as $word) {
                        $sdgWords[$number][$word] = ($sdgWords[$number][$word] ?? 0) + 1;
                    }
                }
            }
            foreach ($keywords as $keyword) {
                if ($this->containsTerm($work['text'], $keyword)) {
                    $keywordHits[$keyword]++;
                    $hits++;
                }
            }
            $perWork[$i] = $hits;
        }

        $matchedWorks = count(array_filter($perWork));
        if ($matchedWorks === 0) {
            return null;
        }

        $evidence = fn (array $hits): float => array_sum(array_map(fn (int $n): float => min(1, $n / self::FULL_EVIDENCE_WORKS), $hits)) / count($hits);
        $coverage = match (true) {
            $keywords === [] => $evidence($sdgHits),
            $sdgs === [] => $evidence($keywordHits),
            default => self::SDG_WEIGHT_WITH_KEYWORDS * $evidence($sdgHits) + (1 - self::SDG_WEIGHT_WITH_KEYWORDS) * $evidence($keywordHits),
        };
        $focus = $matchedWorks / count($works);

        $labels = [];
        foreach ($sdgs as $number) {
            if ($sdgHits[$number] > 0) {
                arsort($sdgWords[$number]);
                $words = array_slice(array_map('strval', array_keys($sdgWords[$number])), 0, self::SHOWN_WORDS);
                $labels[] = 'SDG '.$number.($words === [] ? '' : ': '.implode(', ', $words));
            }
        }
        foreach ($keywords as $keyword) {
            if ($keywordHits[$keyword] > 0) {
                $labels[] = $keyword;
            }
        }

        return [
            'score' => (int) round(100 * (self::EVIDENCE_WEIGHT * $coverage + (1 - self::EVIDENCE_WEIGHT) * $focus)),
            'matched_works' => $matchedWorks,
            'labels' => $labels,
            'samples' => $this->sampleWorks($works, $perWork),
        ];
    }

    /**
     * Hingga 2 karya yang paling banyak cocok dengan pilihan, terbaru dulu.
     *
     * @param  array<int, array<string, mixed>>  $works
     * @param  array<int, int>  $hitsPerWork
     * @return array<int, array{title: string, year: int, kind: string}>
     */
    private function sampleWorks(array $works, array $hitsPerWork): array
    {
        $scored = [];
        foreach ($works as $i => $work) {
            if ($hitsPerWork[$i] > 0) {
                $scored[] = ['count' => $hitsPerWork[$i], 'title' => $work['title'], 'year' => (int) $work['year'], 'kind' => $work['kind']];
            }
        }
        usort($scored, fn (array $a, array $b): int => [$b['count'], $b['year']] <=> [$a['count'], $a['year']]);

        return array_map(fn (array $work): array => ['title' => $work['title'], 'year' => $work['year'], 'kind' => $work['kind']], array_slice($scored, 0, 2));
    }

    /**
     * Pilihan SDG untuk tampilan: semua 17, dengan jumlah dosen publik yang punya karya cocok.
     * SDG tanpa dosen ditampilkan nonaktif.
     *
     * @param  array<int, int>  $lecturersPerSdg
     * @return array<int, array{number: int, name: string, short_name: string, lecturers: int}>
     */
    private function topics(array $lecturersPerSdg): array
    {
        $names = $this->sdgs->getAll()->keyBy('number');
        $topics = [];
        foreach (array_keys(SdgKeywords::WORDS) as $number) {
            $sdg = $names->get($number);
            $topics[] = [
                'number' => $number,
                'name' => $sdg === null ? '' : __($sdg->name),
                'short_name' => $sdg === null ? '' : __($sdg->short_name),
                'lecturers' => $lecturersPerSdg[$number] ?? 0,
            ];
        }

        return $topics;
    }

    /**
     * Saran kata kunci: keywords artikel yang dipakai sedikitnya 2 karya penelitian/PkM, dibatasi ke
     * karya yang cocok dengan SDG terpilih (bila ada) dan jenis karya. Kata yang sudah diketik dan
     * keywords yang hanya berisi kata umum tidak disarankan.
     *
     * @param  array<int, array<string, mixed>>  $people
     * @param  array<int, int>  $sdgs
     * @param  array<int, string>  $typed
     * @return array<int, string>
     */
    private function keywordSuggestions(array $people, array $sdgs, array $typed, ?string $kind): array
    {
        $seen = [];
        $counts = [];
        foreach ($people as $person) {
            foreach ($person['works'] as $work) {
                if (isset($seen[$work['id']]) || ($kind !== null && $work['kind'] !== $kind)) {
                    continue;
                }
                $seen[$work['id']] = true;
                if ($sdgs !== [] && array_intersect_key($work['sdgs'], array_flip($sdgs)) === []) {
                    continue;
                }
                foreach ($work['keywords'] as $keyword) {
                    $counts[$keyword] = ($counts[$keyword] ?? 0) + 1;
                }
            }
        }

        $typed = array_flip($typed);
        $ranked = [];
        foreach ($counts as $keyword => $count) {
            $keyword = (string) $keyword;
            $term = implode(' ', $this->tokens($keyword));
            if ($count >= self::MIN_SUGGESTION_WORKS && $term !== '' && ! isset($typed[$term])) {
                $ranked[] = ['keyword' => $keyword, 'count' => $count];
            }
        }
        usort($ranked, fn (array $a, array $b): int => [$b['count'], $a['keyword']] <=> [$a['count'], $b['keyword']]);

        return array_column(array_slice($ranked, 0, self::MAX_KEYWORD_SUGGESTIONS), 'keyword');
    }

    /**
     * Pilihan awal untuk dosen yang sedang dibuka: 2 SDG dengan karya terbanyak.
     *
     * @param  array<string, mixed>  $me
     * @return array<int, int>
     */
    private function suggested(array $me): array
    {
        $counts = [];
        foreach ($me['works'] as $work) {
            foreach (array_keys($work['sdgs']) as $number) {
                $counts[$number] = ($counts[$number] ?? 0) + 1;
            }
        }
        arsort($counts);

        return array_slice(array_map('intval', array_keys($counts)), 0, 2);
    }

    /** @return array{people: array<int, array<string, mixed>>, lecturersPerSdg: array<int, int>, programs: array<int, string>} */
    private function index(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, function (): array {
            $people = [];
            $lecturersPerSdg = [];
            $programs = [];

            foreach ($this->maestro->getPublicWithWorks() as $lecturer) {
                /** @var LecturerProfile $lecturer */
                $works = [];
                $sdgsOfLecturer = [];
                foreach ($lecturer->works as $work) {
                    /** @var Work $work */
                    $text = Str::lower($work->title.' '.$work->roadmap_note.' '.$work->keywords->pluck('keyword')->implode(' '));
                    $sdgs = SdgKeywords::match($work->title.' '.$work->roadmap_note);
                    foreach ($work->sdgs as $sdg) {
                        $sdgs[$sdg->number] ??= [];
                    }
                    ksort($sdgs);

                    $articleKeywords = $work->keywords->map(fn ($keyword): string => Str::lower(trim((string) $keyword->keyword)))->filter()->unique()->values()->all();

                    $works[] = ['id' => $work->id, 'kind' => $work->type->value, 'year' => $work->year, 'title' => $work->title, 'text' => $text, 'sdgs' => $sdgs, 'keywords' => $articleKeywords];
                    $sdgsOfLecturer += array_fill_keys(array_keys($sdgs), true);
                }
                foreach (array_keys($sdgsOfLecturer) as $number) {
                    $lecturersPerSdg[$number] = ($lecturersPerSdg[$number] ?? 0) + 1;
                }

                $program = $lecturer->studyProgram?->name;
                if ($program !== null) {
                    $programs[$program] = true;
                }

                $people[] = [
                    'id' => $lecturer->id,
                    'slug' => $lecturer->slug,
                    'name' => $lecturer->full_name,
                    'rank' => $lecturer->academic_rank,
                    'prodi' => $program,
                    'photo' => $lecturer->photo_url,
                    'initials' => $lecturer->initials,
                    'h' => $lecturer->scopus_h_index,
                    'docs' => $lecturer->scopus_docs,
                    'citations' => $lecturer->scopus_citations,
                    'works' => $works,
                ];
            }

            $programs = array_map('strval', array_keys($programs));
            sort($programs);

            return ['people' => $people, 'lecturersPerSdg' => $lecturersPerSdg, 'programs' => $programs];
        });
    }

    /** Karya memuat kata kunci bila setiap katanya ada di teks karya, urutannya bebas. */
    private function containsTerm(string $text, string $term): bool
    {
        foreach (explode(' ', $term) as $word) {
            if (preg_match($this->wordPattern($word), $text) !== 1) {
                return false;
            }
        }

        return true;
    }

    /** Pola satu kata: cocok dari awal kata; kata sampai 3 huruf harus berdiri sendiri. */
    private function wordPattern(string $word): string
    {
        return '/(?<![\p{L}\p{N}])'.preg_quote($word, '/').(mb_strlen($word) <= 3 ? '(?![\p{L}\p{N}])' : '').'/u';
    }

    /**
     * Kata kunci dari isian pengunjung. Dipisah koma atau titik koma, mis. "umkm, digital marketing":
     * satu kata kunci boleh berisi beberapa kata, dan karya cocok bila memuat semua katanya.
     *
     * @return array<int, string>
     */
    private function terms(string $text): array
    {
        $terms = [];
        foreach ((array) preg_split('/[,;]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) as $part) {
            $term = implode(' ', $this->tokens((string) $part));
            if ($term !== '') {
                $terms[] = $term;
            }
        }

        return array_slice(array_values(array_unique($terms)), 0, self::MAX_KEYWORDS);
    }

    /**
     * Pecah kata kunci menjadi kata huruf kecil tanpa kata umum.
     *
     * @return array<int, string>
     */
    private function tokens(string $text): array
    {
        $tokens = [];
        foreach ((array) preg_split('/[^\p{L}\p{N}]+/u', Str::lower($text), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            if (mb_strlen($word) >= 3 && ! ctype_digit($word) && ! in_array($word, self::STOPWORDS, true)) {
                $tokens[] = $word;
            }
        }

        return array_values(array_unique($tokens));
    }

    /**
     * @param  array<int, int|string>  $numbers
     * @return array<int, int>
     */
    private function cleanSdgs(array $numbers): array
    {
        $clean = array_filter(array_map('intval', $numbers), fn (int $number): bool => isset(SdgKeywords::WORDS[$number]));

        return array_values(array_unique($clean));
    }
}
