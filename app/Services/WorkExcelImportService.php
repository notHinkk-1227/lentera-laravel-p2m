<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AuthorType;
use App\Enums\Region;
use App\Models\Faculty;
use App\Models\StudyProgram;
use App\Models\User;
use App\Repositories\RoadmapRepository;
use App\Repositories\WorkRepository;
use App\Support\ImportFileException;
use App\Support\ImportReport;
use App\Support\SpreadsheetReader;
use App\Support\WorkRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Impor massal karya dari Excel/CSV. Tiap baris dipetakan ke bentuk input yang sama dengan form
 * admin (nama fakultas/prodi/slug dicari di data master), divalidasi dengan aturan yang sama,
 * lalu disimpan lewat WorkService. Baris yang bermasalah dilewati dan dilaporkan; baris yang
 * valid tetap masuk. Mode pratinjau menjalankan semuanya di dalam transaksi yang dibatalkan,
 * sehingga hasilnya persis sama dengan impor sungguhan tanpa menyimpan apa pun.
 */
class WorkExcelImportService
{
    public const REQUIRED_COLUMNS = ['judul', 'tahun', 'jenis', 'fakultas', 'prodi', 'penulis'];

    public const MAX_ROWS = 2000;

    public function __construct(
        private readonly SpreadsheetReader $reader,
        private readonly WorkService $workService,
        private readonly WorkRepository $works,
        private readonly RoadmapRepository $roadmap,
    ) {}

    /**
     * @throws ImportFileException bila file tidak bisa dibaca atau kolom wajib tidak ada
     */
    public function run(User $admin, string $path, string $extension, bool $dryRun): ImportReport
    {
        $sheet = $this->reader->read($path, $extension);

        $missing = array_values(array_diff(self::REQUIRED_COLUMNS, $sheet['header']));
        if ($missing !== []) {
            throw new ImportFileException('Kolom wajib tidak ditemukan: '.implode(', ', $missing).'. Gunakan template dari halaman impor.');
        }
        if ($sheet['rows'] === []) {
            throw new ImportFileException('Tidak ada baris data di file.');
        }
        if (count($sheet['rows']) > self::MAX_ROWS) {
            throw new ImportFileException('Maksimal '.self::MAX_ROWS.' baris per impor. Bagi file menjadi beberapa bagian.');
        }

        $lookups = $this->lookups();
        $report = new ImportReport;

        $work = function () use ($sheet, $admin, $lookups, $report): void {
            foreach ($sheet['rows'] as $record) {
                [$status, $messages] = $this->processRow($admin, $record['data'], $lookups);
                $report->add($record['row'], (string) ($record['data']['judul'] ?? '(tanpa judul)'), $status, $messages);
            }
        };

        if ($dryRun) {
            DB::beginTransaction();
            try {
                $work();
            } finally {
                DB::rollBack();
            }
        } else {
            DB::transaction($work);
        }

        return $report;
    }

    /**
     * @param  array<string, ?string>  $data
     * @param  array<string, mixed>  $lookups
     * @return array{0: string, 1: array<int, string>}
     */
    private function processRow(User $admin, array $data, array $lookups): array
    {
        [$input, $errors] = $this->mapRow($data, $lookups);
        if ($errors !== []) {
            return [ImportReport::ERROR, $errors];
        }

        $validator = Validator::make($input, WorkRules::rules(), WorkRules::messages(), WorkRules::attributes());
        if ($validator->fails()) {
            return [ImportReport::ERROR, $validator->errors()->all()];
        }
        $valid = $validator->validated();

        if ($this->works->existsByTitle((string) $valid['type'], (int) $valid['year'], $valid['title'])) {
            return [ImportReport::DUPLICATE, ['Karya dengan jenis, tahun, dan judul yang sama sudah ada, dilewati.']];
        }

        if (filled($valid['doi'] ?? null) && $this->works->existsByDoi((string) $valid['doi'])) {
            return [ImportReport::DUPLICATE, ['Karya dengan DOI yang sama sudah ada, dilewati.']];
        }

        try {
            // Transaksi per baris: bila gagal di tengah, penulis baru dari baris ini ikut dibatalkan.
            DB::transaction(fn () => $this->workService->create($admin, $valid, 'EXCEL'));
        } catch (ValidationException $e) {
            $this->workService->pullWarnings();

            return [ImportReport::ERROR, array_values(array_unique(array_merge(...array_values($e->errors()))))];
        }

        // Catatan (bukan kesalahan): penulis yang disatukan dengan dosen lain atau dosen yang belum terdata.
        return [ImportReport::OK, $this->workService->pullWarnings()];
    }

    /** @return array<string, mixed> */
    private function lookups(): array
    {
        $faculties = [];
        foreach (Faculty::query()->get() as $faculty) {
            $faculties[mb_strtolower($faculty->name)] = $faculty;
            if ($faculty->code !== null) {
                $faculties[mb_strtolower($faculty->code)] = $faculty;
            }
        }

        $programs = [];
        foreach (StudyProgram::query()->get() as $program) {
            $programs[mb_strtolower($program->name)] = $program;
        }

        return [
            'faculties' => $faculties,
            'programs' => $programs,
            'themes' => $this->roadmap->getThemes()->keyBy('slug'),
            'focus' => $this->roadmap->getPkmFocusAreas()->keyBy('slug'),
        ];
    }

    /**
     * Petakan satu baris file ke bentuk input form. Masalah pencarian data master dikumpulkan
     * sebagai pesan; masalah bentuk data diserahkan ke WorkRules.
     *
     * @param  array<string, ?string>  $d
     * @param  array<string, mixed>  $lookups
     * @return array{0: array<string, mixed>, 1: array<int, string>}
     */
    private function mapRow(array $d, array $lookups): array
    {
        $errors = [];
        $type = $this->normalizeType($d['jenis'] ?? null);

        $faculty = null;
        if (filled($d['fakultas'] ?? null)) {
            $faculty = $lookups['faculties'][mb_strtolower((string) $d['fakultas'])] ?? null;
            if ($faculty === null) {
                $errors[] = 'Fakultas "'.$d['fakultas'].'" tidak ada di data master.';
            }
        }

        $program = null;
        if (filled($d['prodi'] ?? null)) {
            $program = $lookups['programs'][mb_strtolower((string) $d['prodi'])] ?? null;
            if ($program === null) {
                $errors[] = 'Program studi "'.$d['prodi'].'" tidak ada di data master.';
            }
        }

        $sdg = [];
        foreach ($this->split($d['sdg'] ?? null, '/[;,]/') as $item) {
            if (! ctype_digit($item) || (int) $item < 1 || (int) $item > 17) {
                $errors[] = 'SDG "'.$item.'" tidak valid (harus angka 1 sampai 17).';
            } else {
                $sdg[] = (int) $item;
            }
        }

        $topicId = null;
        if (filled($d['topik_roadmap'] ?? null)) {
            $topic = $this->roadmap->findTopicBySlug((string) $d['topik_roadmap']);
            if ($topic === null) {
                $errors[] = 'Topik roadmap "'.$d['topik_roadmap'].'" tidak dikenal.';
            } else {
                $topicId = $topic->id;
            }
        }

        $themeIds = [];
        $focusIds = [];
        $region = null;
        $sourceId = null;

        if ($type === 'RESEARCH') {
            foreach ($this->split($d['tema'] ?? null, '/[;,]/') as $slug) {
                $theme = $lookups['themes'][$slug] ?? null;
                if ($theme === null) {
                    $errors[] = 'Tema "'.$slug.'" tidak dikenal.';
                } else {
                    $themeIds[] = $theme->id;
                }
            }
        } elseif ($type === 'PKM') {
            foreach ($this->split($d['bidang_fokus_pkm'] ?? null, '/[;,]/') as $slug) {
                $area = $lookups['focus'][$slug] ?? null;
                if ($area === null) {
                    $errors[] = 'Bidang fokus PkM "'.$slug.'" tidak dikenal.';
                } else {
                    $focusIds[] = $area->id;
                }
            }

            if (filled($d['wilayah'] ?? null)) {
                $region = mb_strtoupper(trim((string) $d['wilayah']));
                if (Region::tryFrom($region) === null) {
                    $errors[] = 'Wilayah "'.$d['wilayah'].'" tidak valid (LOKAL, REGIONAL, NASIONAL, atau INTERNASIONAL).';
                    $region = null;
                }
            }

            if (filled($d['judul_riset_sumber'] ?? null)) {
                $source = $this->works->findResearchByTitle((string) $d['judul_riset_sumber']);
                if ($source === null) {
                    $errors[] = 'Riset sumber "'.$d['judul_riset_sumber'].'" tidak ditemukan.';
                } else {
                    $sourceId = $source->id;
                }
            }
        }

        [$authors, $authorErrors] = $this->parseAuthors($d['penulis'] ?? null);

        return [[
            'title' => $d['judul'] ?? null,
            'abstract' => $d['abstrak'] ?? null,
            'year' => $d['tahun'] ?? null,
            'type' => $type,
            'faculty_id' => $faculty?->id,
            'study_program_id' => $program?->id,
            'venue' => $d['nama_jurnal'] ?? null,
            'venue_classification' => $d['klasifikasi_jurnal'] ?? null,
            'keywords' => $this->split($d['kata_kunci'] ?? null, '/;/'),
            'sdg_numbers' => $sdg,
            'roadmap_topic_id' => $topicId,
            'theme_ids' => $themeIds,
            'pkm_focus_area_ids' => $focusIds,
            'region' => $region,
            'partner' => $type === 'PKM' ? ($d['mitra'] ?? null) : null,
            'source_research_id' => $sourceId,
            'download_url' => $d['link_sumber'] ?? null,
            'doi' => $d['doi'] ?? null,
            'scholar_url' => $d['link_scholar'] ?? null,
            'sinta_url' => $d['link_sinta'] ?? null,
            'scopus_url' => $d['scopus'] ?? null,
            'authors' => $authors,
            'corresponding' => 0,
        ], array_merge($errors, $authorErrors)];
    }

    private function normalizeType(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $value = mb_strtoupper(trim($raw));

        return match ($value) {
            'PENELITIAN' => 'RESEARCH',
            'PKM', 'PENGABDIAN', 'PENGABDIAN KEPADA MASYARAKAT' => 'PKM',
            'HKI', 'HAKI', 'KEKAYAAN INTELEKTUAL' => 'HKI',
            'BUKU' => 'BUKU',
            default => $value,
        };
    }

    /**
     * Format sel penulis: "Nama | TIPE | Afiliasi; Nama | TIPE | Afiliasi". Afiliasi boleh kosong.
     *
     * @return array{0: array<int, array<string, ?string>>, 1: array<int, string>}
     */
    private function parseAuthors(?string $cell): array
    {
        $authors = [];
        $errors = [];

        foreach ($this->split($cell, '/;/') as $part) {
            $fields = array_map('trim', explode('|', $part));
            $name = $fields[0];
            $type = mb_strtoupper($fields[1] ?? '');

            if ($name === '') {
                $errors[] = 'Ada penulis tanpa nama.';
            } elseif (AuthorType::tryFrom($type) === null) {
                $errors[] = 'Penulis "'.$name.'": tipe harus DOSEN, MAHASISWA, atau EKSTERNAL (format: Nama | TIPE | Afiliasi).';
            } else {
                $authors[] = ['name' => $name, 'type' => $type, 'affiliation' => ($fields[2] ?? '') === '' ? null : $fields[2]];
            }
        }

        return [$authors, $errors];
    }

    /** @return array<int, string> */
    private function split(?string $value, string $pattern): array
    {
        if ($value === null) {
            return [];
        }

        return array_values(array_filter(array_map('trim', (array) preg_split($pattern, $value)), fn ($v) => $v !== ''));
    }
}
