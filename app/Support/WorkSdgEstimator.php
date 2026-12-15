<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Work;

/**
 * Perkiraan keselarasan SDG dosen dari matching words SDG (SdgKeywords) pada judul dan road map
 * karyanya. Karya dari ekspor SINTA tidak punya data SDG, jadi hasil ini hanya perkiraan, bukan
 * klasifikasi resmi.
 */
final class WorkSdgEstimator
{
    private const MIN_WORKS = 2;

    /**
     * @param  iterable<Work>  $works
     * @return array<int, int> nomor SDG => jumlah karya, terbanyak dulu
     */
    public static function estimate(iterable $works): array
    {
        $counts = [];

        foreach ($works as $work) {
            foreach (array_keys(SdgKeywords::match($work->title.' '.$work->roadmap_note)) as $number) {
                $counts[$number] = ($counts[$number] ?? 0) + 1;
            }
        }

        $counts = array_filter($counts, fn (int $count): bool => $count >= self::MIN_WORKS);
        arsort($counts);

        return $counts;
    }
}
