<?php

declare(strict_types=1);

namespace App\Support;

/** Bentuk pembanding judul karya: huruf kecil, tanpa tanda baca dan spasi ganda. */
final class TitleKey
{
    public static function normalize(string $title): string
    {
        $title = mb_strtolower($title);
        $title = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $title);

        return trim($title);
    }

    /** sha1 dari judul yang dinormalkan; kunci unik (jenis, tahun, hash) pada tabel works. */
    public static function hash(string $title): string
    {
        return sha1(self::normalize($title));
    }
}
