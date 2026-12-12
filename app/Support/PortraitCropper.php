<?php

declare(strict_types=1);

namespace App\Support;

use GdImage;
use InvalidArgumentException;
use RuntimeException;

/**
 * Memotong foto dosen menjadi persegi 400x400 (JPEG) dengan kepala di tengah, karena avatar ditampilkan
 * dalam lingkaran. Letak kepala dicari dari latar foto studio yang polos: baris teratas yang warnanya berbeda
 * dari latar adalah puncak kepala, dan rata-rata posisi piksel di bawahnya adalah garis tengah wajah. Bila
 * kepala tidak ditemukan (latar ramai), potongan diambil dari bagian atas tengah foto.
 */
final class PortraitCropper
{
    public const SIZE = 400;

    private const QUALITY = 88;

    /** Pencarian kepala dilakukan pada salinan kecil supaya cepat untuk foto beresolusi tinggi. */
    private const ANALYSIS_WIDTH = 300;

    /** Selisih kecerahan minimal (0-255) agar piksel dianggap bukan latar. */
    private const BACKDROP_DIFFERENCE = 22;

    /** Ruang kosong di atas kepala, sebagai bagian dari sisi potongan. */
    private const HEADROOM = 0.13;

    /** Lebar potongan untuk foto potret setengah badan, sebagai bagian dari lebar foto. */
    private const PORTRAIT_WIDTH = 0.68;

    /**
     * @throws InvalidArgumentException bila isi file bukan gambar yang bisa dibaca
     * @throws RuntimeException bila ekstensi GD tidak terpasang
     */
    public function toSquareJpeg(string $contents): string
    {
        if (! function_exists('imagecreatefromstring')) {
            throw new RuntimeException('Ekstensi PHP GD belum terpasang, foto tidak bisa diproses.');
        }

        $image = @imagecreatefromstring($contents);
        if ($image === false) {
            throw new InvalidArgumentException('File bukan gambar yang bisa dibaca.');
        }
        $image = $this->uprightFromExif($image, $contents);

        [$x, $y, $side] = $this->cropBox($image);
        $canvas = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255)); // PNG transparan jadi putih
        imagecopyresampled($canvas, $image, 0, 0, $x, $y, self::SIZE, self::SIZE, $side, $side);

        ob_start();
        imagejpeg($canvas, null, self::QUALITY);

        return (string) ob_get_clean();
    }

    /**
     * Kotak potong persegi pada gambar asli.
     *
     * @return array{0: int, 1: int, 2: int} x, y, dan panjang sisi
     */
    public function cropBox(GdImage $image): array
    {
        $width = imagesx($image);
        $height = imagesy($image);

        $sample = $width > self::ANALYSIS_WIDTH ? imagescale($image, self::ANALYSIS_WIDTH) : $image;
        $scale = $sample === false ? 1.0 : imagesx($sample) / $width;
        [$headTop, $centerX] = $sample === false ? [null, null] : $this->locateHead($sample);

        $headTop = $headTop === null ? $height * 0.05 : $headTop / $scale;
        $centerX = $centerX === null ? $width / 2 : $centerX / $scale;

        $side = $height >= $width * 1.3 ? (int) round($width * self::PORTRAIT_WIDTH) : min($width, $height);
        $x = (int) round(max(0, min($width - $side, $centerX - $side / 2)));
        $y = (int) round(max(0, min($height - $side, $headTop - $side * self::HEADROOM)));

        return [$x, $y, $side];
    }

    /**
     * Puncak kepala dan garis tengahnya, atau [null, null] bila tidak ada yang menonjol dari latar.
     *
     * @return array{0: ?int, 1: ?float}
     */
    private function locateHead(GdImage $image): array
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $minimumHits = max(3, (int) round($width * 0.028));

        $headTop = null;
        for ($y = 2; $y < (int) ($height * 0.5) && $headTop === null; $y++) {
            $hits = 0;
            for ($x = (int) ($width * 0.2); $x < (int) ($width * 0.8); $x++) {
                $hits += $this->differsFromBackdrop($image, $x, $y) ? 1 : 0;
            }
            if ($hits >= $minimumHits) {
                $headTop = $y;
            }
        }
        if ($headTop === null) {
            return [null, null];
        }

        $sum = 0;
        $count = 0;
        $bottom = min($height, $headTop + (int) round($height * 0.19));
        for ($y = $headTop; $y < $bottom; $y++) {
            for ($x = (int) ($width * 0.15); $x < (int) ($width * 0.85); $x++) {
                if ($this->differsFromBackdrop($image, $x, $y)) {
                    $sum += $x;
                    $count++;
                }
            }
        }

        return [$headTop, $count > 0 ? $sum / $count : null];
    }

    /** Latar dibaca dari tepi kiri dan kanan pada baris yang sama, supaya vinyet studio tidak mengecoh. */
    private function differsFromBackdrop(GdImage $image, int $x, int $y): bool
    {
        $backdrop = ($this->brightness($image, 2, $y) + $this->brightness($image, imagesx($image) - 3, $y)) / 2;

        return abs($this->brightness($image, $x, $y) - $backdrop) > self::BACKDROP_DIFFERENCE;
    }

    private function brightness(GdImage $image, int $x, int $y): float
    {
        $rgb = imagecolorsforindex($image, (int) imagecolorat($image, $x, $y));

        return 0.299 * $rgb['red'] + 0.587 * $rgb['green'] + 0.114 * $rgb['blue'];
    }

    /** Foto dari ponsel sering disimpan miring dengan tanda orientasi EXIF; putar agar tegak. */
    private function uprightFromExif(GdImage $image, string $contents): GdImage
    {
        if (! function_exists('exif_read_data') || ! str_starts_with($contents, "\xFF\xD8")) {
            return $image;
        }

        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($contents));
        $angle = match ((int) (is_array($exif) ? ($exif['Orientation'] ?? 1) : 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);

        return $rotated === false ? $image : $rotated;
    }
}
