<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\LecturerProfile;
use App\Services\ScholarIdImportService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Impor ID Google Scholar dari CSV dan tautan profil di halaman dosen. */
class ScholarIdImportTest extends TestCase
{
    use RefreshDatabase;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();

        $this->file = (string) tempnam(sys_get_temp_dir(), 'gs');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);

        parent::tearDown();
    }

    /** @param  array<int, array<int, string>>  $rows */
    private function writeCsv(array $rows): void
    {
        $lines = ['sinta_id,name,klik_untuk_cari,gs_url_atau_id'];
        foreach ($rows as [$sintaId, $name, $value]) {
            $lines[] = "{$sintaId},{$name},https://scholar.google.com/citations?view_op=search_authors,{$value}";
        }
        file_put_contents($this->file, implode("\r\n", $lines)."\r\n");
    }

    private function scholarIdOf(string $sintaId): ?string
    {
        return LecturerProfile::query()->where('sinta_id', $sintaId)->value('scholar_id');
    }

    public function test_menyimpan_id_scholar_dari_id_polos_dan_dari_url_profil(): void
    {
        Fixtures::lecturer('Aan Amalia', 'aan-amalia', true, null, ['sinta_id' => '111']);
        Fixtures::lecturer('Budi Santoso', 'budi-santoso', true, null, ['sinta_id' => '222']);
        $this->writeCsv([
            ['111', 'Aan Amalia', 'pi8kgYwAAAAJ'],
            ['222', 'Budi Santoso', 'https://scholar.google.com/citations?user=6iL2zOkAAAAJ&hl=id'],
        ]);

        $this->artisan('lentera:import-scholar', ['file' => $this->file, '--apply' => true])->assertSuccessful();

        $this->assertSame('pi8kgYwAAAAJ', $this->scholarIdOf('111'));
        $this->assertSame('6iL2zOkAAAAJ', $this->scholarIdOf('222'));
    }

    public function test_tanpa_apply_tidak_menyimpan_apa_pun(): void
    {
        Fixtures::lecturer('Aan Amalia', 'aan-amalia', true, null, ['sinta_id' => '111']);
        $this->writeCsv([['111', 'Aan Amalia', 'pi8kgYwAAAAJ']]);

        $this->artisan('lentera:import-scholar', ['file' => $this->file])->assertSuccessful();

        $this->assertNull($this->scholarIdOf('111'));
    }

    public function test_baris_bermasalah_dilewati_dan_baris_lain_tetap_masuk(): void
    {
        Fixtures::lecturer('Aan Amalia', 'aan-amalia', true, null, ['sinta_id' => '111']);
        Fixtures::lecturer('Budi Santoso', 'budi-santoso', true, null, ['sinta_id' => '222']);
        Fixtures::lecturer('Citra Lestari', 'citra-lestari', true, null, ['sinta_id' => '333']);
        $this->writeCsv([
            ['111', 'Aan Amalia', ''],
            ['222', 'Budi Santoso', 'bukan-id'],
            ['999', 'Tidak Ada', 'C3V8nEYAAAAJ'],
            ['333', 'Citra Lestari', 'ewQPEfYAAAAJ'],
        ]);

        $plan = (new ScholarIdImportService)->plan($this->file);
        $this->assertSame(
            [ScholarIdImportService::EMPTY, ScholarIdImportService::INVALID, ScholarIdImportService::UNKNOWN, ScholarIdImportService::NEW],
            array_column($plan, 'status'),
        );

        $this->artisan('lentera:import-scholar', ['file' => $this->file, '--apply' => true])->assertSuccessful();

        $this->assertNull($this->scholarIdOf('111'));
        $this->assertNull($this->scholarIdOf('222'));
        $this->assertSame('ewQPEfYAAAAJ', $this->scholarIdOf('333'));
    }

    public function test_id_scholar_yang_sama_tidak_diberikan_ke_dua_dosen(): void
    {
        Fixtures::lecturer('Aan Amalia', 'aan-amalia', true, null, ['sinta_id' => '111']);
        Fixtures::lecturer('Budi Santoso', 'budi-santoso', true, null, ['sinta_id' => '222']);
        $this->writeCsv([
            ['111', 'Aan Amalia', 'pi8kgYwAAAAJ'],
            ['222', 'Budi Santoso', 'pi8kgYwAAAAJ'],
        ]);

        $this->artisan('lentera:import-scholar', ['file' => $this->file, '--apply' => true])->assertSuccessful();

        $this->assertSame('pi8kgYwAAAAJ', $this->scholarIdOf('111'));
        $this->assertNull($this->scholarIdOf('222'));
    }

    public function test_aman_diulang_dan_mengubah_id_yang_berbeda(): void
    {
        Fixtures::lecturer('Aan Amalia', 'aan-amalia', true, null, ['sinta_id' => '111', 'scholar_id' => 'lamaLamaLama']);
        $this->writeCsv([['111', 'Aan Amalia', 'pi8kgYwAAAAJ']]);

        $this->artisan('lentera:import-scholar', ['file' => $this->file, '--apply' => true])->assertSuccessful();
        $this->artisan('lentera:import-scholar', ['file' => $this->file, '--apply' => true])->assertSuccessful();

        $this->assertSame('pi8kgYwAAAAJ', $this->scholarIdOf('111'));
        $this->assertSame([ScholarIdImportService::SAME], array_column((new ScholarIdImportService)->plan($this->file), 'status'));
    }

    public function test_file_tanpa_kolom_wajib_ditolak(): void
    {
        file_put_contents($this->file, "nama,lain\r\nA,B\r\n");

        $this->artisan('lentera:import-scholar', ['file' => $this->file])->assertFailed();
    }

    public function test_profil_menampilkan_kartu_scopus_dan_scholar_dengan_tautan(): void
    {
        Fixtures::lecturer('Aan Amalia', 'aan-amalia', true, null, [
            'scholar_id' => 'pi8kgYwAAAAJ', 'scopus_author_id' => '57200000001', 'gs_docs' => 11, 'scopus_docs' => 3,
        ]);

        $this->get(route('maestro.show', 'aan-amalia'))
            ->assertOk()
            ->assertSee('https://scholar.google.com/citations?user=pi8kgYwAAAAJ&amp;hl=id', false)
            ->assertSee('https://www.scopus.com/authid/detail.uri?authorId=57200000001', false)
            ->assertSee('Buka profil Google Scholar')
            ->assertSee('Buka profil Scopus');
    }

    public function test_kartu_scopus_tanpa_id_scopus_menaut_ke_tab_scopus_di_profil_sinta(): void
    {
        Fixtures::lecturer('Aan Amalia', 'aan-amalia', true, null, ['sinta_id' => '6676790', 'scopus_docs' => 3]);

        $this->get(route('maestro.show', 'aan-amalia'))
            ->assertOk()
            ->assertSee('href="https://sinta.kemdiktisaintek.go.id/authors/profile/6676790/?view=scopus"', false)
            ->assertSee('Lihat data Scopus di SINTA')
            ->assertDontSee('Buka profil Scopus');
    }

    public function test_kartu_scopus_mengutamakan_id_scopus_daripada_profil_sinta(): void
    {
        Fixtures::lecturer('Aan Amalia', 'aan-amalia', true, null, ['sinta_id' => '6676790', 'scopus_author_id' => '57200000001']);

        $this->get(route('maestro.show', 'aan-amalia'))
            ->assertOk()
            ->assertSee('https://www.scopus.com/authid/detail.uri?authorId=57200000001', false)
            ->assertSee('Buka profil Scopus')
            ->assertDontSee('?view=scopus', false);
    }

    public function test_database_menolak_id_scholar_ganda_tetapi_membolehkan_banyak_yang_kosong(): void
    {
        Fixtures::lecturer('Aan Amalia', 'aan-amalia', true, null, ['scholar_id' => 'pi8kgYwAAAAJ']);
        Fixtures::lecturer('Budi Santoso', 'budi-santoso');
        Fixtures::lecturer('Citra Lestari', 'citra-lestari');
        $this->assertSame(2, LecturerProfile::query()->whereNull('scholar_id')->count());

        $this->expectException(QueryException::class);
        Fixtures::lecturer('Dewi Sari', 'dewi-sari', true, null, ['scholar_id' => 'pi8kgYwAAAAJ']);
    }

    public function test_id_yang_akan_diganti_ditampilkan_sebelum_disimpan(): void
    {
        Fixtures::lecturer('Aan Amalia', 'aan-amalia', true, null, ['sinta_id' => '111', 'scholar_id' => 'lamaLamaLama']);
        $this->writeCsv([['111', 'Aan Amalia', 'pi8kgYwAAAAJ']]);

        $this->artisan('lentera:import-scholar', ['file' => $this->file])
            ->expectsOutputToContain('akan DIGANTI')->assertSuccessful();

        $this->assertSame('lamaLamaLama', $this->scholarIdOf('111'));
    }

    public function test_kartu_scopus_tanpa_id_tidak_menampilkan_pesan_tetapi_scholar_menampilkan(): void
    {
        Fixtures::lecturer('Budi Santoso', 'budi-santoso');

        $html = $this->get(route('maestro.show', 'budi-santoso'))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'Tautan profil belum tersedia'), 'hanya kartu Google Scholar yang menyebutnya');
    }

    public function test_kartu_scholar_berada_di_atas_empat_kartu_jumlah_karya(): void
    {
        Fixtures::lecturer('Aan Amalia', 'aan-amalia', true, null, ['scholar_id' => 'pi8kgYwAAAAJ']);

        $html = $this->get(route('maestro.show', 'aan-amalia'))->assertOk()->getContent();

        $scholar = strpos($html, 'Buka profil Google Scholar');
        $this->assertNotFalse($scholar);
        foreach (['Penelitian', 'PkM', 'HKI', 'Buku'] as $label) {
            $this->assertLessThan(strpos($html, '<span class="pf-count-label">'.$label.'</span>'), $scholar, "kartu Scholar harus di atas kartu {$label}");
        }
    }

    public function test_profil_tanpa_id_menampilkan_kartu_tanpa_tautan(): void
    {
        Fixtures::lecturer('Budi Santoso', 'budi-santoso');

        $this->get(route('maestro.show', 'budi-santoso'))
            ->assertOk()
            ->assertSee('Tautan profil belum tersedia')
            ->assertDontSee('Buka profil Google Scholar');
    }
}
