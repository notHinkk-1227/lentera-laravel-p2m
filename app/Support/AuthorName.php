<?php

declare(strict_types=1);

namespace App\Support;

/** Bentuk pembanding nama orang: tanpa gelar, huruf kecil, dan tanpa tanda baca. */
final class AuthorName
{
    /** "Dr. Andi Wijaya, M.T." -> "andi wijaya" */
    public static function normalize(string $name): string
    {
        $name = mb_strtolower($name);
        $name = (string) preg_replace('/,.*$/u', '', $name);
        $name = (string) preg_replace('/\b(prof|dr|drs|dra|ir|h|hj|apt|ns)\b\.?/u', ' ', $name);
        $name = (string) preg_replace('/[^\p{L}\p{N} ]+/u', ' ', $name);

        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }
}
