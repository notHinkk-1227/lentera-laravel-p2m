<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Author;
use App\Models\Faculty;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\Work;
use App\Repositories\WorkRepository;
use App\Services\SimilarWorkService;
use Database\Seeders\SdgSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicCatalogTest extends TestCase
{
    use RefreshDatabase;

    private WorkRepository $repo;

    private User $uploader;

    private Faculty $faculty;

    private StudyProgram $program;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SdgSeeder::class);
        $this->repo = new WorkRepository;
        $this->faculty = Faculty::create(['name' => 'Teknik']);
        $this->program = StudyProgram::create(['faculty_id' => $this->faculty->id, 'name' => 'Teknik Informatika']);
        $this->uploader = User::create([
            'name' => 'Admin Uji', 'email' => 'uji@kampus.ac.id', 'password' => 'rahasia123',
            'role' => Role::Admin,
        ]);
    }

    private function makeArticle(string $title, array $extra = []): Work
    {
        $article = $this->repo->create(array_merge([
            'title' => $title, 'abstract' => 'Abstrak untuk '.$title, 'year' => 2026,
            'created_by' => $this->uploader->id, 'faculty_id' => $this->faculty->id,
            'study_program_id' => $this->program->id,
            'download_url' => 'https://contoh.ac.id/karya.pdf',
        ], $extra));

        return $article->refresh();
    }

    // ---- Katalog LENTERA ---------------------------------------------------------

    public function test_katalog_kosong_menampilkan_keadaan_kosong(): void
    {
        $this->get('/lentera')->assertOk()->assertSee('Belum ada karya terbit');
    }

    public function test_katalog_menampilkan_karya_yang_sudah_disimpan_admin(): void
    {
        $this->makeArticle('Karya Terbit Satu');

        $this->get('/lentera')->assertOk()->assertSee('Karya Terbit Satu');
    }

    public function test_tombol_masuk_untuk_tamu_dan_keluar_untuk_pengguna(): void
    {
        $this->get('/')->assertSee('Masuk')->assertDontSee('Keluar');
        $this->actingAs($this->uploader)->get('/')->assertSee('Keluar')->assertSee('Admin Uji');
    }

    // ---- Pencarian ---------------------------------------------------------------

    public function test_pencarian_menemukan_karya_menurut_judul(): void
    {
        $this->makeArticle('Panel Surya Hemat Energi');
        $this->makeArticle('Karya Tidak Terkait');

        $this->get('/search?q=surya')->assertOk()
            ->assertSee('Panel Surya Hemat Energi')
            ->assertDontSee('Karya Tidak Terkait')
            ->assertSee('1 karya ditemukan');
    }

    public function test_pencarian_menurut_nama_penulis(): void
    {
        $author = Author::create(['name' => 'Budi Santoso', 'type' => 'EKSTERNAL']);
        $this->makeArticle('Karya Budi', ['authors' => [['author_id' => $author->id]]]);
        $this->makeArticle('Karya Lain');

        $this->get('/search?q=santoso')->assertSee('Karya Budi')->assertDontSee('Karya Lain');
    }

    public function test_filter_sdg_dan_tipe_dapat_digabung(): void
    {
        $this->makeArticle('Karya Energi', ['sdg_numbers' => [7], 'type' => 'RESEARCH']);
        $this->makeArticle('Karya Pendidikan', ['sdg_numbers' => [4], 'type' => 'PKM']);

        $this->get('/search?sdg=7')->assertSee('Karya Energi')->assertDontSee('Karya Pendidikan');
        $this->get('/search?sdg=7&type=PKM')->assertDontSee('Karya Energi')->assertSee('0 karya ditemukan');
    }

    public function test_filter_tidak_valid_ditolak_dengan_pesan(): void
    {
        $this->get('/search?year=abc')->assertSessionHasErrors('year');
        $this->get('/search?sdg=99')->assertSessionHasErrors('sdg');
    }

    public function test_dropdown_tahun_hanya_berisi_tahun_yang_ada_karyanya(): void
    {
        $this->makeArticle('Karya 2026');
        $this->makeArticle('Karya 2019', ['year' => 2019]);

        $this->get('/search')->assertSee('<option value="2026"', false)->assertSee('<option value="2019"', false)
            ->assertDontSee('<option value="2000"', false);
    }

    // ---- Detail ------------------------------------------------------------------

    public function test_detail_karya_terbit_tampil_lengkap_dengan_meta_sitasi(): void
    {
        $article = $this->makeArticle('Judul Detail Uji', [
            'doi' => '10.1234/uji', 'keywords' => ['energi'], 'sdg_numbers' => [7],
        ]);

        $this->get("/articles/{$article->id}")->assertOk()
            ->assertSee('Judul Detail Uji')
            ->assertSee('Abstrak untuk Judul Detail Uji')
            ->assertSee('<meta name="citation_title" content="Judul Detail Uji">', false)
            ->assertSee('<meta name="citation_doi" content="10.1234/uji">', false)
            ->assertSee('https://doi.org/10.1234/uji', false)
            ->assertSee('Cari di Google Scholar');
    }

    public function test_detail_karya_yang_tidak_ada_mengembalikan_404(): void
    {
        $this->get('/articles/99999')->assertNotFound();
    }

    // ---- Unduhan -----------------------------------------------------------------

    public function test_unduhan_karya_terbit_dihitung_lalu_diarahkan(): void
    {
        $article = $this->makeArticle('Karya Unduh');

        $this->get("/articles/{$article->id}/download")->assertRedirect('https://contoh.ac.id/karya.pdf');

        $this->assertSame(1, $article->refresh()->download_count);
    }

    public function test_tautan_dengan_skema_berbahaya_atau_kosong_ditolak(): void
    {
        $js = $this->makeArticle('Tautan JS', ['download_url' => 'javascript:alert(1)']);
        $none = $this->makeArticle('Tanpa Tautan', ['download_url' => null]);

        $this->get("/articles/{$js->id}/download")->assertNotFound();
        $this->get("/articles/{$none->id}/download")->assertNotFound();
    }

    // ---- Karya serupa ------------------------------------------------------------

    public function test_karya_serupa_diurutkan_menurut_skor_dan_nol_dibuang(): void
    {
        $lain = StudyProgram::create(['faculty_id' => $this->faculty->id, 'name' => 'Teknik Sipil']);
        $base = $this->makeArticle('Dasar', ['sdg_numbers' => [7, 13], 'keywords' => ['Energi', 'surya']]);
        $this->makeArticle('Serupa Kuat', ['sdg_numbers' => [7], 'keywords' => ['energi']]);          // SDG 2 + kata kunci 1 + prodi 1 = 4
        $this->makeArticle('Serupa Lemah');                                                          // hanya prodi sama = 1
        $this->makeArticle('Tidak Terkait', ['sdg_numbers' => [4], 'study_program_id' => $lain->id]); // 0

        $current = $this->repo->findPublishedById($base->id);
        $ranked = (new SimilarWorkService)->rank($current, $this->repo->findSimilarCandidates($current));

        $this->assertSame(['Serupa Kuat', 'Serupa Lemah'], $ranked->pluck('work.title')->all());
        $this->assertSame(4, $ranked[0]['score']);
        $this->assertSame(['Kata kunci: energi', 'SDG 7', 'Prodi sama'], $ranked[0]['reasons']);
        $this->assertSame(['Prodi sama'], $ranked[1]['reasons']);
    }

    // ---- Prodi dan abstrak opsional -----------------------------------------------

    public function test_filter_prodi_di_pencarian(): void
    {
        $lain = StudyProgram::create(['faculty_id' => $this->faculty->id, 'name' => 'Teknik Sipil']);
        $this->makeArticle('Karya Informatika');
        $this->makeArticle('Karya Sipil', ['study_program_id' => $lain->id]);

        $this->get('/search?study_program_id='.$lain->id)->assertOk()
            ->assertSee('Karya Sipil')->assertDontSee('Karya Informatika')
            ->assertSee('1 karya ditemukan');
    }

    public function test_dropdown_prodi_dikelompokkan_per_fakultas(): void
    {
        $this->get('/search')->assertOk()
            ->assertSee('<optgroup label="Teknik">', false)
            ->assertSee('Teknik Informatika');
    }

    public function test_karya_tanpa_abstrak_tetap_tampil(): void
    {
        $article = $this->makeArticle('Karya Tanpa Ringkasan', ['abstract' => null, 'venue' => 'Jurnal Contoh', 'venue_classification' => 'Jurnal Nasional Terakreditasi SINTA 2']);

        $this->get("/articles/{$article->id}")->assertOk()
            ->assertSee('Karya Tanpa Ringkasan')
            ->assertSee('Teknik Informatika')
            ->assertSee('Jurnal Contoh')
            ->assertSee('SINTA 2')
            ->assertDontSee('Abstrak');
        $this->get('/lentera')->assertOk()->assertSee('Karya Tanpa Ringkasan');
    }

    public function test_hki_dan_buku_tidak_tampil_di_katalog_pencarian_maupun_detail(): void
    {
        $this->makeArticle('Penelitian Terbit Uji');
        $hki = Work::create(['type' => 'HKI', 'year' => 2026, 'title' => 'Hak Cipta Aplikasi Uji', 'external_key' => 'HKI:UJI-1']);
        $buku = Work::create(['type' => 'BUKU', 'year' => 2026, 'title' => 'Buku Ajar Uji', 'external_key' => 'BUKU:UJI-1']);

        $this->get('/lentera')->assertOk()->assertSee('Penelitian Terbit Uji')
            ->assertDontSee('Hak Cipta Aplikasi Uji')->assertDontSee('Buku Ajar Uji');
        $this->get(route('search'))->assertOk()->assertSee('Penelitian Terbit Uji')
            ->assertDontSee('Hak Cipta Aplikasi Uji')->assertDontSee('Buku Ajar Uji');
        $this->get(route('search', ['q' => 'Hak Cipta']))->assertOk()->assertDontSee('Hak Cipta Aplikasi Uji');
        $this->get(route('articles.show', $hki->id))->assertNotFound();
        $this->get(route('articles.show', $buku->id))->assertNotFound();
        $this->get(route('articles.download', $hki->id))->assertNotFound();
    }

    public function test_detail_karya_tanpa_abstrak_tetap_tampil(): void
    {
        $article = $this->makeArticle('Karya Tanpa Abstrak', ['abstract' => null]);

        $this->get(route('articles.show', $article->id))->assertOk()->assertSee('Karya Tanpa Abstrak');
    }
}
