<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\LecturerProfile;
use App\Support\ImportFileException;
use Illuminate\Support\Facades\DB;

/**
 * Impor ID profil Google Scholar dosen dari CSV (kolom sinta_id dan gs_url_atau_id). Dosen dicocokkan lewat
 * ID SINTA. Kolom gs_url_atau_id boleh berisi ID-nya saja (12 karakter) atau URL profil yang memuat ?user=ID.
 *
 * Yang disimpan hanya ID-nya (lecturer_profiles.scholar_id); URL profil disusun saat ditampilkan.
 */
class ScholarIdImportService
{
    public const ID_PATTERN = '/^[A-Za-z0-9_-]{12}$/';

    public const NEW = 'baru';

    public const CHANGED = 'ubah';

    public const SAME = 'sama';

    public const EMPTY = 'kosong';

    public const INVALID = 'tidak valid';

    public const UNKNOWN = 'dosen tidak ada';

    public const CONFLICT = 'bentrok';

    /**
     * @return array<int, array{row: int, sinta_id: string, name: string, scholar_id: ?string, author_id: ?int, status: string, note: string}>
     *
     * @throws ImportFileException
     */
    public function plan(string $path): array
    {
        $records = $this->readCsv($path);

        $profiles = LecturerProfile::query()->whereNotNull('sinta_id')->get(['author_id', 'sinta_id', 'scholar_id'])->keyBy('sinta_id');
        $owners = LecturerProfile::query()->whereNotNull('scholar_id')->pluck('author_id', 'scholar_id');

        $plan = [];
        $seen = [];
        foreach ($records as $line => $record) {
            $sintaId = trim($record['sinta_id']);
            $raw = trim($record['gs_url_atau_id']);
            $row = ['row' => $line, 'sinta_id' => $sintaId, 'name' => trim($record['name']), 'scholar_id' => null, 'author_id' => null, 'status' => self::EMPTY, 'note' => ''];

            if ($raw === '') {
                $plan[] = $row;

                continue;
            }

            $scholarId = self::extractId($raw);
            if ($scholarId === null) {
                $plan[] = [...$row, 'status' => self::INVALID, 'note' => 'Bukan ID atau URL profil Scholar: '.$raw];

                continue;
            }
            $row['scholar_id'] = $scholarId;

            $profile = $profiles->get($sintaId);
            if ($profile === null) {
                $plan[] = [...$row, 'status' => self::UNKNOWN, 'note' => "Tidak ada dosen ber-ID SINTA {$sintaId}."];

                continue;
            }
            $row['author_id'] = (int) $profile->author_id;

            // Satu profil Scholar tidak boleh dipakai dua dosen: baik di CSV ini maupun di data yang sudah ada.
            $takenBy = $seen[$scholarId] ?? $owners->get($scholarId);
            if ($takenBy !== null && (int) $takenBy !== (int) $profile->author_id) {
                $plan[] = [...$row, 'status' => self::CONFLICT, 'note' => 'ID Scholar ini sudah dipakai dosen lain.'];

                continue;
            }
            $seen[$scholarId] = (int) $profile->author_id;

            $status = match (true) {
                $profile->scholar_id === null => self::NEW,
                $profile->scholar_id === $scholarId => self::SAME,
                default => self::CHANGED,
            };
            $plan[] = [...$row, 'status' => $status, 'note' => $status === self::CHANGED ? "Sebelumnya {$profile->scholar_id}." : ''];
        }

        return $plan;
    }

    /**
     * Menyimpan baris berstatus baru atau ubah. Mengembalikan jumlah dosen yang diperbarui.
     *
     * @param  array<int, array<string, mixed>>  $plan
     */
    public function apply(array $plan): int
    {
        $updated = 0;

        DB::transaction(function () use ($plan, &$updated): void {
            foreach ($plan as $row) {
                if (! in_array($row['status'], [self::NEW, self::CHANGED], true)) {
                    continue;
                }
                $profile = LecturerProfile::query()->find($row['author_id']);
                $profile?->update(['scholar_id' => $row['scholar_id']]);
                $updated += $profile === null ? 0 : 1;
            }
        });

        return $updated;
    }

    /** ID Scholar dari ID polos atau URL profil (?user=ID); null bila tidak dikenali. */
    public static function extractId(string $value): ?string
    {
        $value = trim($value);
        if (preg_match(self::ID_PATTERN, $value) === 1) {
            return $value;
        }

        $query = parse_url($value, PHP_URL_QUERY);
        if (is_string($query)) {
            parse_str($query, $params);
            $user = $params['user'] ?? null;
            if (is_string($user) && preg_match(self::ID_PATTERN, $user) === 1) {
                return $user;
            }
        }

        return null;
    }

    /**
     * @return array<int, array{sinta_id: string, name: string, gs_url_atau_id: string}> kunci = nomor baris di file
     *
     * @throws ImportFileException
     */
    private function readCsv(string $path): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new ImportFileException("File tidak ditemukan: {$path}");
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new ImportFileException("File tidak bisa dibuka: {$path}");
        }

        try {
            $header = fgetcsv($handle, escape: '');
            if ($header === false || $header === [null]) {
                throw new ImportFileException('File CSV kosong.');
            }
            $header = array_map(fn (?string $cell): string => mb_strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $cell) ?? '')), $header);
            $columns = array_flip($header);
            foreach (['sinta_id', 'gs_url_atau_id'] as $required) {
                if (! isset($columns[$required])) {
                    throw new ImportFileException("Kolom \"{$required}\" tidak ada di baris pertama file.");
                }
            }

            $records = [];
            $line = 1;
            while (($cells = fgetcsv($handle, escape: '')) !== false) {
                $line++;
                if ($cells === [null]) {
                    continue;
                }
                $records[$line] = [
                    'sinta_id' => (string) ($cells[$columns['sinta_id']] ?? ''),
                    'name' => (string) ($cells[$columns['name'] ?? -1] ?? ''),
                    'gs_url_atau_id' => (string) ($cells[$columns['gs_url_atau_id']] ?? ''),
                ];
            }

            return $records;
        } finally {
            fclose($handle);
        }
    }
}
