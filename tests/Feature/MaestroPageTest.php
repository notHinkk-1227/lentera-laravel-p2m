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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Halaman publik MAESTRO: direktori dosen dan profil. */
class MaestroPageTest extends TestCase
{
    use RefreshDatabase;

    private Faculty $teknik;

    private StudyProgram $informatika;

    private StudyProgram $sipil;

    private Author $andi;

    private Author $citra;

    private Author $privat;

    protected function setUp(): void
    {
        parent::setUp();

        $this->teknik = Faculty::create(['name' => 'Teknik']);
        $this->informatika = StudyProgram::create(['faculty_id' => $this->teknik->id, 'name' => 'Teknik Informatika']);
        $this->sipil = StudyProgram::create(['faculty_id' => $this->teknik->id, 'name' => 'Teknik Sipil']);

        $this->andi = $this->dosen('Andi Wijaya', ['title_prefix' => 'Dr.', 'title_suffix' => 'M.T.', 'scopus_h_index' => 3, 'scopus_citations' => 50, 'nidn' => '0011223344']);
        $this->citra = $this->dosen('Citra Lestari', ['study_program_id' => $this->sipil->id, 'scopus_h_index' => 9, 'scopus_citations' => 10, 'sinta_score_overall' => 321.0]);
        $this->privat = $this->dosen('Dosen Privat', ['is_public' => false]);
    }

    /** @param  array<string, mixed>  $extra */
    private function dosen(string $name, array $extra = []): Author
    {
        return Fixtures::lecturer($name, str_replace(' ', '-', strtolower($name)), true, null, $extra + ['study_program_id' => $this->informatika->id]);
    }

    /** @param  array<int, Author>  $authors */
    private function work(string $key, string $kind, string $title, array $authors, int $year = 2025): void
    {
        (new WorkRepository)->saveFromSinta(
            null,
            ['external_key' => $key, 'type' => $kind, 'year' => $year, 'title' => $title],
            array_map(fn (Author $author): int => $author->id, $authors),
        );
    }

    private function article(string $title, Author $author): int
    {
        $admin = User::query()->firstOrCreate(['email' => 'admin@kampus.ac.id'], [
            'name' => 'Admin Uji', 'password' => 'rahasia123', 'role' => Role::Admin,
        ]);

        return (new WorkRepository)->create([
            'title' => $title, 'year' => 2025, 'type' => 'PKM', 'created_by' => $admin->id,
            'study_program_id' => $this->informatika->id,
            'authors' => [['author_id' => $author->id, 'corresponding' => true]],
        ])->id;
    }

    public function test_direktori_hanya_menampilkan_dosen_publik(): void
    {
        $this->get(route('maestro.index'))->assertOk()
            ->assertSee('Dr. Andi Wijaya, M.T.')->assertSee('Citra Lestari')->assertDontSee('Dosen Privat');
    }

    public function test_direktori_bisa_dicari_difilter_dan_diurutkan(): void
    {
        $this->get(route('maestro.index', ['q' => 'andi']))->assertOk()->assertSee('Andi Wijaya')->assertDontSee('Citra Lestari');
        $this->get(route('maestro.index', ['q' => '%']))->assertOk()->assertDontSee('Andi Wijaya');
        $this->get(route('maestro.index', ['study_program_id' => $this->sipil->id]))->assertOk()->assertSee('Citra Lestari')->assertDontSee('Andi Wijaya');

        $this->get(route('maestro.index'))->assertSeeInOrder(['Citra Lestari', 'Andi Wijaya']);
        $this->get(route('maestro.index', ['sort' => 'citations']))->assertSeeInOrder(['Andi Wijaya', 'Citra Lestari']);
        $this->get(route('maestro.index', ['sort' => 'name']))->assertSeeInOrder(['Andi Wijaya', 'Citra Lestari']);
    }

    public function test_filter_direktori_yang_tidak_valid_ditolak(): void
    {
        $this->get(route('maestro.index', ['sort' => 'nidn']))->assertSessionHasErrors('sort');
    }

    public function test_profil_dosen_privat_dan_yang_tidak_ada_mengembalikan_404(): void
    {
        $this->get(route('maestro.show', 'dosen-privat'))->assertNotFound();
        $this->get(route('maestro.show', 'tidak-ada'))->assertNotFound();
    }

    public function test_profil_tidak_pernah_menampilkan_nidn(): void
    {
        $this->get(route('maestro.show', 'andi-wijaya'))->assertOk()->assertSee('Dr. Andi Wijaya, M.T.')->assertDontSee('0011223344');
    }

    public function test_profil_menghitung_karya_per_jenis_dan_menampilkan_rekan(): void
    {
        $this->work('PKM-1', 'PKM', 'Pendampingan Bersama', [$this->andi, $this->citra]);
        $this->work('PKM-2', 'PKM', 'Pendampingan Sendiri', [$this->andi]);
        $this->work('HKI-1', 'HKI', 'Hak Cipta Bersama', [$this->andi, $this->privat]);

        $response = $this->get(route('maestro.show', 'andi-wijaya'))->assertOk();

        $response->assertViewHas('stats', fn (array $stats): bool => $stats['counts']['PKM'] === 2 && $stats['counts']['HKI'] === 1 && $stats['counts']['BUKU'] === 0);
        $response->assertSee('Pendampingan Bersama')->assertSee('Hak Cipta Bersama');
        $response->assertViewHas('works', fn ($works): bool => $works->count() === 3);
        $response->assertSee(route('maestro.show', 'citra-lestari'), false);
        $response->assertDontSee(route('maestro.show', 'dosen-privat'), false);
    }

    public function test_daftar_karya_profil_memuat_buku_dan_hki_tanpa_tautan_rincian(): void
    {
        $this->work('BUKU-1', 'BUKU', 'Buku Ajar Statistika', [$this->andi]);
        $this->work('HKI-1', 'HKI', 'Aplikasi Presensi Daring', [$this->andi]);
        $this->work('PKM-1', 'PKM', 'Pendampingan UMKM', [$this->andi]);
        $ids = Work::query()->pluck('id', 'title');

        $this->get(route('maestro.show', 'andi-wijaya'))->assertOk()
            ->assertSee('Buku Ajar Statistika')
            ->assertSee('Aplikasi Presensi Daring')
            ->assertSee('href="'.route('articles.show', $ids['Pendampingan UMKM']).'"', false)
            ->assertDontSee('href="'.route('articles.show', $ids['Buku Ajar Statistika']).'"', false)
            ->assertDontSee('href="'.route('articles.show', $ids['Aplikasi Presensi Daring']).'"', false);
    }

    public function test_karya_yang_diimpor_sinta_dan_sudah_ada_di_katalog_tampil_sekali(): void
    {
        $existing = $this->article('Karya Tertaut Katalog', $this->andi);
        $other = $this->article('Publikasi Hanya Di Katalog', $this->andi);
        // Baris SINTA dengan jenis, tahun, dan judul sama menjadi karya yang sama, bukan karya kedua.
        (new WorkRepository)->saveFromSinta($existing, ['external_key' => 'PKM-1', 'detail' => 'Skema internal'], [$this->andi->id, $this->citra->id]);

        $response = $this->get(route('maestro.show', 'andi-wijaya'))->assertOk();

        $response->assertSee(route('articles.show', $existing), false)->assertSee('Skema internal');
        $response->assertViewHas('works', fn ($works): bool => $works->pluck('id')->sort()->values()->all() === [$existing, $other]);
        $this->assertSame(2, Work::query()->count());
    }

    public function test_halaman_karya_menaut_ke_profil_dosen_publik_dengan_nama_lengkap(): void
    {
        $id = $this->article('Karya Dengan Profil', $this->andi);
        $privatId = $this->article('Karya Dosen Privat', $this->privat);

        $this->get(route('articles.show', $id))->assertOk()
            ->assertSee(route('maestro.show', 'andi-wijaya'), false)->assertSee('Dr. Andi Wijaya, M.T.');
        $this->get(route('articles.show', $privatId))->assertOk()
            ->assertDontSee(route('maestro.show', 'dosen-privat'), false);
    }

    public function test_keselarasan_sdg_diperkirakan_dari_minimal_dua_karya(): void
    {
        $this->work('RISET-1', 'RESEARCH', 'Literasi Digital Pendidikan Dasar', [$this->andi]);
        $this->work('RISET-2', 'RESEARCH', 'Pembelajaran Daring', [$this->andi]);
        $this->work('RISET-3', 'RESEARCH', 'Pengelolaan Limbah Rumah Tangga', [$this->andi]);

        $this->get(route('maestro.show', 'andi-wijaya'))->assertOk()
            ->assertViewHas('sdgCounts', fn (array $counts): bool => ($counts[4] ?? 0) === 2 && ! isset($counts[12]));
    }
}
