<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Author;
use App\Models\Faculty;
use App\Models\StudyProgram;
use App\Repositories\WorkRepository;
use App\Services\ResearchMatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Riset Match: pencarian dosen yang cocok diajak berkolaborasi. */
class ResearchMatchTest extends TestCase
{
    use RefreshDatabase;

    private StudyProgram $informatika;

    private StudyProgram $sipil;

    private Author $andi;

    private Author $budi;

    private Author $citra;

    protected function setUp(): void
    {
        parent::setUp();

        $teknik = Faculty::create(['name' => 'Teknik']);
        $this->informatika = StudyProgram::create(['faculty_id' => $teknik->id, 'name' => 'Teknik Informatika']);
        $this->sipil = StudyProgram::create(['faculty_id' => $teknik->id, 'name' => 'Teknik Sipil']);

        $this->andi = $this->dosen('Andi Wijaya', $this->informatika);
        $this->budi = $this->dosen('Budi Santoso', $this->informatika, ['title_prefix' => 'Dr.', 'scopus_h_index' => 4, 'nidn' => '0011223344']);
        $this->citra = $this->dosen('Citra Lestari', $this->sipil);

        $this->work('A-1', 'RESEARCH', 'Blockchain Untuk Koperasi', [$this->andi]);
        $this->work('B-1', 'RESEARCH', 'Blockchain Rantai Pasok', [$this->budi]);
        $this->work('B-2', 'RESEARCH', 'Blockchain Kesehatan', [$this->budi]);
        $this->work('C-1', 'PKM', 'Aplikasi Blockchain', [$this->citra]);
        $this->work('C-2', 'RESEARCH', 'Beton Ringan', [$this->citra]);
        $this->work('AB-1', 'PKM', 'Literasi Keuangan Desa', [$this->andi, $this->budi]);
    }

    /** @param  array<string, mixed>  $extra */
    private function dosen(string $name, StudyProgram $program, array $extra = []): Author
    {
        return Fixtures::lecturer($name, str_replace(' ', '-', strtolower($name)), true, null, $extra + ['study_program_id' => $program->id]);
    }

    /** @param  array<int, Author>  $authors */
    private function work(string $key, string $kind, string $title, array $authors): void
    {
        (new WorkRepository)->saveFromSinta(
            null,
            ['external_key' => $key, 'type' => $kind, 'year' => 2025, 'title' => $title],
            array_map(fn (Author $author): int => $author->id, $authors),
        );
    }

    /** @param  array<string, mixed>  $query */
    private function match(array $query = [], string $slug = 'andi-wijaya'): TestResponse
    {
        return $this->getJson(route('maestro.match', ['slug' => $slug] + $query));
    }

    public function test_dosen_dengan_topik_sama_diurutkan_menurut_skor_tanpa_dosen_itu_sendiri(): void
    {
        $response = $this->match(['topics' => ['blockchain']])->assertOk();

        $this->assertSame(['budi-santoso', 'citra-lestari'], array_column($response->json('results'), 'slug'));
        $this->assertSame(100, $response->json('results.0.score'));
        $this->assertSame(50, $response->json('results.1.score'));
        $this->assertSame('Dr. Budi Santoso', $response->json('results.0.name'));
    }

    public function test_kata_kunci_bebas_juga_mencari(): void
    {
        $this->match(['q' => 'beton'])->assertOk()->assertJsonPath('results.0.slug', 'citra-lestari')->assertJsonPath('count', 1);
    }

    public function test_kata_umum_bukan_topik_tetapi_tetap_bisa_dicari(): void
    {
        $this->work('D-1', 'PKM', 'Pendampingan Desa Wisata', [$this->andi]);
        $this->work('D-2', 'PKM', 'Penguatan Desa Mandiri', [$this->budi]);
        $this->work('D-3', 'PKM', 'Pemetaan Desa Pesisir', [$this->citra]);

        $response = $this->match()->assertOk();

        $this->assertContains('blockchain', $response->json('topics'));
        $this->assertNotContains('desa', $response->json('topics'));
        $this->match(['q' => 'desa'])->assertOk()->assertJsonPath('count', 2);
    }

    public function test_tanpa_topik_dan_kata_kunci_tidak_ada_hasil(): void
    {
        $this->match()->assertOk()->assertJsonPath('count', 0)->assertJsonPath('results', []);
    }

    public function test_filter_jenis_dan_prodi_mempersempit_hasil(): void
    {
        $this->assertSame(['citra-lestari'], array_column($this->match(['topics' => ['blockchain'], 'kind' => 'PKM'])->json('results'), 'slug'));
        $this->assertSame(['citra-lestari'], array_column($this->match(['topics' => ['blockchain'], 'prodi' => 'Teknik Sipil'])->json('results'), 'slug'));
    }

    public function test_rekan_yang_pernah_berkolaborasi_ditandai_dan_bisa_disembunyikan(): void
    {
        $this->match(['topics' => ['blockchain']])->assertJsonPath('results.0.collab', true);

        $this->assertSame(['citra-lestari'], array_column($this->match(['topics' => ['blockchain'], 'new_only' => 1])->json('results'), 'slug'));
    }

    public function test_dosen_tidak_publik_tidak_bisa_dibuka_dan_tidak_ikut_hasil(): void
    {
        $this->budi->lecturerProfile->update(['is_public' => false]);

        $this->match([], 'budi-santoso')->assertNotFound();
        $this->match([], 'tidak-ada')->assertNotFound();
        $this->assertSame(['citra-lestari'], array_column($this->match(['topics' => ['blockchain']])->json('results'), 'slug'));
    }

    public function test_jawaban_tidak_memuat_nidn(): void
    {
        $this->assertStringNotContainsString('0011223344', $this->match(['topics' => ['blockchain']])->getContent());
    }

    public function test_input_tidak_valid_ditolak(): void
    {
        $this->match(['kind' => 'JURNAL'])->assertUnprocessable()->assertJsonValidationErrors('kind');
        $this->match(['kind' => 'HKI'])->assertUnprocessable()->assertJsonValidationErrors('kind');
        $this->match(['kind' => 'BUKU'])->assertUnprocessable()->assertJsonValidationErrors('kind');
        $this->match(['topics' => 'bukan-array'])->assertUnprocessable()->assertJsonValidationErrors('topics');
        $this->match(['q' => str_repeat('a', 101)])->assertUnprocessable()->assertJsonValidationErrors('q');
    }

    public function test_permintaan_berlebihan_dibatasi(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->match()->assertOk();
        }

        $this->match()->assertTooManyRequests();
    }

    public function test_impor_menghapus_cache_indeks(): void
    {
        $this->match(['topics' => ['blockchain']])->assertOk();
        $this->assertTrue(Cache::has(ResearchMatchService::CACHE_KEY));

        $file = (string) tempnam(sys_get_temp_dir(), 'karya');
        file_put_contents($file, json_encode([[
            'externalKey' => 'B-3', 'kind' => 'BUKU', 'year' => 2025, 'title' => 'Buku Baru', 'sintaIds' => [],
        ]], JSON_THROW_ON_ERROR));
        $this->artisan('lentera:import-karya', ['file' => $file, '--apply' => true])->assertSuccessful();
        unlink($file);

        $this->assertFalse(Cache::has(ResearchMatchService::CACHE_KEY));
    }

    public function test_profil_tidak_lagi_memuat_kartu_riset_match(): void
    {
        $this->get(route('maestro.show', 'andi-wijaya'))->assertOk()
            ->assertDontSee('id="riset-match"', false)
            ->assertDontSee('js/riset-match.js', false);
    }

    public function test_halaman_riset_match_terbuka_untuk_umum_tanpa_pilihan_dosen(): void
    {
        $this->get(route('riset-match'))->assertOk()
            ->assertSee('Riset Match')
            ->assertSee('id="riset-match"', false)
            ->assertSee(route('riset-match.cari'), false)
            ->assertSee('js/riset-match.js', false)
            ->assertDontSee('rm-lecturer', false)
            ->assertDontSee('Pilih dosen');
    }

    /** @param  array<string, mixed>  $query */
    private function cari(array $query = []): TestResponse
    {
        return $this->getJson(route('riset-match.cari', $query));
    }

    public function test_pencarian_umum_menyertakan_semua_dosen_publik_tanpa_dosen_pemilih(): void
    {
        $response = $this->cari(['topics' => ['blockchain']])->assertOk();

        $slugs = array_column($response->json('results'), 'slug');
        sort($slugs);
        $this->assertSame(['andi-wijaya', 'budi-santoso', 'citra-lestari'], $slugs);
        $this->assertSame('budi-santoso', $response->json('results.0.slug'));
        $this->assertSame(100, $response->json('results.0.score'));
        $this->assertSame([], $response->json('suggested'));
        $this->assertSame([false, false, false], array_column($response->json('results'), 'collab'));
    }

    public function test_pencarian_umum_tanpa_topik_dan_kata_kunci_tidak_ada_hasil(): void
    {
        $this->cari()->assertOk()->assertJsonPath('count', 0)->assertJsonPath('results', []);
        $this->assertContains('blockchain', $this->cari()->json('topics'));
    }

    public function test_pencarian_umum_bisa_memakai_kata_kunci_dan_filter(): void
    {
        $this->cari(['q' => 'beton'])->assertOk()->assertJsonPath('results.0.slug', 'citra-lestari')->assertJsonPath('count', 1);
        $this->assertSame(['citra-lestari'], array_column($this->cari(['topics' => ['blockchain'], 'prodi' => 'Teknik Sipil'])->json('results'), 'slug'));
        $this->assertSame(['citra-lestari'], array_column($this->cari(['topics' => ['blockchain'], 'kind' => 'PKM'])->json('results'), 'slug'));
    }

    public function test_pencarian_umum_tidak_memuat_dosen_tidak_publik_maupun_nidn(): void
    {
        $this->budi->lecturerProfile->update(['is_public' => false]);

        $response = $this->cari(['topics' => ['blockchain']])->assertOk();
        $this->assertNotContains('budi-santoso', array_column($response->json('results'), 'slug'));
        $this->assertStringNotContainsString('0011223344', $response->getContent());
    }

    public function test_pencarian_umum_menolak_input_tidak_valid(): void
    {
        $this->cari(['kind' => 'HKI'])->assertUnprocessable();
        $this->cari(['q' => str_repeat('a', 101)])->assertUnprocessable();
    }

    public function test_hki_dan_buku_tidak_ikut_menentukan_kecocokan(): void
    {
        $this->work('C-3', 'HKI', 'Hak Cipta Kecerdasan Buatan', [$this->citra]);
        $this->work('C-4', 'BUKU', 'Buku Kecerdasan Buatan', [$this->budi]);

        $this->match(['q' => 'kecerdasan'])->assertOk()->assertJsonPath('count', 0);
        $this->assertNotContains('kecerdasan', $this->match()->json('topics'));
    }
}
