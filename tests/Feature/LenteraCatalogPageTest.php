<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Faculty;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\Work;
use App\Repositories\WorkRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Halaman /lentera: daftar lengkap karya dengan ringkasan, filter, urutan, dan paginasi. */
class LenteraCatalogPageTest extends TestCase
{
    use RefreshDatabase;

    private WorkRepository $repo;

    private User $admin;

    private Faculty $teknik;

    private StudyProgram $informatika;

    private StudyProgram $manajemen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repo = new WorkRepository;
        $this->admin = User::create(['name' => 'Admin Uji', 'email' => 'uji@kampus.ac.id', 'password' => 'rahasia123', 'role' => Role::Admin]);
        $this->teknik = Faculty::create(['name' => 'Teknik']);
        $ekonomi = Faculty::create(['name' => 'Ekonomi']);
        $this->informatika = StudyProgram::create(['faculty_id' => $this->teknik->id, 'name' => 'Teknik Informatika']);
        $this->manajemen = StudyProgram::create(['faculty_id' => $ekonomi->id, 'name' => 'Manajemen']);
    }

    /** @param  array<string, mixed>  $extra */
    private function makeWork(string $title, array $extra = []): Work
    {
        return $this->repo->create(array_merge([
            'type' => 'RESEARCH', 'title' => $title, 'year' => 2025,
            'study_program_id' => $this->informatika->id, 'created_by' => $this->admin->id,
        ], $extra));
    }

    public function test_semua_karya_bisa_dibuka_tidak_dibatasi_sepuluh_teratas(): void
    {
        foreach (range(1, 14) as $number) {
            $this->makeWork(sprintf('Karya Daftar %02d', $number));
        }

        $response = $this->get(route('lentera.index', ['per_page' => 24]))->assertOk();
        foreach (range(1, 14) as $number) {
            $response->assertSee(sprintf('Karya Daftar %02d', $number));
        }
        $response->assertSee('dari 14 karya');
    }

    public function test_ringkasan_menampilkan_total_jumlah_per_jenis_dan_per_fakultas(): void
    {
        $this->makeWork('Penelitian A');
        $this->makeWork('Penelitian B');
        $this->makeWork('Pengabdian C', ['type' => 'PKM', 'study_program_id' => $this->manajemen->id, 'year' => 2023]);

        $overview = $this->repo->catalogOverview();

        $this->assertSame(3, $overview['total']);
        $this->assertSame(['PKM' => 1, 'RESEARCH' => 2], collect($overview['by_type'])->sortKeys()->all());
        $this->assertSame(2023, $overview['first_year']);
        $this->assertSame(2025, $overview['last_year']);
        $this->assertSame(0, $overview['without_program']);
        $this->assertSame(['Ekonomi' => 1, 'Teknik' => 2], $overview['faculties']->pluck('works', 'name')->sortKeys()->all());
        $this->get(route('lentera.index'))->assertOk()->assertSee('Total karya')->assertSee('2023', false);
    }

    public function test_karya_tanpa_prodi_dihitung_dan_diberi_catatan(): void
    {
        $this->makeWork('Karya Tanpa Prodi Uji', ['study_program_id' => null]);

        $this->assertSame(1, $this->repo->catalogOverview()['without_program']);
        $this->get(route('lentera.index'))->assertOk()
            ->assertSee('Karya Tanpa Prodi Uji')
            ->assertSee('1 karya belum terhubung ke program studi');
    }

    public function test_filter_jenis_fakultas_tahun_dan_kata_kunci(): void
    {
        $this->makeWork('Riset Jaringan Saraf', ['year' => 2024]);
        $this->makeWork('Pengabdian Literasi Digital', ['type' => 'PKM', 'study_program_id' => $this->manajemen->id, 'year' => 2023]);

        $this->get(route('lentera.index', ['type' => 'PKM']))->assertOk()
            ->assertSee('Pengabdian Literasi Digital')->assertDontSee('Riset Jaringan Saraf');
        $this->get(route('lentera.index', ['faculty_id' => $this->teknik->id]))->assertOk()
            ->assertSee('Riset Jaringan Saraf')->assertDontSee('Pengabdian Literasi Digital');
        $this->get(route('lentera.index', ['year' => 2023]))->assertOk()
            ->assertSee('Pengabdian Literasi Digital')->assertDontSee('Riset Jaringan Saraf');
        $this->get(route('lentera.index', ['q' => 'Saraf']))->assertOk()
            ->assertSee('Riset Jaringan Saraf')->assertDontSee('Pengabdian Literasi Digital');
    }

    public function test_hasil_filter_kosong_berbeda_dari_katalog_kosong(): void
    {
        $this->makeWork('Satu-satunya Karya');

        $this->get(route('lentera.index', ['q' => 'tidak-ada-judul-ini']))->assertOk()
            ->assertSee('Tidak ada karya yang cocok')
            ->assertDontSee('Belum ada karya terbit');
    }

    public function test_urutan_judul_dan_tahun(): void
    {
        $this->makeWork('Bravo Karya', ['year' => 2020]);
        $this->makeWork('Alpha Karya', ['year' => 2026]);
        $this->makeWork('Charlie Karya', ['year' => 2022]);

        $this->get(route('lentera.index', ['sort' => 'title_asc']))
            ->assertSeeInOrder(['Alpha Karya', 'Bravo Karya', 'Charlie Karya']);
        $this->get(route('lentera.index', ['sort' => 'title_desc']))
            ->assertSeeInOrder(['Charlie Karya', 'Bravo Karya', 'Alpha Karya']);
        $this->get(route('lentera.index', ['sort' => 'year_asc']))
            ->assertSeeInOrder(['Bravo Karya', 'Charlie Karya', 'Alpha Karya']);
        $this->get(route('lentera.index', ['sort' => 'year_desc']))
            ->assertSeeInOrder(['Alpha Karya', 'Charlie Karya', 'Bravo Karya']);
    }

    public function test_paginasi_mengikuti_jumlah_per_halaman(): void
    {
        foreach (range(1, 30) as $number) {
            $this->makeWork(sprintf('Karya Halaman %02d', $number));
        }

        $this->get(route('lentera.index', ['sort' => 'title_asc']))->assertOk()
            ->assertSee('dari 30 karya')
            ->assertSee('Menampilkan 1')
            ->assertSee('Karya Halaman 12')
            ->assertDontSee('Karya Halaman 13');
        $this->get(route('lentera.index', ['sort' => 'title_asc', 'page' => 2]))->assertOk()
            ->assertSee('Karya Halaman 13')
            ->assertSee('Karya Halaman 24')
            ->assertDontSee('Karya Halaman 12')
            ->assertDontSee('Karya Halaman 25');
        $this->get(route('lentera.index', ['per_page' => 48]))->assertOk()
            ->assertSee('Karya Halaman 30');
    }

    public function test_filter_tidak_valid_diabaikan_tanpa_error(): void
    {
        $this->makeWork('Karya Tetap Tampil');

        $this->get(route('lentera.index', ['type' => 'BUKU', 'per_page' => 9999, 'sort' => 'ngawur', 'year' => 'abc']))
            ->assertOk()
            ->assertSee('Karya Tetap Tampil')
            ->assertSee('tidak valid dan diabaikan');
    }

    public function test_daftar_karya_berupa_kartu_bukan_tabel(): void
    {
        $this->makeWork('Karya Berbentuk Kartu');

        $this->get(route('lentera.index'))->assertOk()
            ->assertSee('Karya Berbentuk Kartu')
            ->assertSee('article-card', false)
            ->assertDontSee('<table', false);
    }

    public function test_hki_dan_buku_tidak_masuk_daftar_katalog(): void
    {
        $this->makeWork('Penelitian Terlihat');
        $this->repo->create(['type' => 'BUKU', 'title' => 'Buku Tersembunyi', 'year' => 2025, 'external_key' => 'BUKU:9', 'detail' => 'Penerbit', 'created_by' => $this->admin->id]);

        $this->get(route('lentera.index'))->assertOk()
            ->assertSee('Penelitian Terlihat')
            ->assertDontSee('Buku Tersembunyi')
            ->assertSee('dari 1 karya');
    }
}
