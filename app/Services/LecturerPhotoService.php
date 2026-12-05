<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Foto dosen unggahan admin. File disimpan di storage (volume yang bertahan di Docker) dan disajikan
 * lewat route publik /foto-dosen/{file}, jadi tidak bergantung pada storage:link. photo_url berisi
 * "foto-dosen/{nama-file}" sehingga komponen avatar cukup memakai asset(). Foto lama dari impor
 * (path di public/) tidak pernah disentuh di sini.
 */
class LecturerPhotoService
{
    public const URL_PREFIX = 'foto-dosen/';

    private const DIRECTORY = 'lecturer-photos';

    /** Simpan foto baru dan kembalikan nilai untuk photo_url. */
    public function store(UploadedFile $photo): string
    {
        $name = Str::uuid()->toString().'.'.$photo->extension();
        $photo->storeAs(self::DIRECTORY, $name, 'local');

        return self::URL_PREFIX.$name;
    }

    /** Hapus file foto bila photo_url menunjuk foto unggahan; nilai lain diabaikan. */
    public function delete(?string $photoUrl): void
    {
        $name = $this->fileName($photoUrl);
        if ($name !== null) {
            Storage::disk('local')->delete(self::DIRECTORY.'/'.$name);
        }
    }

    /** Path absolut file foto unggahan, atau null bila namanya tidak valid atau filenya tidak ada. */
    public function path(string $file): ?string
    {
        if (preg_match('/^[A-Za-z0-9-]+\.(jpg|jpeg|png|webp)$/', $file) !== 1) {
            return null;
        }
        $relative = self::DIRECTORY.'/'.$file;

        return Storage::disk('local')->exists($relative) ? Storage::disk('local')->path($relative) : null;
    }

    private function fileName(?string $photoUrl): ?string
    {
        if ($photoUrl === null || ! str_starts_with($photoUrl, self::URL_PREFIX)) {
            return null;
        }
        $name = substr($photoUrl, strlen(self::URL_PREFIX));

        return preg_match('/^[A-Za-z0-9-]+\.(jpg|jpeg|png|webp)$/', $name) === 1 ? $name : null;
    }
}
