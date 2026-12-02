<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Semua karya yang disimpan admin langsung tampil di publik. Kolom status dipertahankan
 * (hanya PUBLISHED untuk saat ini) supaya status draf/disembunyikan bisa ditambah nanti.
 */
enum WorkStatus: string
{
    case Published = 'PUBLISHED';

    public function label(): string
    {
        return match ($this) {
            self::Published => 'Terbit',
        };
    }

    /** Kelas Bootstrap 5.3 untuk badge status. */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Published => 'text-bg-success',
        };
    }
}
