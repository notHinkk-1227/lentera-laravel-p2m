<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Work;

/**
 * Sampul pixel-art per tema bidang keilmuan. Port dari lib/cover-images.ts + resolveCoverTheme
 * (proyek lama). Pilihan gambar ditentukan hash judul, jadi karya yang sama SELALU memakai
 * gambar yang sama, tetapi karya satu tema tidak semuanya identik.
 */
final class CoverImage
{
    /** @var array<string, array<int, array{src:string, position:string}>> */
    private const COVERS = [
        'teknik' => [
            ['src' => '/images/covers/robot.png', 'position' => 'center 20%'],
            ['src' => '/images/covers/city.png', 'position' => 'center'],
        ],
        'komputer' => [
            ['src' => '/images/covers/monolith.png', 'position' => 'center 60%'],
            ['src' => '/images/covers/forest.png', 'position' => 'center 45%'],
        ],
        'ekonomi' => [['src' => '/images/covers/shop.png', 'position' => 'center 35%']],
        'kedokteran' => [['src' => '/images/covers/meadow.png', 'position' => 'center']],
        'pendidikan' => [
            ['src' => '/images/covers/balloon.png', 'position' => 'center 50%'],
            ['src' => '/images/covers/sunset.png', 'position' => 'center 30%'],
        ],
        'hukum' => [
            ['src' => '/images/covers/night.png', 'position' => 'center 30%'],
            ['src' => '/images/covers/door.png', 'position' => 'center'],
        ],
    ];

    /** @var array<string, array{src:string, position:string}> */
    private const HEROES = [
        'teknik' => ['src' => '/images/heroes/city.png', 'position' => 'center 70%'],
        'komputer' => ['src' => '/images/heroes/monolith.png', 'position' => 'center 70%'],
        'ekonomi' => ['src' => '/images/heroes/shop.png', 'position' => 'center 45%'],
        'kedokteran' => ['src' => '/images/heroes/meadow.png', 'position' => 'center 70%'],
        'pendidikan' => ['src' => '/images/heroes/sunset.png', 'position' => 'center 25%'],
        'hukum' => ['src' => '/images/heroes/night.png', 'position' => 'center 20%'],
    ];

    /**
     * @param  array<int, string>  $programNames  nama prodi karya (satu atau lebih)
     */
    public static function resolveTheme(string $facultyName, array $programNames): string
    {
        foreach ($programNames as $name) {
            if (preg_match('/komputer|informatika|sistem informasi|data science|perangkat lunak/i', $name) === 1) {
                return 'komputer';
            }
        }

        return self::themeFromText($facultyName)
            ?? self::themeFromText(implode(' ', $programNames))
            ?? 'pendidikan';
    }

    /** @return array{src:string, position:string} */
    public static function cover(string $theme, string $seed): array
    {
        $variants = self::COVERS[$theme] ?? self::COVERS['pendidikan'];

        return $variants[self::hash($seed) % count($variants)];
    }

    /** @return array{src:string, position:string} */
    public static function hero(string $theme): array
    {
        return self::HEROES[$theme] ?? self::HEROES['pendidikan'];
    }

    /**
     * Sampul untuk satu karya. Butuh relasi faculty dan studyProgram sudah dimuat.
     *
     * @return array{src:string, position:string}
     */
    public static function forWork(Work $article): array
    {
        $theme = self::resolveTheme(
            (string) $article->faculty?->name,
            array_filter([$article->studyProgram?->name]),
        );

        return self::cover($theme, $article->title);
    }

    private static function themeFromText(string $text): ?string
    {
        return match (true) {
            preg_match('/teknik|sains|teknologi/i', $text) === 1 => 'teknik',
            preg_match('/ekonomi|bisnis|manajemen|akuntansi/i', $text) === 1 => 'ekonomi',
            preg_match('/kedokteran|kesehatan|farmasi|keperawatan/i', $text) === 1 => 'kedokteran',
            preg_match('/hukum/i', $text) === 1 => 'hukum',
            preg_match('/pendidikan|keguruan|sosial|bahasa|budaya|seni|desain|psikologi|pascasarjana/i', $text) === 1 => 'pendidikan',
            default => null,
        };
    }

    /**
     * Hash djb2 atas unit UTF-16, sama persis dengan versi JavaScript (charCodeAt) di proyek lama,
     * sehingga pemilihan gambar identik antar platform.
     */
    private static function hash(string $value): int
    {
        $hash = 5381;
        $units = unpack('v*', mb_convert_encoding($value, 'UTF-16LE', 'UTF-8')) ?: [];
        foreach ($units as $unit) {
            $hash = (($hash << 5) + $hash + $unit) & 0xFFFFFFFF;
        }

        return $hash;
    }
}
