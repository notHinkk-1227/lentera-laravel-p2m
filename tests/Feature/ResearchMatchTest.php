<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Author;
use App\Models\Faculty;
use App\Models\StudyProgram;
use App\Models\Work;
use App\Models\WorkKeyword;
use App\Repositories\WorkRepository;
use App\Services\ResearchMatchService;
use App\Services\WorkService;
use Database\Seeders\SdgSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Riset Match: pencarian dosen yang cocok diajak berkolaborasi menurut SDG dan kata kunci. */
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

        $this->seed(SdgSeeder::class);

        $teknik = Faculty::create(['name' => 'Teknik']);
        $this->informatika = StudyProgram::create(['faculty_id' => $teknik->id, 'name' => 'Teknik Informatika']);
        $this->sipil = StudyProgram::create(['faculty_id' => $teknik->id, 'name' => 'Teknik Sipil']);

        $this->andi = $this->dosen('Andi Wijaya', $this->informatika);
        $this->budi = $this->dosen('Budi Santoso', $this->informatika, ['title_prefix' => 'Dr.', 'scopus_h_index' => 4, 'nidn' => '0011223344']);
        $this->citra = $this->dosen('Citra Lestari', $this->sipil);

        // Kamus SDG: "blockchain" dan "aplikasi" = SDG 9, "koperasi" dan "keuangan" = SDG 8, "literasi" = SDG 4.
        $this->work('A-1', 'RESEARCH', 'Blockchain Untuk Koperasi', [$this->andi]);
        $this->work('B-1', 'RESEARCH', 'Blockchain Rantai Pasok', [$this->budi]);
        $this->work('B-2', 'RESEARCH', 'Blockchain Kesehatan', [$this->budi]);
        $this->work('B-3', 'RESEARCH', 'Blockchain Logistik', [$this->budi]);
        $this->work('C-1', 'PKM', 'Aplikasi Blockchain', [$this->citra]);
        $this->work('C-2', 'RESEARCH', 'Beton Ringan', [$this->citra]);
        // HKI dan buku tidak ikut dicocokkan: hanya penelitian dan PkM yang menjadi dasar kecocokan.
        $this->work('C-3', 'HKI', 'Hak Cipta Blockchain Ritel', [$this->andi, $this->budi]);
        $this->work('BK-1', 'BUKU', 'Buku Blockchain Dasar', [$this->citra]);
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

    private function karya(string $key): Work
    {
        return Work::query()->where('external_key', $key)->sole();
    }

    /** @param  array<string, mixed>  $query */
    private function cari(array $query = []): TestResponse
    {
        return $this->getJson(route('riset-match.cari', $query));
    }

    /** @param  array<string, mixed>  $query */
    private function match(array $query = [], string $slug = 'andi-wijaya'): TestResponse
    {
        return $this->getJson(route('maestro.match', ['slug' => $slug] + $query));
    }

    /** @return array<int, string> */
    private function slugs(TestResponse $response): array
    {
        $slugs = array_column($response->json('results'), 'slug');
        sort($slugs);

        return $slugs;
    }

    public function test_skor_sdg_menggabungkan_banyaknya_karya_cocok_dan_porsinya(): void
    {
        $response = $this->match(['sdgs' => [9]])->assertOk();

        // Budi: 3 dari 4 karya cocok -> bukti penuh (75) + fokus 3/4 (18,75) = 94.
        // Citra: 1 dari 2 karya cocok -> bukti 1/3 (25) + fokus 1/2 (12,5) = 38.
        $this->assertSame(['budi-santoso', 'citra-lestari'], array_column($response->json('results'), 'slug'));
        $this->assertSame([94, 38], array_column($response->json('results'), 'score'));
        $this->assertSame(3, $response->json('results.0.matched_works'));
        $this->assertSame(4, $response->json('results.0.work_count'));
        $this->assertSame(['SDG 9: blockchain'], $response->json('results.0.matched'));
        $this->assertSame('Dr. Budi Santoso', $response->json('results.0.name'));
    }

    public function test_dua_karya_cocok_tidak_otomatis_bernilai_penuh(): void
    {
        $this->work('C-4', 'RESEARCH', 'Blockchain Konstruksi', [$this->citra]);

        // Citra: 2 dari 3 karya cocok -> bukti 2/3 (50) + fokus 2/3 (16,67) = 67, bukan 100 seperti rumus lama.
        $response = $this->cari(['sdgs' => [9], 'prodi' => 'Teknik Sipil'])->assertOk();

        $this->assertSame(67, $response->json('results.0.score'));
    }

    public function test_karya_bertanda_sdg_dari_admin_ikut_cocok_walau_judulnya_tidak_memuat_kata_kamus(): void
    {
        $this->assertSame(0, collect($this->cari()->json('topics'))->firstWhere('number', 14)['lecturers']);

        $this->karya('C-2')->sdgs()->attach(14);
        Cache::forget(ResearchMatchService::CACHE_KEY);

        $response = $this->cari(['sdgs' => [14]])->assertOk();
        $this->assertSame(['citra-lestari'], array_column($response->json('results'), 'slug'));
        $this->assertSame(['SDG 14'], $response->json('results.0.matched'));
        $this->assertSame(1, collect($response->json('topics'))->firstWhere('number', 14)['lecturers']);
    }

    public function test_pilihan_berisi_17_sdg_dengan_jumlah_dosen_yang_punya_karya_cocok(): void
    {
        $topics = collect($this->cari()->assertOk()->json('topics'));

        $this->assertSame(range(1, 17), $topics->pluck('number')->all());
        $this->assertSame(3, $topics->firstWhere('number', 9)['lecturers']);
        $this->assertSame(0, $topics->firstWhere('number', 15)['lecturers']);
        $this->assertSame('Pendidikan', $topics->firstWhere('number', 4)['short_name']);
        $this->assertSame('Pendidikan Berkualitas', $topics->firstWhere('number', 4)['name']);
    }

    public function test_nama_sdg_ikut_bahasa_pengunjung(): void
    {
        $topics = collect($this->withSession(['locale' => 'en'])->getJson(route('riset-match.cari'))->assertOk()->json('topics'));

        $this->assertSame('Quality Education', $topics->firstWhere('number', 4)['name']);
    }

    public function test_kata_kunci_dicocokkan_dari_awal_kata_bukan_potongan_kata(): void
    {
        $this->work('A-2', 'PKM', 'Pemberdayaan Masyarakat', [$this->andi]);

        $this->cari(['q' => 'daya'])->assertOk()->assertJsonPath('count', 0);
        $this->cari(['q' => 'beton'])->assertOk()->assertJsonPath('count', 1)->assertJsonPath('results.0.slug', 'citra-lestari');
    }

    public function test_kata_kunci_karya_ikut_dicari(): void
    {
        WorkKeyword::create(['work_id' => $this->karya('C-2')->id, 'keyword' => 'Mortar']);

        $this->cari(['q' => 'mortar'])->assertOk()->assertJsonPath('count', 1)->assertJsonPath('results.0.slug', 'citra-lestari');
    }

    public function test_kata_kunci_dipisah_koma_dan_frasa_harus_memuat_semua_katanya(): void
    {
        // "blockchain kesehatan" satu kata kunci: hanya karya yang memuat kedua kata (B-2, milik Budi).
        $phrase = $this->cari(['q' => 'blockchain kesehatan'])->assertOk();
        $this->assertSame(['budi-santoso'], $this->slugs($phrase));
        $this->assertSame(['blockchain kesehatan'], $phrase->json('results.0.matched'));

        // Dipisah koma menjadi dua kata kunci yang dinilai sendiri-sendiri.
        $separate = $this->cari(['q' => 'blockchain, kesehatan'])->assertOk();
        $this->assertSame(['andi-wijaya', 'budi-santoso', 'citra-lestari'], $this->slugs($separate));
        $this->assertSame(['blockchain', 'kesehatan'], $separate->json('results.0.matched'));
    }

    public function test_saran_kata_kunci_diambil_dari_keywords_artikel_sesuai_sdg_terpilih(): void
    {
        $keywords = [
            'B-1' => ['Rantai Pasok', 'Telemedis'], 'B-2' => ['rantai pasok', 'Telemedis', 'Pelatihan'],
            'B-3' => ['Rantai Pasok'], 'C-1' => ['Pelatihan'], 'C-2' => ['Mortar'], 'A-1' => ['Mortar'],
            'AB-1' => ['Telemedis', 'Langka'], 'C-3' => ['Paten'], 'BK-1' => ['Paten'],
        ];
        foreach ($keywords as $key => $words) {
            foreach ($words as $word) {
                WorkKeyword::create(['work_id' => $this->karya($key)->id, 'keyword' => $word]);
            }
        }
        Cache::forget(ResearchMatchService::CACHE_KEY);

        // Tanpa pilihan: keywords yang dipakai minimal 2 penelitian/PkM, terbanyak dulu. Kata umum
        // ("pelatihan"), keywords 1 karya ("langka"), serta HKI dan buku ("paten") tidak ikut.
        $this->assertSame(['rantai pasok', 'telemedis', 'mortar'], $this->cari()->json('keyword_suggestions'));
        // SDG 9: hanya dari karya SDG 9 (tanpa AB-1), dan yang sudah diketik tidak disarankan lagi.
        $this->assertSame(['telemedis'], $this->cari(['sdgs' => [9], 'q' => 'rantai pasok'])->json('keyword_suggestions'));
    }

    public function test_sdg_dan_kata_kunci_bisa_dipilih_bersama(): void
    {
        $response = $this->cari(['sdgs' => [9], 'q' => 'kesehatan'])->assertOk();

        // Budi: SDG 9 penuh, "kesehatan" 1 karya -> bukti 0,7*1 + 0,3*1/3 = 0,8 -> 60 + fokus 3/4 (18,75) = 79.
        $this->assertSame('budi-santoso', $response->json('results.0.slug'));
        $this->assertSame(79, $response->json('results.0.score'));
        $this->assertSame(['SDG 9: blockchain', 'kesehatan'], $response->json('results.0.matched'));
    }

    public function test_dosen_yang_dibuka_mendapat_saran_sdg_dari_karyanya(): void
    {
        $this->assertSame(9, $this->match([], 'budi-santoso')->assertOk()->json('suggested.0'));
    }

    public function test_jenis_hki_dan_buku_ditolak_sebagai_filter(): void
    {
        $this->match(['sdgs' => [9], 'kind' => 'HKI'])->assertUnprocessable();
        $this->match(['sdgs' => [9], 'kind' => 'BUKU'])->assertUnprocessable();
    }

    public function test_tanpa_sdg_dan_kata_kunci_tidak_ada_hasil(): void
    {
        $this->match()->assertOk()->assertJsonPath('count', 0)->assertJsonPath('results', []);
    }

    public function test_filter_jenis_dan_prodi_mempersempit_hasil(): void
    {
        $this->assertSame(['citra-lestari'], array_column($this->match(['sdgs' => [9], 'kind' => 'PKM'])->json('results'), 'slug'));
        $this->assertSame(['citra-lestari'], array_column($this->match(['sdgs' => [9], 'prodi' => 'Teknik Sipil'])->json('results'), 'slug'));
    }

    public function test_rekan_yang_pernah_berkolaborasi_ditandai_dan_bisa_disembunyikan(): void
    {
        $this->match(['sdgs' => [9]])->assertJsonPath('results.0.collab', true);

        $this->assertSame(['citra-lestari'], array_column($this->match(['sdgs' => [9], 'new_only' => 1])->json('results'), 'slug'));
    }

    public function test_dosen_tidak_publik_tidak_bisa_dibuka_dan_tidak_ikut_hasil(): void
    {
        $this->budi->lecturerProfile->update(['is_public' => false]);

        $this->match([], 'budi-santoso')->assertNotFound();
        $this->match([], 'tidak-ada')->assertNotFound();
        $this->assertSame(['citra-lestari'], array_column($this->match(['sdgs' => [9]])->json('results'), 'slug'));
    }

    public function test_jawaban_tidak_memuat_nidn(): void
    {
        $this->assertStringNotContainsString('0011223344', $this->match(['sdgs' => [9]])->getContent());
    }

    public function test_input_tidak_valid_ditolak(): void
    {
        $this->match(['kind' => 'JURNAL'])->assertUnprocessable()->assertJsonValidationErrors('kind');
        $this->match(['sdgs' => 'bukan-array'])->assertUnprocessable()->assertJsonValidationErrors('sdgs');
        $this->match(['sdgs' => [18]])->assertUnprocessable()->assertJsonValidationErrors('sdgs.0');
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
        $this->match(['sdgs' => [9]])->assertOk();
        $this->assertTrue(Cache::has(ResearchMatchService::CACHE_KEY));

        $file = (string) tempnam(sys_get_temp_dir(), 'karya');
        file_put_contents($file, json_encode([[
            'externalKey' => 'B-9', 'kind' => 'BUKU', 'year' => 2025, 'title' => 'Buku Baru', 'sintaIds' => [],
        ]], JSON_THROW_ON_ERROR));
        $this->artisan('lentera:import-karya', ['file' => $file, '--apply' => true])->assertSuccessful();
        unlink($file);

        $this->assertFalse(Cache::has(ResearchMatchService::CACHE_KEY));
    }

    public function test_karya_yang_dihapus_admin_langsung_hilang_dari_hasil(): void
    {
        $this->assertSame(['budi-santoso', 'citra-lestari'], $this->slugs($this->match(['sdgs' => [9]])));

        $this->assertTrue(app(WorkService::class)->delete($this->karya('C-1')));

        $this->assertSame(['budi-santoso'], $this->slugs($this->match(['sdgs' => [9]])));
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
            ->assertSee('Topik SDG')
            ->assertSee('id="riset-match"', false)
            ->assertSee('data-endpoint="'.route('riset-match.cari', [], false).'"', false)
            ->assertSee('js/riset-match.js?v=', false)
            ->assertDontSee('rm-lecturer', false)
            ->assertDontSee('Pilih dosen');
    }

    public function test_pencarian_umum_menyertakan_semua_dosen_publik_tanpa_dosen_pemilih(): void
    {
        $response = $this->cari(['sdgs' => [9]])->assertOk();

        $this->assertSame(['andi-wijaya', 'budi-santoso', 'citra-lestari'], $this->slugs($response));
        $this->assertSame('budi-santoso', $response->json('results.0.slug'));
        $this->assertSame(94, $response->json('results.0.score'));
        $this->assertSame([], $response->json('suggested'));
        $this->assertSame([false, false, false], array_column($response->json('results'), 'collab'));
    }

    public function test_pencarian_umum_tanpa_sdg_dan_kata_kunci_tidak_ada_hasil(): void
    {
        $this->cari()->assertOk()->assertJsonPath('count', 0)->assertJsonPath('results', []);
    }

    public function test_pencarian_umum_bisa_memakai_kata_kunci_dan_filter(): void
    {
        $this->cari(['q' => 'beton'])->assertOk()->assertJsonPath('results.0.slug', 'citra-lestari')->assertJsonPath('count', 1);
        $this->assertSame(['citra-lestari'], array_column($this->cari(['sdgs' => [9], 'prodi' => 'Teknik Sipil'])->json('results'), 'slug'));
        $this->assertSame(['citra-lestari'], array_column($this->cari(['sdgs' => [9], 'kind' => 'PKM'])->json('results'), 'slug'));
    }

    public function test_pencarian_umum_tidak_memuat_dosen_tidak_publik_maupun_nidn(): void
    {
        $this->budi->lecturerProfile->update(['is_public' => false]);

        $response = $this->cari(['sdgs' => [9]])->assertOk();
        $this->assertNotContains('budi-santoso', array_column($response->json('results'), 'slug'));
        $this->assertStringNotContainsString('0011223344', $response->getContent());
    }

    public function test_pencarian_umum_menolak_input_tidak_valid(): void
    {
        $this->cari(['kind' => 'HKI'])->assertUnprocessable();
        $this->cari(['q' => str_repeat('a', 101)])->assertUnprocessable();
    }
}
