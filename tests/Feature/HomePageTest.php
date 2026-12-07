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
use Database\Seeders\SdgSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Beranda, menu LENTERA dan MAESTRO, navigasi, serta pencarian yang ada di dalam bagiannya masing-masing. */
class HomePageTest extends TestCase
{
    use RefreshDatabase;

    private Author $dosen;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SdgSeeder::class);
        $faculty = Faculty::create(['name' => 'Teknik']);
        $program = StudyProgram::create(['faculty_id' => $faculty->id, 'name' => 'Teknik Informatika']);
        $admin = User::create(['name' => 'Admin Uji', 'email' => 'admin@kampus.ac.id', 'password' => 'rahasia123', 'role' => Role::Admin]);
        $this->dosen = Fixtures::lecturer('Andi Wijaya', 'andi-wijaya', true, null, ['study_program_id' => $program->id]);
        Fixtures::lecturer('Andi Privat', 'andi-privat', false);

        (new WorkRepository)->create([
            'title' => 'Karya Katalog Uji', 'year' => 2025, 'type' => 'PKM', 'created_by' => $admin->id,
            'study_program_id' => $program->id,
            'sdg_numbers' => [4],
            'authors' => [['author_id' => $this->dosen->id, 'corresponding' => true]],
        ]);
        (new WorkRepository)->saveFromSinta(null, ['external_key' => 'HKI-1', 'type' => 'HKI', 'year' => 2025, 'title' => 'Hak Cipta Uji'], [$this->dosen->id]);
    }

    public function test_beranda_menampilkan_jumlah_data_dan_tautan_jelajah(): void
    {
        $response = $this->get(route('home'))->assertOk();

        $response->assertViewHas('stats', // Katalog hanya menghitung penelitian dan PkM; HKI dan buku hanya muncul di keterangan "dari SINTA".
            fn (array $stats): bool => $stats['articles'] === 1 && $stats['pkm'] === 1 && $stats['research'] === 0
            && $stats['lecturers'] === 1 && $stats['works'] === 2 && $stats['hki'] === 1);
        $response->assertSee(route('lentera.index'), false)
            ->assertSee(route('maestro.index'), false)
            ->assertSee(route('lentera.index', ['type' => 'PKM']), false);
    }

    public function test_sdg_di_beranda_hanya_menaut_bila_ada_karyanya(): void
    {
        $this->get(route('home'))->assertOk()
            ->assertSee(route('lentera.index', ['sdg' => 4]), false)
            ->assertDontSee(route('lentera.index', ['sdg' => 5]), false);
    }

    public function test_menu_lentera_berisi_katalog_dan_menu_bersebelahan_dengan_maestro(): void
    {
        $response = $this->get(route('lentera.index'))->assertOk()->assertSee('Karya Katalog Uji');

        $response->assertSeeInOrder(['>Beranda<', '>LENTERA<', '>MAESTRO<', '>Riset Match<'], false)
            ->assertDontSee('>Pencarian<', false);
    }

    public function test_penjelasan_lentera_dan_maestro_memuat_kepanjangannya(): void
    {
        $this->get(route('lentera.index'))->assertOk()
            ->assertSee('<b>LENTERA</b> (Layanan Eksplorasi Penelitian, Teknologi &amp; Pengabdian)', false);
        $this->get(route('maestro.index'))->assertOk()
            ->assertSee('<b>MAESTRO</b> (Mapping Academic Expertise, Scholar Track-record &amp; Research Output)', false);
        $this->get(route('home'))->assertOk()
            ->assertSee('Layanan Eksplorasi Penelitian, Teknologi &amp; Pengabdian: cari karya', false)
            ->assertSee('Mapping Academic Expertise, Scholar Track-record &amp; Research Output: cari dosen', false);
    }

    public function test_pencarian_beranda_punya_tombol_untuk_karya_dan_untuk_dosen(): void
    {
        $this->get(route('home'))->assertOk()
            ->assertSee('formaction="'.route('lentera.index').'"', false)
            ->assertSee('formaction="'.route('maestro.index').'"', false);
    }

    public function test_logo_dan_nama_baru_tampil_di_navbar_publik_admin_dan_login(): void
    {
        $admin = User::query()->firstOrFail();
        $logo = 'images/brand/lentera-maestro-logo.png';

        $this->get(route('home'))->assertSee($logo, false)->assertSee('LENTERA &amp; MAESTRO', false);
        $this->get(route('login'))->assertSee($logo, false)->assertSee('LENTERA &amp; MAESTRO', false);
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertSee($logo, false)->assertSee('LENTERA &amp; MAESTRO', false);
        $this->assertFileExists(public_path($logo));
    }

    public function test_semua_halaman_memuat_palet_warna_dan_pemilihnya_tersedia(): void
    {
        $admin = User::query()->firstOrFail();

        $this->get(route('home'))->assertSee('data-palette="duo"', false)->assertSee('css/palettes.css', false)
            ->assertSeeInOrder(['data-palette-option="biru"', 'data-palette-option="oranye"', 'data-palette-option="duo"', 'data-palette-option="lembut"'], false);
        $this->get(route('login'))->assertSee('data-palette="duo"', false)->assertSee('css/palettes.css', false);
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertSee('data-palette="duo"', false)->assertSee('data-palette-option="duo"', false);
    }

    public function test_search_bar_navbar_hanya_di_halaman_yang_tidak_punya_pencarian_sendiri(): void
    {
        $karya = Work::query()->where('type', 'PKM')->firstOrFail();

        // Halaman yang sudah punya kotak cari sendiri (beranda, LENTERA, MAESTRO) dan Riset Match tidak memakai kotak cari navbar.
        foreach ([route('home'), route('lentera.index'), route('maestro.index'), route('riset-match')] as $url) {
            $this->get($url)->assertDontSee('id="cari-navbar"', false);
        }

        // Halaman karya mencari di LENTERA, halaman dosen mencari di MAESTRO.
        $this->get(route('articles.show', $karya))->assertSee('id="cari-navbar"', false)
            ->assertSee('action="'.route('lentera.index').'"', false);
        $this->get(route('maestro.show', 'andi-wijaya'))->assertSee('id="cari-navbar"', false)
            ->assertSee('action="'.route('maestro.index').'"', false);
    }

    public function test_pencarian_dosen_ada_di_maestro_dan_hanya_menampilkan_dosen_publik(): void
    {
        $this->get(route('maestro.index', ['q' => 'andi']))->assertOk()
            ->assertSee('Andi Wijaya')
            ->assertSee(route('maestro.show', 'andi-wijaya'), false)
            ->assertDontSee('Andi Privat');
    }

    public function test_tidak_ada_lagi_halaman_pencarian_terpisah(): void
    {
        $this->assertFalse(Route::has('search'));
        $this->get(route('home'))->assertDontSee('>Pencarian<', false);
    }
}
