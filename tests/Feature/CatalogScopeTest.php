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
use Tests\Support\Fixtures;
use Tests\TestCase;

/**
 * Aturan produk: katalog, pencarian, beranda, dan halaman rincian hanya untuk penelitian dan PkM.
 * HKI dan buku hanya tampil sebagai daftar di profil dosen (MAESTRO), tanpa halaman rincian.
 */
class CatalogScopeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private StudyProgram $program;

    private Work $research;

    private Work $hki;

    private Work $book;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['name' => 'Admin', 'email' => 'a@kampus.ac.id', 'password' => 'rahasia123', 'role' => Role::Admin]);
        $this->program = Fixtures::program(Faculty::create(['name' => 'Teknik']));
        $andi = Fixtures::lecturer('Andi Wijaya', 'andi-wijaya', true, null, ['study_program_id' => $this->program->id]);

        $this->research = Work::create(['type' => 'RESEARCH', 'year' => 2025, 'title' => 'Penelitian Energi Surya', 'study_program_id' => $this->program->id, 'download_url' => 'https://contoh.ac.id/a']);
        $this->hki = Work::create(['type' => 'HKI', 'year' => 2025, 'title' => 'Hak Cipta Energi Surya', 'external_key' => 'HKI:1', 'detail' => 'Hak Cipta']);
        $this->book = Work::create(['type' => 'BUKU', 'year' => 2025, 'title' => 'Buku Energi Surya', 'external_key' => 'BUKU:1', 'detail' => 'Penerbit A', 'authors_text' => 'Andi Wijaya, Rekan Luar']);
        foreach ([$this->research, $this->hki, $this->book] as $work) {
            $work->authors()->attach($andi->id, ['position' => 1, 'corresponding' => false]);
        }
    }

    public function test_pencarian_dan_katalog_hanya_memuat_penelitian_dan_pkm(): void
    {
        $this->get(route('lentera.index', ['q' => 'Energi Surya']))->assertOk()
            ->assertSee('Penelitian Energi Surya')
            ->assertDontSee('Hak Cipta Energi Surya')
            ->assertDontSee('Buku Energi Surya');

        $repo = app(WorkRepository::class);
        $this->assertSame(1, $repo->countPublished());
        $this->assertSame(['RESEARCH' => 1], $repo->countPublishedByType());
        $this->assertSame(['BUKU' => 1, 'HKI' => 1, 'RESEARCH' => 1], collect($repo->countAllPublishedByType())->sortKeys()->all());
    }

    public function test_halaman_rincian_hki_dan_buku_tidak_ada(): void
    {
        $this->get(route('articles.show', $this->research))->assertOk();
        $this->get(route('articles.show', $this->hki))->assertNotFound();
        $this->get(route('articles.show', $this->book))->assertNotFound();
        $this->get(route('articles.download', $this->hki))->assertNotFound();
    }

    public function test_profil_dosen_mendaftar_hki_dan_buku_tanpa_tautan_rincian(): void
    {
        $response = $this->get(route('maestro.show', 'andi-wijaya'))->assertOk()
            ->assertSee('Penelitian Energi Surya')
            ->assertSee(route('articles.show', $this->research), false)
            ->assertSee('Hak Cipta Energi Surya')
            ->assertSee('Buku Energi Surya')
            ->assertSee('Penerbit A')
            ->assertDontSee(route('articles.show', $this->hki), false)
            ->assertDontSee(route('articles.show', $this->book), false);

        $response->assertViewHas('stats', fn (array $stats): bool => $stats['counts']['HKI'] === 1 && $stats['counts']['BUKU'] === 1 && $stats['counts']['RESEARCH'] === 1);
        $response->assertViewHas('works', fn ($works): bool => $works->pluck('id')->sort()->values()->all() === [$this->research->id, $this->hki->id, $this->book->id]);
    }

    public function test_hki_dan_buku_tidak_membentuk_kolaborasi_dan_tidak_masuk_jumlah_karya_direktori(): void
    {
        $budi = Fixtures::lecturer('Budi Santoso', 'budi-santoso', true, null, ['study_program_id' => $this->program->id]);
        $this->hki->authors()->attach($budi->id, ['position' => 2, 'corresponding' => false]);

        // Budi hanya berbagi HKI dengan Andi, jadi bukan rekan kolaborasi (walau namanya tampil di kartu HKI).
        $this->get(route('maestro.show', 'andi-wijaya'))->assertOk()
            ->assertViewHas('collaborators', fn ($collaborators): bool => $collaborators->isEmpty())
            ->assertViewHas('network', fn (array $network): bool => count($network['nodes']) === 1);

        $row = collect($this->get(route('maestro.index', ['q' => 'andi']))->viewData('lecturers')->items())->first();
        $this->assertEquals(1, $row->works_count, 'jumlah karya di direktori hanya penelitian dan PkM');
    }

    public function test_beranda_menyebut_hki_dan_buku_hanya_sebagai_keterangan(): void
    {
        $this->get(route('home'))->assertOk()
            ->assertViewHas('stats', fn (array $stats): bool => $stats['articles'] === 1 && $stats['works'] === 3 && $stats['hki'] === 1 && $stats['books'] === 1)
            ->assertSee('1 HKI')->assertSee('1 buku');
    }

    public function test_panel_admin_hanya_mengelola_penelitian_dan_pkm(): void
    {
        $this->actingAs($this->admin)->get(route('admin.articles.index'))->assertOk()
            ->assertSee('Penelitian Energi Surya')->assertDontSee('Hak Cipta Energi Surya')->assertDontSee('Buku Energi Surya');

        $this->actingAs($this->admin)->get(route('admin.articles.edit', $this->hki))->assertNotFound();
        $this->actingAs($this->admin)->delete(route('admin.articles.destroy', $this->book))->assertNotFound();
        $this->assertNotNull(Work::query()->find($this->book->id));

        $this->actingAs($this->admin)->post(route('admin.articles.store'), [
            'type' => 'HKI', 'title' => 'HKI lewat form', 'year' => 2025, 'faculty_id' => $this->program->faculty_id,
            'study_program_id' => $this->program->id, 'abstract' => 'x', 'authors' => [['name' => 'A', 'type' => 'EKSTERNAL']], 'corresponding' => 0,
        ])->assertSessionHasErrors('type');
    }
}
