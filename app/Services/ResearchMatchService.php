<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\LecturerProfile;
use App\Models\Work;
use App\Repositories\MaestroRepository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Riset Match: mencari dosen yang cocok diajak berkolaborasi. Topik diambil dari kata yang sering
 * muncul pada judul karya dan road map, lalu kecocokan dihitung dari karya setiap dosen. Hanya
 * dosen publik yang ikut. Indeksnya di-cache; impor dosen dan karya menghapus cache ini.
 */
class ResearchMatchService
{
    public const CACHE_KEY = 'riset-match.index.v2';

    private const CACHE_SECONDS = 3600;

    private const MAX_RESULTS = 12;

    private const MIN_SCORE_PERCENT = 20;

    private const MAX_TERMS = 12;

    private const TOPIC_COUNT = 24;

    private const MIN_LECTURERS_PER_TOPIC = 3;

    private const STOPWORDS = [
        'dengan', 'untuk', 'pada', 'dalam', 'yang', 'dari', 'dan', 'atau', 'terhadap', 'melalui', 'antara',
        'sebagai', 'oleh', 'serta', 'studi', 'kasus', 'analisis', 'pengaruh', 'penerapan', 'pengembangan',
        'perancangan', 'pelatihan', 'pendampingan', 'penyuluhan', 'sosialisasi', 'kelompok', 'keahlian',
        'berbasis', 'based', 'with', 'using', 'from', 'that', 'this', 'their', 'into', 'toward', 'towards',
        'between', 'through', 'study', 'analysis', 'effect', 'effects', 'development', 'evaluation',
        'review', 'literature', 'approach', 'case', 'model', 'system', 'application', 'design',
        'implementation', 'framework', 'supporting', 'assessment', 'field', 'applications',
    ];

    /** Kata umum yang bukan topik riset, tetapi tetap boleh dicari lewat kata kunci. */
    private const NON_TOPICS = ['bandung', 'desa', 'kota', 'bagi', 'kabupaten'];

    public function __construct(private readonly MaestroRepository $maestro) {}

    /**
     * @param  array{topics?: array<int, string>|null, q?: string|null, kind?: string|null, prodi?: string|null, new_only?: bool}  $filters
     * @return array<string, mixed>|null null bila $slug diberikan tetapi dosennya tidak ada atau tidak publik.
     *                                    Tanpa $slug (pencarian umum) semua dosen publik ikut dan tidak ada rekomendasi awal.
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

        $topics = $this->cleanTerms($filters['topics'] ?? []);
        $keywords = $this->tokens((string) ($filters['q'] ?? ''), 3);
        $kind = $filters['kind'] ?? null;
        $prodi = (string) ($filters['prodi'] ?? '');
        $newOnly = (bool) ($filters['new_only'] ?? false);

        $myWorkIds = $me === null ? [] : array_flip(array_column($me['works'], 'id'));
        $results = [];

        if ($topics !== [] || $keywords !== []) {
            foreach ($index['people'] as $person) {
                if (($me !== null && $person['id'] === $me['id']) || ($prodi !== '' && $person['prodi'] !== $prodi)) {
                    continue;
                }

                $collaborated = $myWorkIds !== [] && array_filter($person['works'], fn (array $work): bool => isset($myWorkIds[$work['id']])) !== [];
                if ($newOnly && $collaborated) {
                    continue;
                }

                $works = $kind !== null ? array_filter($person['works'], fn (array $work): bool => $work['kind'] === $kind) : $person['works'];

                [$topicScore, $topicHits] = $this->coverage($works, $topics);
                [$keywordScore, $keywordHits] = $this->coverage($works, $keywords);

                $total = match (true) {
                    $keywords === [] => $topicScore,
                    $topics === [] => $keywordScore,
                    default => 0.7 * $topicScore + 0.3 * $keywordScore,
                };
                $percent = (int) round($total * 100);
                if ($percent < self::MIN_SCORE_PERCENT) {
                    continue;
                }

                $matched = array_values(array_unique(array_merge($topicHits, $keywordHits)));
                $results[] = [
                    'score' => $percent,
                    'matched' => $matched,
                    'collab' => $collaborated,
                    'works' => $this->sampleWorks($works, $matched),
                    'slug' => $person['slug'],
                    'name' => $person['name'],
                    'rank' => $person['rank'],
                    'prodi' => $person['prodi'],
                    'photo' => $person['photo'] === null ? null : asset($person['photo']),
                    'initials' => $person['initials'],
                    'h_index' => $person['h'],
                    'scopus_docs' => $person['docs'],
                    'citations' => $person['citations'],
                    'work_count' => count($person['works']),
                ];
            }

            usort($results, fn (array $a, array $b): int => [$b['score'], $b['h_index']] <=> [$a['score'], $a['h_index']]);
        }

        return [
            'topics' => $index['topics'],
            'suggested' => $me === null ? [] : $this->suggested($me, $index['topics']),
            'programs' => $index['programs'],
            'count' => count($results),
            'results' => array_slice($results, 0, self::MAX_RESULTS),
        ];
    }

    /**
     * Seberapa banyak kata dicakup karya dosen: tiap kata bernilai penuh bila ada 2 karya yang memuatnya.
     *
     * @param  array<int, array<string, mixed>>  $works
     * @param  array<int, string>  $terms
     * @return array{0: float, 1: array<int, string>}
     */
    private function coverage(array $works, array $terms): array
    {
        if ($terms === []) {
            return [0.0, []];
        }

        $sum = 0.0;
        $hits = [];
        foreach ($terms as $term) {
            $count = count(array_filter($works, fn (array $work): bool => str_contains($work['text'], $term)));
            if ($count > 0) {
                $hits[] = $term;
            }
            $sum += min(1, $count / 2);
        }

        return [$sum / count($terms), $hits];
    }

    /**
     * Hingga 2 karya yang paling banyak memuat kata yang cocok, terbaru dulu.
     *
     * @param  array<int, array<string, mixed>>  $works
     * @param  array<int, string>  $matched
     * @return array<int, array{title: string, year: int, kind: string}>
     */
    private function sampleWorks(array $works, array $matched): array
    {
        $scored = [];
        foreach ($works as $work) {
            $count = count(array_filter($matched, fn (string $term): bool => str_contains($work['text'], $term)));
            if ($count > 0) {
                $scored[] = ['count' => $count, 'title' => $work['title'], 'year' => (int) $work['year'], 'kind' => $work['kind']];
            }
        }
        usort($scored, fn (array $a, array $b): int => [$b['count'], $b['year']] <=> [$a['count'], $a['year']]);

        return array_map(fn (array $work): array => ['title' => $work['title'], 'year' => $work['year'], 'kind' => $work['kind']], array_slice($scored, 0, 2));
    }

    /**
     * Topik awal: kata yang paling sering muncul di karya dosen yang sedang dibuka.
     *
     * @param  array<string, mixed>  $me
     * @param  array<int, string>  $topics
     * @return array<int, string>
     */
    private function suggested(array $me, array $topics): array
    {
        $counts = [];
        foreach ($me['works'] as $work) {
            foreach ($this->tokens($work['text'], 4) as $token) {
                if (in_array($token, $topics, true)) {
                    $counts[$token] = ($counts[$token] ?? 0) + 1;
                }
            }
        }
        arsort($counts);

        return array_slice(array_map('strval', array_keys($counts)), 0, 2);
    }

    /** @return array{people: array<int, array<string, mixed>>, topics: array<int, string>, programs: array<int, string>} */
    private function index(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, function (): array {
            $people = [];
            $lecturersPerToken = [];
            $programs = [];

            foreach ($this->maestro->getPublicWithWorks() as $lecturer) {
                /** @var LecturerProfile $lecturer */
                $works = [];
                $tokens = [];
                foreach ($lecturer->works as $work) {
                    /** @var Work $work */
                    $text = Str::lower($work->title.' '.$work->roadmap_note);
                    $works[] = ['id' => $work->id, 'kind' => $work->type->value, 'year' => $work->year, 'title' => $work->title, 'text' => $text];
                    foreach ($this->tokens($text, 4) as $token) {
                        $tokens[$token] = true;
                    }
                }
                foreach (array_keys($tokens) as $token) {
                    $lecturersPerToken[$token] = ($lecturersPerToken[$token] ?? 0) + 1;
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

            $lecturersPerToken = array_filter(
                $lecturersPerToken,
                fn (int $count, string|int $token): bool => $count >= self::MIN_LECTURERS_PER_TOPIC && ! in_array((string) $token, self::NON_TOPICS, true),
                ARRAY_FILTER_USE_BOTH,
            );
            arsort($lecturersPerToken);

            $programs = array_map('strval', array_keys($programs));
            sort($programs);

            return [
                'people' => $people,
                'topics' => array_slice(array_map('strval', array_keys($lecturersPerToken)), 0, self::TOPIC_COUNT),
                'programs' => $programs,
            ];
        });
    }

    /**
     * Pecah teks menjadi kata huruf kecil tanpa kata umum.
     *
     * @return array<int, string>
     */
    private function tokens(string $text, int $minLength = 3): array
    {
        $tokens = [];
        foreach ((array) preg_split('/[^\p{L}\p{N}]+/u', Str::lower($text), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            if (mb_strlen($word) >= $minLength && ! ctype_digit($word) && ! in_array($word, self::STOPWORDS, true)) {
                $tokens[] = $word;
            }
        }

        return array_values(array_unique($tokens));
    }

    /**
     * @param  array<int, string>  $terms
     * @return array<int, string>
     */
    private function cleanTerms(array $terms): array
    {
        $clean = array_map(fn (string $term): string => Str::lower(trim($term)), $terms);

        return array_slice(array_values(array_unique(array_filter($clean, fn (string $term): bool => $term !== ''))), 0, self::MAX_TERMS);
    }
}
