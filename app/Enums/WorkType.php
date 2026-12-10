<?php

declare(strict_types=1);

namespace App\Enums;

/** Jenis karya. Satu kosakata untuk input admin maupun ekspor SINTA (SINTA "RISET" = RESEARCH). */
enum WorkType: string
{
    case Research = 'RESEARCH';
    case Pkm = 'PKM';
    case Hki = 'HKI';
    case Buku = 'BUKU';

    /** Label sesuai bahasa aktif (situs publik bisa berbahasa Inggris; admin selalu Indonesia). */
    public function label(): string
    {
        return __(match ($this) {
            self::Research => 'Penelitian',
            self::Pkm => 'PkM',
            self::Hki => 'HKI',
            self::Buku => 'Buku',
        });
    }

    /**
     * Hanya penelitian dan PkM yang punya halaman rincian dan masuk katalog, pencarian, dan beranda.
     * HKI dan buku hanya tampil sebagai daftar singkat di profil dosen (MAESTRO), tanpa halaman rincian.
     */
    public function hasDetailPage(): bool
    {
        return $this === self::Research || $this === self::Pkm;
    }

    /** Hanya penelitian dan PkM yang punya topik roadmap. */
    public function hasRoadmap(): bool
    {
        return $this === self::Research || $this === self::Pkm;
    }

    /** Nilai ekspor SINTA ("RISET") dan nilai kanonis dipetakan ke satu jenis; null bila tidak dikenal. */
    public static function fromSinta(?string $value): ?self
    {
        return match (mb_strtoupper(trim((string) $value))) {
            'PKM' => self::Pkm,
            'RISET', 'RESEARCH' => self::Research,
            'HKI' => self::Hki,
            'BUKU' => self::Buku,
            default => null,
        };
    }
}
