<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\CoverImage;
use PHPUnit\Framework\TestCase;

class CoverImageTest extends TestCase
{
    public function test_tema_ditentukan_dari_nama_fakultas(): void
    {
        $this->assertSame('teknik', CoverImage::resolveTheme('Fakultas Teknik', []));
        $this->assertSame('ekonomi', CoverImage::resolveTheme('Ekonomi dan Bisnis', []));
        $this->assertSame('kedokteran', CoverImage::resolveTheme('Kedokteran', []));
        $this->assertSame('hukum', CoverImage::resolveTheme('Hukum', []));
        $this->assertSame('pendidikan', CoverImage::resolveTheme('Pendidikan', []));
    }

    public function test_prodi_komputer_mengalahkan_fakultas(): void
    {
        $this->assertSame('komputer', CoverImage::resolveTheme('Teknik', ['Teknik Informatika']));
        $this->assertSame('komputer', CoverImage::resolveTheme('Teknik', ['Sistem Informasi']));
        $this->assertSame('teknik', CoverImage::resolveTheme('Teknik', ['Teknik Sipil']));
    }

    public function test_fakultas_kampus_dipetakan_ke_tema(): void
    {
        $this->assertSame('ekonomi', CoverImage::resolveTheme('Ekonomi dan Bisnis', ['Manajemen S1']));
        $this->assertSame('pendidikan', CoverImage::resolveTheme('Ilmu Budaya', ['Bahasa Inggris']));
        $this->assertSame('pendidikan', CoverImage::resolveTheme('Sekolah Pascasarjana', ['Magister Akuntansi']));
    }

    public function test_tema_tidak_dikenal_jatuh_ke_pendidikan(): void
    {
        $this->assertSame('pendidikan', CoverImage::resolveTheme('Fakultas Misterius', []));
    }

    public function test_pilihan_sampul_konsisten_dengan_versi_javascript(): void
    {
        // djb2("a") = 177670 (genap) -> varian 0; djb2("b") = 177671 (ganjil) -> varian 1.
        $this->assertSame('/images/covers/robot.png', CoverImage::cover('teknik', 'a')['src']);
        $this->assertSame('/images/covers/city.png', CoverImage::cover('teknik', 'b')['src']);
    }

    public function test_seed_yang_sama_selalu_menghasilkan_sampul_yang_sama(): void
    {
        $this->assertSame(
            CoverImage::cover('komputer', 'Judul karya uji'),
            CoverImage::cover('komputer', 'Judul karya uji'),
        );
    }

    public function test_hero_tersedia_untuk_semua_tema_dan_ada_cadangan(): void
    {
        foreach (['teknik', 'komputer', 'ekonomi', 'kedokteran', 'pendidikan', 'hukum'] as $theme) {
            $this->assertStringStartsWith('/images/heroes/', CoverImage::hero($theme)['src']);
        }
        $this->assertSame(CoverImage::hero('pendidikan'), CoverImage::hero('tidak-ada'));
    }
}
