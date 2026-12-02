<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Author;
use App\Models\Faculty;
use App\Models\StudyProgram;
use App\Models\User;
use App\Repositories\WorkRepository;
use Database\Seeders\SdgSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Beranda baru, menu LENTERA, navigasi, dan pencarian yang juga menemukan dosen. */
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

<<<<<<< HEAD
        $response->assertViewHas('stats', // Katalog hanya menghitung penelitian dan PkM; HKI dan buku hanya muncul di keterangan "dari SINTA".
            fn (array $stats): bool => $stats['articles'] === 1 && $stats['pkm'] === 1 && $stats['research'] === 0
            && $stats['lecturers'] === 1 && $stats['works'] === 2 && $stats['hki'] === 1);
=======
        // HKI tidak dihitung sebagai karya katalog; ia hanya tampil sebagai angka terpisah.
        $response->assertViewHas('stats', fn (array $stats): bool => $stats['articles'] === 1 && $stats['pkm'] === 1 && $stats['research'] === 0
            && $stats['lecturers'] === 1 && $stats['hki'] === 1 && $stats['books'] === 0);
        $response->assertSee('1 HKI');
>>>>>>> c99af6e9db0da06727ab7edb3b881f599c8e753d
        $response->assertSee(route('lentera.index'), false)
            ->assertSee(route('maestro.index'), false)
            ->assertSee(route('search', ['type' => 'PKM']), false);
    }

    public function test_sdg_di_beranda_hanya_menaut_bila_ada_karyanya(): void
    {
        $this->get(route('home'))->assertOk()
            ->assertSee(route('search', ['sdg' => 4]), false)
            ->assertDontSee(route('search', ['sdg' => 5]), false);
    }

    public function test_menu_lentera_berisi_katalog_dan_menu_bersebelahan_dengan_maestro(): void
    {
        $response = $this->get(route('lentera.index'))->assertOk()->assertSee('Karya Katalog Uji');

        $response->assertSeeInOrder(['>Beranda<', '>LENTERA<', '>MAESTRO<', '>Pencarian<'], false);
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

    public function test_search_bar_navbar_tampil_kecuali_di_halaman_yang_sudah_punya_pencarian(): void
    {
        $this->get(route('lentera.index'))->assertSee('id="cari-navbar"', false);
        $this->get(route('maestro.index'))->assertSee('id="cari-navbar"', false);
        $this->get(route('home'))->assertDontSee('id="cari-navbar"', false);
        $this->get(route('search'))->assertDontSee('id="cari-navbar"', false);
    }

    public function test_pencarian_juga_menampilkan_dosen_publik_yang_cocok(): void
    {
        $this->get(route('search', ['q' => 'andi']))->assertOk()
            ->assertSee('Andi Wijaya')
            ->assertSee(route('maestro.show', 'andi-wijaya'), false)
            ->assertDontSee('Andi Privat');
    }

    public function test_pencarian_tanpa_kata_kunci_tidak_menampilkan_dosen(): void
    {
        $this->get(route('search'))->assertOk()->assertDontSee(route('maestro.show', 'andi-wijaya'), false);
    }
}
