<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\LecturerProfile;
use App\Support\ImportFileException;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use ZipArchive;

/**
 * Impor foto dosen massal dari satu file ZIP. Nama tiap file (tanpa ekstensi) adalah ID SINTA dosennya,
 * mis. "5979661.jpg"; folder di dalam ZIP diabaikan. Isi ZIP dibaca langsung dari arsip, tidak pernah
 * diekstrak ke disk. Saat disimpan, tiap foto dipotong persegi dengan wajah di tengah (LecturerPhotoService)
 * dan menggantikan foto dosen sebelumnya.
 */
class LecturerPhotoImportService
{
    public const NEW = 'baru';

    public const REPLACE = 'ganti';

    public const UNKNOWN = 'dosen tidak ada';

    public const BAD_NAME = 'nama file';

    public const UNSUPPORTED = 'format';

    public const INVALID = 'rusak';

    public const DUPLICATE = 'ganda';

    public const TOO_LARGE = 'terlalu besar';

    public const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    /** Batas ukuran satu foto setelah diekstrak, untuk menolak arsip "bom ZIP". */
    private const MAX_PHOTO_BYTES = 10 * 1024 * 1024;

    private const MAX_ENTRIES = 2000;

    public function __construct(private readonly LecturerPhotoService $photos) {}

    /**
     * @return array<int, array{row: int, file: string, sinta_id: string, name: string, author_id: ?int, entry: int, status: string, note: string}>
     *
     * @throws ImportFileException
     */
    public function plan(string $zipPath): array
    {
        $zip = $this->open($zipPath);

        try {
            if ($zip->numFiles > self::MAX_ENTRIES) {
                throw new ImportFileException('ZIP berisi lebih dari '.self::MAX_ENTRIES.' file. Pecah menjadi beberapa ZIP.');
            }

            $profiles = LecturerProfile::query()->with('author:id,name')->whereNotNull('sinta_id')
                ->get(['author_id', 'sinta_id', 'photo_url'])->keyBy('sinta_id');

            $plan = [];
            $seen = [];
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $stat = $zip->statIndex($index);
                if ($stat === false || $this->isIgnored((string) $stat['name'])) {
                    continue;
                }

                $file = basename((string) $stat['name']);
                $sintaId = trim((string) pathinfo($file, PATHINFO_FILENAME));
                $row = ['row' => count($plan) + 1, 'file' => $file, 'sinta_id' => $sintaId, 'name' => '', 'author_id' => null, 'entry' => $index, 'status' => self::NEW, 'note' => ''];

                $profile = $profiles->get($sintaId);
                $problem = match (true) {
                    ! in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), self::EXTENSIONS, true) => [self::UNSUPPORTED, 'Format harus JPG, PNG, atau WEBP.'],
                    preg_match('/^\d+$/', $sintaId) !== 1 => [self::BAD_NAME, 'Nama file harus ID SINTA dosen saja, mis. 5979661.jpg.'],
                    $profile === null => [self::UNKNOWN, "Tidak ada dosen ber-ID SINTA {$sintaId}."],
                    isset($seen[$sintaId]) => [self::DUPLICATE, "Foto untuk ID SINTA {$sintaId} sudah ada di file {$seen[$sintaId]}."],
                    (int) $stat['size'] > self::MAX_PHOTO_BYTES => [self::TOO_LARGE, 'Ukuran foto maksimal 10 MB.'],
                    ! $this->isReadableImage((string) $zip->getFromIndex($index)) => [self::INVALID, 'File rusak atau bukan gambar.'],
                    default => null,
                };

                if ($profile !== null) {
                    $row['name'] = (string) $profile->author?->name;
                    $row['author_id'] = (int) $profile->author_id;
                }
                if ($problem !== null) {
                    [$row['status'], $row['note']] = $problem;
                    $plan[] = $row;

                    continue;
                }

                $seen[$sintaId] = $file;
                $hasPhoto = filled($profile->photo_url);
                $plan[] = [...$row, 'status' => $hasPhoto ? self::REPLACE : self::NEW];
            }

            if ($plan === []) {
                throw new ImportFileException('ZIP tidak berisi foto.');
            }

            return $plan;
        } finally {
            $zip->close();
        }
    }

    /**
     * Menyimpan foto berstatus baru atau ganti. Mengembalikan jumlah dosen yang fotonya diperbarui.
     *
     * @param  array<int, array<string, mixed>>  $plan
     *
     * @throws ImportFileException
     */
    public function apply(string $zipPath, array $plan): int
    {
        $zip = $this->open($zipPath);
        $updated = 0;

        try {
            foreach ($plan as $row) {
                if (! in_array($row['status'], [self::NEW, self::REPLACE], true)) {
                    continue;
                }
                $profile = LecturerProfile::query()->find($row['author_id']);
                if ($profile === null) {
                    continue;
                }

                try {
                    $stored = $this->photos->storeContents((string) $zip->getFromIndex((int) $row['entry']));
                } catch (InvalidArgumentException) {
                    continue; // lolos pemeriksaan pratinjau tetapi gagal didekode; foto lama dibiarkan
                }

                $previous = $profile->photo_url;
                $profile->update(['photo_url' => $stored]);
                $this->photos->delete($previous);
                $updated++;
            }
        } finally {
            $zip->close();
        }

        Cache::forget(ResearchMatchService::CACHE_KEY);

        return $updated;
    }

    /** @throws ImportFileException */
    private function open(string $zipPath): ZipArchive
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::RDONLY) !== true) {
            throw new ImportFileException('File ZIP tidak bisa dibuka. Pastikan formatnya .zip (bukan .rar atau .7z).');
        }

        return $zip;
    }

    /** Folder dan file bawaan sistem operasi (mis. __MACOSX, Thumbs.db, .DS_Store) bukan foto. */
    private function isIgnored(string $name): bool
    {
        $base = basename($name);

        return str_ends_with($name, '/') || str_starts_with($name, '__MACOSX/') || str_starts_with($base, '.')
            || strcasecmp($base, 'Thumbs.db') === 0 || strcasecmp($base, 'desktop.ini') === 0;
    }

    private function isReadableImage(string $contents): bool
    {
        $info = @getimagesizefromstring($contents);

        return $info !== false && in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true);
    }
}
