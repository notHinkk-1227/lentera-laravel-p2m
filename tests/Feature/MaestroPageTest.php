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
        $response->assertSee(route('maestro.show', 'citra-lestari'), false);
        $response->assertDontSee(route('maestro.show', 'dosen-privat'), false);
    }

    public function test_daftar_karya_menggabungkan_semua_jenis_urut_tahun_terbaru(): void
    {
        $this->work('PKM-1', 'PKM', 'Pendampingan Desa', [$this->andi], 2025);
        $this->work('HKI-1', 'HKI', 'Hak Cipta Aplikasi', [$this->andi], 2026);
        $this->work('BUKU-1', 'BUKU', 'Buku Ajar Statistik', [$this->andi], 2024);
        $this->work('HKI-2', 'HKI', 'Hak Cipta Milik Dosen Lain', [$this->citra], 2026);

        $response = $this->get(route('maestro.show', 'andi-wijaya'))->assertOk()
            ->assertSee('Daftar karya (3)', false)
            ->assertSeeInOrder(['Hak Cipta Aplikasi', 'Pendampingan Desa', 'Buku Ajar Statistik'])
            ->assertDontSee('Hak Cipta Milik Dosen Lain');

        // 'works' tetap karya katalog saja (dipakai SDG), 'listing' memuat semua jenis.
        $response->assertViewHas('works', fn ($works): bool => $works->count() === 1);
        $response->assertViewHas('listing', fn ($listing): bool => $listing->count() === 3);
    }

    public function test_daftar_karya_menampilkan_rincian_hki_ringkas_sedangkan_data_tetap_lengkap(): void
    {
        $detail = 'Hak Cipta · Status: Terbit · Pemegang: Andi Wijaya · No. Registrasi: 001324745 · Tgl Registrasi: 2026-07-04'
            .' · Tgl Pengajuan: 2026-07-04 · Tgl Diterima: 2026-07-05 · No. Publikasi: 001324746 · Tgl Publikasi: 2026-07-06';
        (new WorkRepository)->saveFromSinta(
            null,
            ['external_key' => 'HKI-9', 'type' => 'HKI', 'year' => 2026, 'title' => 'HKI Rincian Lengkap', 'detail' => $detail],
            [$this->andi->id],
        );

        $this->get(route('maestro.show', 'andi-wijaya'))->assertOk()
            ->assertSee('HKI Rincian Lengkap')
            ->assertSee('Hak Cipta · Status: Terbit · Pemegang: Andi Wijaya · No. Registrasi: 001324745 · Tgl Registrasi: 2026-07-04')
            ->assertDontSee('Tgl Pengajuan')
            ->assertDontSee('Tgl Diterima')
            ->assertDontSee('No. Publikasi')
            ->assertDontSee('Tgl Publikasi');

        $this->assertSame($detail, Work::query()->where('external_key', 'HKI-9')->value('detail'));
    }

    public function test_jaringan_kolaborasi_tetap_hanya_dari_penelitian_dan_pkm(): void
    {
        $this->work('HKI-1', 'HKI', 'Hak Cipta Bersama Citra', [$this->andi, $this->citra]);
        $this->work('BUKU-1', 'BUKU', 'Buku Bersama Citra', [$this->andi, $this->citra]);

        $this->get(route('maestro.show', 'andi-wijaya'))->assertOk()
            ->assertSee('Hak Cipta Bersama Citra')
            ->assertViewHas('collaborators', fn ($collaborators): bool => $collaborators->isEmpty());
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

    public function test_hki_dan_buku_tampil_di_daftar_karya_tetapi_tanpa_halaman_detail(): void
    {
        $this->work('PKM-1', 'PKM', 'Pendampingan Desa Mandiri', [$this->andi]);
        $this->work('HKI-1', 'HKI', 'Hak Cipta Aplikasi Rahasia', [$this->andi]);
        $this->work('BUKU-1', 'BUKU', 'Buku Ajar Rahasia', [$this->andi]);

        $this->get(route('maestro.show', 'andi-wijaya'))->assertOk()
            ->assertSee('Pendampingan Desa Mandiri')
            ->assertSee('Hak Cipta Aplikasi Rahasia')
            ->assertSee('Buku Ajar Rahasia')
            ->assertViewHas('stats', fn (array $stats): bool => $stats['counts']['PKM'] === 1 && $stats['counts']['HKI'] === 1
                && $stats['counts']['BUKU'] === 1 && $stats['total'] === 1);

        $hki = Work::query()->where('external_key', 'HKI-1')->firstOrFail();
        $this->get(route('articles.show', $hki->id))->assertNotFound();
        $this->get(route('articles.download', $hki->id))->assertNotFound();

        // Judul HKI di daftar profil bukan tautan ke halaman detail (yang memang tidak ada).
        $this->get(route('maestro.show', 'andi-wijaya'))->assertDontSee(route('articles.show', $hki->id), false);
    }

    public function test_direktori_menampilkan_jumlah_karya_hki_dan_buku_per_dosen(): void
    {
        $this->work('PKM-1', 'PKM', 'Pendampingan Desa Mandiri', [$this->andi]);
        $this->work('HKI-1', 'HKI', 'Hak Cipta Satu', [$this->andi]);
        $this->work('HKI-2', 'HKI', 'Hak Cipta Dua', [$this->andi]);
        $this->work('BUKU-1', 'BUKU', 'Buku Ajar Satu', [$this->andi]);

        $response = $this->get(route('maestro.index', ['q' => 'andi']))->assertOk();

        $row = collect($response->viewData('lecturers')->items())->first();
        $this->assertEquals(1, $row->works_count);
        $this->assertEquals(2, $row->hki_count);
        $this->assertEquals(1, $row->books_count);
        $response->assertSee('2 HKI')->assertSee('1 buku');
    }

    public function test_hki_dan_buku_tidak_membentuk_kolaborasi_di_profil(): void
    {
        $dedi = $this->dosen('Dedi Hakim');
        $this->work('PKM-1', 'PKM', 'Pendampingan Bersama', [$this->andi, $this->citra]);
        $this->work('HKI-1', 'HKI', 'Hak Cipta Bersama Dedi', [$this->andi, $dedi]);
        $this->work('BUKU-1', 'BUKU', 'Buku Bersama Dedi', [$this->andi, $dedi]);

        $this->get(route('maestro.show', 'andi-wijaya'))->assertOk()
            ->assertViewHas('collaborators', fn ($collaborators): bool => $collaborators->pluck('slug')->all() === ['citra-lestari'])
            ->assertViewHas('network', fn (array $network): bool => collect($network['nodes'])->pluck('slug')->sort()->values()->all() === ['andi-wijaya', 'citra-lestari']);
    }
}
