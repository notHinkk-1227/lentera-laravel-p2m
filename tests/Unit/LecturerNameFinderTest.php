<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\LecturerNameFinder;
use PHPUnit\Framework\TestCase;

/** Pencocokan nama dosen di dalam teks penulis bebas dari ekspor SINTA. */
class LecturerNameFinderTest extends TestCase
{
    private LecturerNameFinder $finder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->finder = new LecturerNameFinder([
            ['id' => 1, 'name' => 'Rini Handayani'],
            ['id' => 2, 'name' => 'Rini Handayani Putri'],
            ['id' => 3, 'name' => 'Aminudin'],
            ['id' => 4, 'name' => 'R. Ait Novatiani'],
            ['id' => 5, 'name' => "Sa'adah"],
            ['id' => 6, 'name' => 'Dewi Sartika'],
            ['id' => 7, 'name' => 'Dewi Sartika'],
            ['id' => 8, 'name' => 'Budi Santoso', 'aliases' => ['Budi S. Santoso']],
            ['id' => 9, 'name' => 'Agatha Rinta Suhardi'],
            ['id' => 10, 'name' => 'Siti Nurhaliza'],
        ]);
    }

    /** @return array<int, int> */
    private function ids(string $text): array
    {
        return array_column($this->finder->find($text), 'id');
    }

    public function test_nama_yang_lebih_panjang_menang_atas_nama_yang_termuat_di_dalamnya(): void
    {
        $this->assertSame([2, 8], $this->ids('Rini Handayani Putri; Budi Santoso'));
        $this->assertSame([1], $this->ids('Rini Handayani; Orang Lain'));
    }

    public function test_gelar_pemisah_dan_inisial_tidak_mengganggu(): void
    {
        $this->assertSame([1, 8], $this->ids('Dr. Rini Handayani, M.T. dan Budi Santoso, S.E.'));
        $this->assertSame([4], $this->ids('Ait Novatiani'));
        $this->assertSame([4], $this->ids('R. Ait Novatiani, S.T.'));
    }

    public function test_nama_yang_menempel_tanpa_pemisah_tetap_ditemukan(): void
    {
        $this->assertSame([9], $this->ids('Hastin Umi Anisah Acai Sudirman Agatha Rinta Suhardi Arif Widyatama'));
    }

    public function test_aksen_dan_huruf_besar_kecil_diabaikan(): void
    {
        $this->assertSame([10], $this->ids('SÍTÍ NÙRHALIZA'));
        $this->assertSame([5], $this->ids("SA'ADAH, SE"));
    }

    public function test_nama_satu_kata_hanya_cocok_bila_berdiri_sendiri_sebagai_segmen(): void
    {
        $this->assertSame([], $this->ids('Dana Aminudin; Orang Lain'));
        $this->assertSame([3], $this->ids('Aminudin, S.Kom., M.Kom.'));
        $this->assertSame([8, 3], $this->ids('Budi Santoso dan Aminudin'));
    }

    public function test_nama_kembar_tidak_dipakai_dan_dilaporkan(): void
    {
        $this->assertSame([], $this->ids('Dewi Sartika'));
        $this->assertSame(['Dewi Sartika / Dewi Sartika'], $this->finder->duplicates());
    }

    public function test_urutan_hasil_mengikuti_kemunculan_di_teks(): void
    {
        $this->assertSame([8, 1], $this->ids('Budi Santoso; Rini Handayani'));
    }

    public function test_teks_kosong_tidak_menemukan_siapa_pun(): void
    {
        $this->assertSame([], $this->ids(''));
        $this->assertSame([], $this->ids('[dan 10 lainnya] dkk'));
    }
}
