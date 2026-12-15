<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AuthorType;
use App\Enums\WorkType;
use App\Models\User;
use App\Models\Work;
use App\Repositories\AuthorRepository;
use App\Repositories\RoadmapRepository;
use App\Repositories\SdgRepository;
use App\Repositories\StudyProgramRepository;
use App\Repositories\WorkRepository;
use App\Support\AuthorMatch;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Aturan bisnis input karya oleh admin (form dan impor massal). Bentuk dasar input sudah
 * divalidasi pemanggil dengan WorkRules; kelas ini memeriksa hal yang butuh database dan
 * merakit data akhir untuk repository. Karya yang tersimpan langsung terbit.
 */
class WorkService
{
    /** @var array<int, string> */
    private array $warnings = [];

    public function __construct(
        private readonly WorkRepository $works,
        private readonly AuthorRepository $authors,
        private readonly AuthorResolver $resolver,
        private readonly StudyProgramRepository $programs,
        private readonly SdgRepository $sdgs,
        private readonly RoadmapRepository $roadmap,
    ) {}

    /** @param  array<string, mixed>  $input  hasil validasi WorkRules */
    public function create(User $admin, array $input, string $source = 'MANUAL'): Work
    {
        $work = $this->works->create($this->prepare($input, null) + ['created_by' => $admin->id, 'source' => $source]);
        $this->forgetResearchMatch();

        return $work;
    }

    /**
     * Catatan yang muncul saat menyiapkan karya terakhir (mis. nama penulis yang disatukan dengan
     * dosen lain). Diambil sekali oleh pemanggil, lalu dikosongkan.
     *
     * @return array<int, string>
     */
    public function pullWarnings(): array
    {
        $warnings = $this->warnings;
        $this->warnings = [];

        return array_values(array_unique($warnings));
    }

    /** @param  array<string, mixed>  $input */
    public function update(Work $work, array $input): Work
    {
        $updated = $this->works->update($work, $this->prepare($input, $work));
        $this->forgetResearchMatch();

        return $updated;
    }

    /** @return bool false bila karya masih dipakai PkM lain sebagai sumber riset (tidak dihapus) */
    public function delete(Work $work): bool
    {
        if ($this->works->hasFollowUps($work->id)) {
            return false;
        }

        $this->works->delete($work);
        $this->forgetResearchMatch();

        return true;
    }

    /** Karya berubah: indeks Riset Match dibangun ulang pada pencarian berikutnya. */
    private function forgetResearchMatch(): void
    {
        Cache::forget(ResearchMatchService::CACHE_KEY);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function prepare(array $input, ?Work $existing): array
    {
        $type = WorkType::from($input['type']);

        if ($existing?->type === WorkType::Research && $type !== WorkType::Research && $this->works->hasFollowUps($existing->id)) {
            $this->fail('type', 'Karya ini masih menjadi sumber riset bagi PkM lain, jadi jenisnya tidak bisa diubah.');
        }

        // Fakultas tidak disimpan di karya; ia mengikuti prodi. Bila form mengirim fakultas, harus cocok.
        $program = filled($input['study_program_id'] ?? null) ? $this->programs->findById((int) $input['study_program_id']) : null;
        if ($type->hasRoadmap() && $program === null) {
            $this->fail('study_program_id', 'Program studi wajib dipilih.');
        }
        if ($program !== null && filled($input['faculty_id'] ?? null) && $program->faculty_id !== (int) $input['faculty_id']) {
            $this->fail('study_program_id', 'Program studi tidak sesuai dengan fakultas yang dipilih.');
        }

        if ($this->works->existsByTitle($type->value, (int) $input['year'], (string) $input['title'], $existing?->id)) {
            $this->fail('title', 'Karya dengan jenis, tahun, dan judul yang sama sudah ada.');
        }

        $doi = $this->nullIfBlank($input['doi'] ?? null);
        if ($doi !== null && $this->works->existsByDoi($doi, $existing?->id)) {
            $this->fail('doi', 'DOI ini sudah dipakai karya lain.');
        }

        $sdgNumbers = $this->uniqueInts($input['sdg_numbers'] ?? []);
        if ($this->sdgs->countExisting($sdgNumbers) !== count($sdgNumbers)) {
            $this->fail('sdg_numbers', 'SDG yang dipilih tidak valid.');
        }

        $topic = null;
        if ($type->hasRoadmap() && filled($input['roadmap_topic_id'] ?? null)) {
            $topic = $this->roadmap->findTopicById((int) $input['roadmap_topic_id']);
            if ($topic === null || $topic->type->value !== $type->value) {
                $this->fail('roadmap_topic_id', 'Topik roadmap tidak ada atau tidak sesuai tipe karya.');
            }
        }

        $themeIds = [];
        $focusAreaIds = [];
        $sourceWorkId = null;

        if ($type === WorkType::Research) {
            $themeIds = $this->uniqueInts($input['theme_ids'] ?? []);
            $allowed = $topic?->stream !== null
                ? $topic->stream->themes->pluck('id')->all()
                : $this->roadmap->getThemes()->pluck('id')->all();
            if (array_diff($themeIds, $allowed) !== []) {
                $this->fail('theme_ids', $topic?->stream !== null
                    ? 'Tema penelitian harus sesuai spesialisasi topik roadmap yang dipilih.'
                    : 'Tema penelitian yang dipilih tidak valid.');
            }
        } elseif ($type === WorkType::Pkm) {
            $focusAreaIds = $this->uniqueInts($input['pkm_focus_area_ids'] ?? []);
            $known = $this->roadmap->getPkmFocusAreas()->pluck('id')->all();
            if (array_diff($focusAreaIds, $known) !== []) {
                $this->fail('pkm_focus_area_ids', 'Bidang fokus PkM yang dipilih tidak valid.');
            }

            if (filled($input['source_research_id'] ?? null)) {
                $source = $this->works->findById((int) $input['source_research_id']);
                if ($source === null || $source->type !== WorkType::Research || $source->id === $existing?->id) {
                    $this->fail('source_research_id', 'Tindak lanjut riset harus berupa karya penelitian yang sudah ada.');
                }
                $sourceWorkId = $source->id;
            }
        }

        return [
            'title' => trim($input['title']),
            'abstract' => $this->nullIfBlank($input['abstract'] ?? null),
            'year' => (int) $input['year'],
            'type' => $type->value,
            'study_program_id' => $program?->id,
            'venue' => $this->nullIfBlank($input['venue'] ?? null),
            'venue_classification' => $this->nullIfBlank($input['venue_classification'] ?? null),
            'download_url' => $this->nullIfBlank($input['download_url'] ?? null),
            'doi' => $doi,
            'scopus_url' => $this->nullIfBlank($input['scopus_url'] ?? null),
            'scholar_url' => $this->nullIfBlank($input['scholar_url'] ?? null),
            'sinta_url' => $this->nullIfBlank($input['sinta_url'] ?? null),
            'roadmap_topic_id' => $topic?->id,
            'region' => $type === WorkType::Pkm ? $this->nullIfBlank($input['region'] ?? null) : null,
            'partner' => $type === WorkType::Pkm ? $this->nullIfBlank($input['partner'] ?? null) : null,
            'source_work_id' => $sourceWorkId,
            'detail' => $this->nullIfBlank($input['detail'] ?? null),
            'keywords' => $this->cleanKeywords($input['keywords'] ?? []),
            'sdg_numbers' => $sdgNumbers,
            'theme_ids' => $themeIds,
            'pkm_focus_area_ids' => $focusAreaIds,
            'authors' => $this->buildAuthors($input['authors'], $input['corresponding'] ?? null),
        ];
    }

    /**
     * Penulis berurut sesuai urutan baris di form. Baris bisa berupa penulis terdaftar
     * ("author_id") atau penulis baru (nama + tipe); penulis baru dicocokkan dulu oleh
     * AuthorResolver (alias, nama persis, lalu dosen yang mirip) supaya tidak terduplikasi.
     *
     * @param  array<int|string, array<string, mixed>>  $rows
     * @return array<int, array{author_id:int, corresponding:bool}>
     */
    private function buildAuthors(array $rows, mixed $correspondingKey): array
    {
        $list = [];
        $seen = [];

        foreach ($rows as $key => $row) {
            if (filled($row['author_id'] ?? null)) {
                $author = $this->authors->findById((int) $row['author_id']);
                if ($author === null) {
                    $this->fail('authors', 'Salah satu penulis yang dipilih tidak ditemukan.');
                }
            } elseif (filled($row['name'] ?? null) && filled($row['type'] ?? null)) {
                $match = $this->resolver->resolve(
                    (string) $row['name'],
                    AuthorType::from($row['type']),
                    $this->nullIfBlank($row['affiliation'] ?? null),
                );
                if ($match->how === AuthorMatch::AMBIGUOUS) {
                    $this->fail('authors', 'Nama "'.$row['name'].'" cocok dengan lebih dari satu orang'.($match->candidates !== [] ? ' ('.implode(', ', $match->candidates).')' : '').'. Pilih penulis dari daftar.');
                }
                $author = $match->author;
                if ($match->how === AuthorMatch::FUZZY) {
                    $this->warnings[] = 'Penulis "'.$row['name'].'" disatukan dengan dosen "'.$author->name.'".';
                } elseif ($match->unverifiedLecturer) {
                    $this->warnings[] = 'Dosen "'.$row['name'].'" belum ada di data dosen; dibuat sebagai penulis baru.';
                }
            } else {
                $this->fail('authors', 'Setiap baris penulis harus diisi lengkap (nama dan tipe).');
            }

            if (isset($seen[$author->id])) {
                $this->fail('authors', 'Penulis yang sama tidak boleh dimasukkan dua kali.');
            }
            $seen[$author->id] = true;

            $list[] = [
                'author_id' => $author->id,
                'corresponding' => $correspondingKey !== null && (string) $key === (string) $correspondingKey,
            ];
        }

        if ($list === []) {
            $this->fail('authors', 'Minimal 1 penulis.');
        }

        // Tanpa penanda korespondensi, penulis pertama yang dianggap korespondensi.
        if (! in_array(true, array_column($list, 'corresponding'), true)) {
            $list[0]['corresponding'] = true;
        }

        return $list;
    }

    /**
     * @param  array<int, mixed>  $values
     * @return array<int, int>
     */
    private function uniqueInts(array $values): array
    {
        return array_values(array_unique(array_map('intval', $values)));
    }

    /**
     * @param  array<int, string>  $keywords
     * @return array<int, string>
     */
    private function cleanKeywords(array $keywords): array
    {
        $clean = [];
        foreach ($keywords as $keyword) {
            $keyword = trim((string) $keyword);
            if ($keyword !== '' && ! in_array(mb_strtolower($keyword), array_map('mb_strtolower', $clean), true)) {
                $clean[] = $keyword;
            }
        }

        return $clean;
    }

    private function nullIfBlank(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : null;

        return $value === '' ? null : $value;
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
