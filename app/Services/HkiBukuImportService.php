<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\WorkSource;
use App\Enums\WorkType;
use App\Models\Author;
use App\Models\Work;
use App\Support\ImportFileException;
use Illuminate\Support\Facades\DB;

/**
 * Impor HKI dan buku dari ekspor mentah SINTA (Export Book dan Export IPR) lewat panel admin.
 * Tidak ada tabel atau kolom baru: karya disimpan oleh WorkImportService yang sama dengan
 * `lentera:import-karya`, sehingga aturan identitas (ISBN / nomor permohonan) dan penautan dosen sama.
 *
 * Perbedaan penting dari impor lewat terminal:
 *  - Tautan dosen hanya DITAMBAH. Dosen yang sudah tertaut ke sebuah karya tidak pernah dilepas
 *    oleh impor ulang, karena pencocokan nama dari teks bebas tidak sempurna.
 *  - "Tidak ada di file" hanya dibandingkan pada jenis dan tahun yang sama dengan isi file, dan
 *    hanya dilaporkan; tidak ada karya yang dihapus.
 */
final class HkiBukuImportService
{
    public const MAX_ROWS = 2000;

    public const PREVIEW_ROWS = 150;

    public const NEW = 'new';

    public const UPDATED = 'updated';

    public const UNCHANGED = 'unchanged';

    public const SKIPPED = 'skipped';

    public function __construct(
        private readonly SintaExportReader $reader,
        private readonly WorkImportService $works,
    ) {}

    /**
     * Pratinjau: membaca file dan menyusun rencana tanpa menyimpan apa pun.
     *
     * @param  array<int, array{path: string, ext: string, name: string}>  $files
     * @return array<string, mixed>
     *
     * @throws ImportFileException
     */
    public function plan(array $files): array
    {
        $rows = [];
        $summaries = [];
        $skippedRows = [];
        $unknownStatus = 0;

        foreach ($files as $file) {
            $read = $this->reader->read($file['path'], $file['ext'], $file['name']);

            $summaries[] = [
                'name' => $read['name'],
                'kind' => $read['kind'],
                'years' => $read['years'],
                'rows' => count($read['rows']),
                'skipped' => count($read['skipped']),
            ];
            foreach ($read['skipped'] as $skipped) {
                $skippedRows[] = ['file' => $read['name'], 'row' => $skipped['row'], 'message' => $skipped['message']];
            }
            $unknownStatus += $read['unknown_status'];
            array_push($rows, ...$read['rows']);
        }

        if (count($rows) + count($skippedRows) === 0) {
            throw new ImportFileException('File tidak berisi baris data.');
        }
        if (count($rows) + count($skippedRows) > self::MAX_ROWS) {
            throw new ImportFileException('Terlalu banyak baris ('.(count($rows) + count($skippedRows)).'). Maksimal '.self::MAX_ROWS.' baris per impor.');
        }

        $plan = $this->works->planRows($rows);
        $finder = LecturerNameFinder::fromDatabase();

        // Data yang sudah ada untuk karya yang akan diperbarui.
        $workIds = array_values(array_filter(array_column($plan['items'], 'work_id')));
        $existing = [];
        $existingAuthors = [];
        foreach (array_chunk($workIds, 500) as $chunk) {
            foreach (Work::query()->whereIn('id', $chunk)->get(['id', 'title', 'year', 'detail', 'authors_text', 'source']) as $work) {
                $existing[$work->id] = $work;
            }
            foreach (DB::table('work_authors')->whereIn('work_id', $chunk)->get(['work_id', 'author_id']) as $link) {
                $existingAuthors[(int) $link->work_id][] = (int) $link->author_id;
            }
        }

        $stats = [
            'read' => count($rows) + count($skippedRows),
            self::NEW => 0,
            self::UPDATED => 0,
            self::UNCHANGED => 0,
            self::SKIPPED => count($skippedRows),
            'new_links' => 0,
            'without_lecturer' => 0,
        ];

        $display = [];
        $keysInFile = [];
        $scopes = [];
        foreach ($rows as $row) {
            $type = WorkType::fromSinta((string) $row['kind']);
            if ($type !== null) {
                $scopes[$type->value.'|'.$row['year']] = true;
            }
        }

        foreach ($plan['items'] as $index => $item) {
            $lower = mb_strtolower((string) $item['key']);
            // Item rencana selalu sejajar dengan baris file, jadi baris asalnya diambil lewat urutan,
            // bukan lewat kunci (kunci yang muncul dua kali akan salah menunjuk ke baris terakhir).
            $row = $rows[$index] ?? [];
            $keysInFile[$lower] = true;

            $line = [
                'file' => (string) ($row['fileName'] ?? ''),
                'line' => (int) ($row['line'] ?? 0),
                'kind' => (string) ($row['kind'] ?? ''),
                'key' => (string) $item['key'],
                'year' => $row['year'] ?? null,
                'title' => (string) $item['title'],
                'message' => $item['message'],
                'lecturers' => [],
                'author_ids' => [],
            ];

            if ($item['message'] !== null) {
                $stats[self::SKIPPED]++;
                $display[] = ['state' => self::SKIPPED] + $line;

                continue;
            }

            $matchedIds = array_column($finder->find((string) ($row['authorsText'] ?? '')), 'id');
            $current = $item['work_id'] === null ? [] : ($existingAuthors[(int) $item['work_id']] ?? []);
            $union = array_values(array_unique(array_merge($current, $matchedIds)));
            $added = array_values(array_diff($matchedIds, $current));

            $plan['items'][$index]['authors'] = array_map(fn (int $id): array => ['name' => null, 'id' => $id], $union);
            $plan['items'][$index]['author_ids'] = $union;

            if ($item['action'] === WorkImportService::CREATE) {
                $state = self::NEW;
            } else {
                $work = $existing[(int) $item['work_id']] ?? null;
                $state = $work !== null && $added === [] && ! $this->changed($work, $item['attributes'])
                    ? self::UNCHANGED
                    : self::UPDATED;
            }

            if ($state === self::UNCHANGED) {
                $plan['items'][$index]['action'] = WorkImportService::SKIP;
            }

            $stats[$state]++;
            $stats['new_links'] += count($added);
            if ($union === []) {
                $stats['without_lecturer']++;
            }

            $display[] = ['state' => $state, 'author_ids' => $union] + $line;
        }

        $display = $this->withLecturerNames($display);

        $order = [self::SKIPPED => 0, self::NEW => 1, self::UPDATED => 2, self::UNCHANGED => 3];
        usort($display, fn (array $a, array $b): int => $order[$a['state']] <=> $order[$b['state']]);

        return [
            'plan' => $plan,
            'files' => $summaries,
            'stats' => $stats,
            'rows' => array_slice($display, 0, self::PREVIEW_ROWS),
            'rows_total' => count($display),
            'skipped_rows' => $skippedRows,
            'missing' => $this->missingFromFile($scopes, $keysInFile),
            'unknown_status' => $unknownStatus,
            'duplicate_names' => $finder->duplicates(),
        ];
    }

    /**
     * Menyimpan hasil impor. Rencana disusun ulang dari file supaya sesuai kondisi database saat ini.
     *
     * @param  array<int, array{path: string, ext: string, name: string}>  $files
     * @return array<string, mixed>
     *
     * @throws ImportFileException
     */
    public function commit(array $files): array
    {
        $result = $this->plan($files);
        $this->works->apply($result['plan']);

        return $result;
    }

    /** Apakah isi karya di database berbeda dengan isi file. Selisih spasi tidak dihitung. */
    private function changed(Work $work, array $attributes): bool
    {
        if ($this->squash($work->detail) !== $this->squash($attributes['detail'] ?? null)
            || $this->squash($work->authors_text) !== $this->squash($attributes['authors_text'] ?? null)) {
            return true;
        }

        // Judul dan tahun hanya ikut diperbarui untuk karya yang sumbernya SINTA.
        if ($work->source === WorkSource::Sinta) {
            return $this->squash($work->title) !== $this->squash($attributes['title'] ?? null)
                || (int) $work->year !== (int) ($attributes['year'] ?? 0);
        }

        return false;
    }

    private function squash(mixed $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $value));
    }

    /**
     * @param  array<int, array<string, mixed>>  $display
     * @return array<int, array<string, mixed>>
     */
    private function withLecturerNames(array $display): array
    {
        $ids = [];
        foreach ($display as $line) {
            foreach ($line['author_ids'] as $id) {
                $ids[$id] = true;
            }
        }

        $names = [];
        foreach (array_chunk(array_keys($ids), 500) as $chunk) {
            foreach (Author::query()->whereIn('id', $chunk)->get(['id', 'name']) as $author) {
                $names[(int) $author->id] = (string) $author->name;
            }
        }

        foreach ($display as $i => $line) {
            $display[$i]['lecturers'] = array_values(array_filter(array_map(
                fn (int $id): ?string => $names[$id] ?? null,
                $line['author_ids'],
            )));
        }

        return $display;
    }

    /**
     * Karya yang sudah ada dengan jenis dan tahun yang sama dengan isi file tetapi tidak muncul di file.
     * Hanya dilaporkan, tidak dihapus.
     *
     * @param  array<string, true>  $scopes  "JENIS|tahun" yang ada di file
     * @param  array<string, true>  $keysInFile  kunci karya (huruf kecil) yang ada di file
     * @return array{count: int, samples: array<int, array{key: string, title: string, year: int}>}
     */
    private function missingFromFile(array $scopes, array $keysInFile): array
    {
        if ($scopes === []) {
            return ['count' => 0, 'samples' => []];
        }

        $types = [];
        $years = [];
        foreach (array_keys($scopes) as $scope) {
            [$type, $year] = explode('|', $scope);
            $types[$type] = true;
            $years[(int) $year] = true;
        }

        $count = 0;
        $samples = [];
        $works = Work::query()
            ->whereIn('type', array_keys($types))
            ->whereIn('year', array_keys($years))
            ->whereNotNull('external_key')
            ->get(['external_key', 'title', 'type', 'year']);

        foreach ($works as $work) {
            if (! isset($scopes[$work->type->value.'|'.$work->year])) {
                continue;
            }
            if (isset($keysInFile[mb_strtolower((string) $work->external_key)])) {
                continue;
            }
            $count++;
            if (count($samples) < 10) {
                $samples[] = ['key' => (string) $work->external_key, 'title' => (string) $work->title, 'year' => (int) $work->year];
            }
        }

        return ['count' => $count, 'samples' => $samples];
    }
}
