<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Faculty;
use App\Models\User;
use App\Models\Work;
use App\Support\LocalNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Situs publik bisa berbahasa Indonesia (bawaan) atau Inggris; panel admin tetap berbahasa Indonesia. */
class LocaleSwitchTest extends TestCase
{
    use RefreshDatabase;

    public function test_situs_publik_berbahasa_indonesia_secara_bawaan(): void
    {
        $this->get(route('home'))->assertOk()
            ->assertSee('<html lang="id"', false)
            ->assertSee('Jelajahi riset Universitas Widyatama')
            ->assertDontSee('Explore research at Universitas Widyatama');
    }

    public function test_memilih_inggris_menyimpan_pilihan_dan_kembali_ke_halaman_asal(): void
    {
        $this->from(route('lentera.index'))->get(route('locale.switch', 'en'))
            ->assertRedirect(route('lentera.index'))
            ->assertSessionHas('locale', 'en');

        $this->get(route('home'))->assertOk()
            ->assertSee('<html lang="en"', false)
            ->assertSee('Explore research at Universitas Widyatama')
            ->assertSee('Home')
            ->assertDontSee('Jelajahi riset Universitas Widyatama');
    }

    public function test_kembali_ke_bahasa_indonesia_setelah_memilih_inggris(): void
    {
        $this->withSession(['locale' => 'en'])->get(route('locale.switch', 'id'))->assertSessionHas('locale', 'id');

        $this->get(route('home'))->assertOk()->assertSee('Jelajahi riset Universitas Widyatama');
    }

    public function test_bahasa_yang_tidak_tersedia_ditolak_dengan_404(): void
    {
        $this->get('/bahasa/fr')->assertNotFound();

        $this->assertNull(session('locale'));
    }

    public function test_halaman_asal_di_situs_lain_dialihkan_ke_beranda(): void
    {
        $this->from('https://situs-lain.example/jebakan')->get(route('locale.switch', 'en'))
            ->assertRedirect(route('home'));
    }

    public function test_label_dari_kode_dan_teks_riset_match_ikut_diterjemahkan(): void
    {
        $andi = Fixtures::lecturer('Andi Wijaya', 'andi-wijaya');
        $work = Work::create(['type' => 'RESEARCH', 'year' => 2025, 'title' => 'Energi Surya Desa', 'external_key' => 'R:1']);
        $work->authors()->attach($andi->id, ['position' => 1, 'corresponding' => false]);

        $this->withSession(['locale' => 'en'])->get(route('maestro.show', 'andi-wijaya'))->assertOk()
            ->assertSee('<span class="kind-tag kind-research">Research</span>', false)
            ->assertSee('Collaboration network');

        $this->withSession(['locale' => 'en'])->get(route('riset-match'))->assertOk()
            ->assertSee('Could not load recommendations')
            ->assertSee(':count matching lecturer|:count matching lecturers');
    }

    public function test_panel_admin_tetap_berbahasa_indonesia_walau_pengunjung_memilih_inggris(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@kampus.ac.id', 'password' => 'rahasia123', 'role' => Role::Admin]);
        $program = Fixtures::program(Faculty::create(['name' => 'Teknik']));
        Work::create(['type' => 'RESEARCH', 'year' => 2025, 'title' => 'Karya Admin', 'study_program_id' => $program->id]);

        $this->withSession(['locale' => 'en'])->actingAs($admin)->get(route('admin.articles.index'))->assertOk()
            ->assertSee('Penelitian')
            ->assertDontSee('>Research<', false);
    }

    public function test_angka_memakai_pemisah_ribuan_dan_bentuk_jamak_sesuai_bahasa(): void
    {
        App::setLocale('id');
        $this->assertSame('12.345', LocalNumber::format(12345));
        $this->assertSame('1.234 karya', LocalNumber::choice(':count karya', 1234));

        App::setLocale('en');
        $this->assertSame('12,345', LocalNumber::format(12345));
        $this->assertSame('1 work', LocalNumber::choice(':count karya', 1));
        $this->assertSame('1,234 works', LocalNumber::choice(':count karya', 1234));
    }
}
