<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Struktur tampilan profil dan direktori dosen: bagian, urutan, dan keadaan kosong. */
class ProfileDesignTest extends TestCase
{
    use RefreshDatabase;

    public function test_profil_memiliki_bagian_utama_dengan_judul_dan_urutan_yang_benar(): void
    {
        Fixtures::lecturer('Andi Wijaya', 'andi-wijaya', true, null, ['title_prefix' => 'Dr.', 'title_suffix' => 'M.T.', 'scopus_h_index' => 3, 'gs_h_index' => 7, 'sinta_score_overall' => 1250]);

        $this->get(route('maestro.show', 'andi-wijaya'))->assertOk()
            ->assertSeeInOrder(['Dr. Andi Wijaya', 'M.T.', 'Indeks &amp; sitasi', 'Scopus', 'Google Scholar', 'Skor SINTA', 'Karya penelitian dan PkM'], false)
            ->assertSee('1.250', false);
    }

    public function test_gelar_belakang_ditampilkan_terpisah_dari_nama(): void
    {
        Fixtures::lecturer('Andi Wijaya', 'andi-wijaya', true, null, ['title_suffix' => 'S.E., M.M., MOS.']);

        $this->get(route('maestro.show', 'andi-wijaya'))->assertOk()
            ->assertSee('<span class="pf-titles">, S.E., M.M., MOS.</span>', false);
    }

    public function test_sumber_tanpa_data_menampilkan_keterangan_kosong_dan_wos_disembunyikan(): void
    {
        Fixtures::lecturer('Budi Santoso', 'budi-santoso');

        $html = $this->get(route('maestro.show', 'budi-santoso'))->assertOk()->getContent();

        $this->assertGreaterThanOrEqual(2, substr_count($html, 'Belum ada data'), 'Scopus dan Google Scholar kosong');
        $this->assertStringNotContainsString('Web of Science', $html, 'WOS hanya tampil bila dosen punya dokumen di sana');
        $this->assertStringContainsString('is-zero', $html, 'kartu jumlah karya yang nol tampil redup');
    }

    public function test_direktori_menampilkan_kartu_dengan_h_index_dan_paginasi_berbahasa_indonesia(): void
    {
        foreach (range(1, 30) as $i) {
            Fixtures::lecturer("Dosen Nomor {$i}", "dosen-{$i}", true, null, ['scopus_h_index' => $i]);
        }

        $this->get(route('maestro.index'))->assertOk()
            ->assertSee('class="lc-h"', false)
            ->assertSee('Menampilkan')->assertSee('sampai')->assertSee('hasil')
            ->assertDontSee('Showing');
    }
}
