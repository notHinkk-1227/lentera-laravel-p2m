<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Work;

/**
 * Perkiraan keselarasan SDG dosen dari kata kunci pada judul dan road map karyanya. Karya dari
 * ekspor SINTA tidak punya data SDG, jadi hasil ini hanya perkiraan, bukan klasifikasi resmi.
 */
final class WorkSdgEstimator
{
    private const MIN_WORKS = 2;

    private const KEYWORDS = [
        1 => ['kemiskinan', 'miskin', 'poverty'],
        2 => ['pangan', 'pertanian', 'petani', 'gizi', 'agriculture'],
        3 => ['kesehatan', 'medis', 'penyakit', 'antibiotik', 'klinis', 'health', 'medical'],
        4 => ['pendidikan', 'pembelajaran', 'siswa', 'sekolah', 'mahasiswa', 'literasi', 'education', 'learning'],
        5 => ['gender', 'perempuan', 'wanita'],
        6 => ['air bersih', 'sanitasi', 'irigasi', 'water'],
        7 => ['energi', 'surya', 'listrik', 'energy'],
        8 => ['umkm', 'ekonomi', 'kewirausahaan', 'keuangan', 'bisnis', 'pemasaran', 'tenaga kerja', 'economic', 'marketing'],
        9 => ['teknologi', 'digital', 'inovasi', 'blockchain', 'deep learning', 'machine learning', 'infrastruktur', 'industri', 'sistem informasi', 'software'],
        10 => ['kesenjangan', 'inklusi', 'disabilitas'],
        11 => ['perkotaan', 'permukiman', 'smart city', 'transportasi', 'desa wisata'],
        12 => ['limbah', 'sampah', 'daur ulang', 'berkelanjutan', 'sustainab'],
        13 => ['iklim', 'karbon', 'emisi', 'climate'],
        14 => ['laut', 'perikanan', 'pesisir', 'marine'],
        15 => ['hutan', 'lahan', 'biodiversitas', 'forest'],
        16 => ['tata kelola', 'pemerintah', 'hukum', 'keadilan', 'transparansi', 'etika', 'governance', 'pajak', 'audit'],
        17 => ['kemitraan', 'kerja sama', 'kolaborasi', 'partnership'],
    ];

    /**
     * @param  iterable<Work>  $works
     * @return array<int, int> nomor SDG => jumlah karya, terbanyak dulu
     */
    public static function estimate(iterable $works): array
    {
        $counts = [];

        foreach ($works as $work) {
            $text = mb_strtolower($work->title.' '.$work->roadmap_note);
            foreach (self::KEYWORDS as $number => $keywords) {
                // Hanya cocok di awal kata, supaya "laut" tidak mengenai "pelaut".
                $pattern = '/\b(?:'.implode('|', array_map(fn (string $k): string => preg_quote($k, '/'), $keywords)).')/u';
                if (preg_match($pattern, $text) === 1) {
                    $counts[$number] = ($counts[$number] ?? 0) + 1;
                }
            }
        }

        $counts = array_filter($counts, fn (int $count): bool => $count >= self::MIN_WORKS);
        arsort($counts);

        return $counts;
    }
}
