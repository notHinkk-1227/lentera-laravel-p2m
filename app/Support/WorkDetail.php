<?php

declare(strict_types=1);

namespace App\Support;

use App\Services\SintaExportReader;
use Illuminate\Support\Str;

/**
 * Rincian HKI dan buku disimpan lengkap di kolom detail (semua kolom ekspor SINTA), tetapi daftar karya
 * di profil dosen cukup menampilkan ringkasannya: kategori, status, pemegang, serta nomor dan tanggal
 * registrasi (HKI) atau kategori, penerbit, kota, ISBN, dan halaman (buku).
 */
final class WorkDetail
{
    public static function summary(?string $detail): string
    {
        if ($detail === null || $detail === '') {
            return '';
        }

        $parts = array_filter(
            explode(' · ', $detail),
            fn (string $part): bool => ! Str::startsWith($part, SintaExportReader::EXTRA_LABELS),
        );

        return implode(' · ', $parts);
    }
}
