<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Author;
use App\Models\LecturerProfile;
use App\Models\PublicationStat;
use App\Models\User;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Input manual oleh admin untuk data dosen, buku & HKI, dan statistik publikasi. */
class AdminManualInputTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Admin Uji', 'email' => 'admin@kampus.ac.id', 'password' => 'rahasia123', 'role' => Role::Admin,
        ]);
    }

    /** @param  array<string, mixed>  $override */
    private function dosenInput(array $override = []): array
    {
        return array_replace([
            'name' => 'Dewi Sari', 'type' => 'DOSEN', 'sinta_id' => '7001', 'scopus_author_id' => '5700012345',
            'scholar_id' => 'aaaaaaaaaaa1', 'academic_rank' => 'Lektor', 'education' => 'S3',
        ], $override);
    }

    // ---- Dosen ------------------------------------------------------------------------

    public function test_tamu_tidak_bisa_memakai_form_manual(): void
    {
        $this->get(route('admin.book-hki.index'))->assertRedirect(route('login'));
        $this->post(route('admin.book-hki.store'), [])->assertRedirect(route('login'));
        $this->get(route('admin.publication-stats.index'))->assertRedirect(route('login'));
        $this->post(route('admin.publication-stats.store'), [])->assertRedirect(route('login'));
    }

    public function test_dosen_baru_menyimpan_id_dan_data_akademik(): void
    {
        $this->actingAs($this->admin)->post(route('admin.authors.store'), $this->dosenInput())
            ->assertRedirect(route('admin.authors.index'));

        $profile = Author::query()->where('name', 'Dewi Sari')->firstOrFail()->lecturerProfile;
        $this->assertSame('7001', $profile->sinta_id);
        $this->assertSame('5700012345', $profile->scopus_author_id);
        $this->assertSame('aaaaaaaaaaa1', $profile->scholar_id);
        $this->assertSame('Lektor', $profile->academic_rank);
        $this->assertSame('S3', $profile->education);
    }

    public function test_id_scholar_dari_url_profil_disimpan_sebagai_id_saja(): void
    {
        $this->actingAs($this->admin)->post(route('admin.authors.store'), $this->dosenInput([
            'scholar_id' => 'https://scholar.google.com/citations?user=bbbbbbbbbbb2&hl=id',
        ]))->assertRedirect(route('admin.authors.index'));

        $this->assertSame('bbbbbbbbbbb2', LecturerProfile::query()->where('sinta_id', '7001')->value('scholar_id'));
    }

    public function test_id_dosen_yang_salah_atau_sudah_dipakai_ditolak(): void
    {
        Fixtures::lecturer('Andi Wijaya', 'andi-wijaya', true, null, ['sinta_id' => '7001', 'scholar_id' => 'aaaaaaaaaaa1', 'scopus_author_id' => '5700012345']);

        $this->actingAs($this->admin)->post(route('admin.authors.store'), $this->dosenInput())
            ->assertSessionHasErrors(['sinta_id', 'scholar_id', 'scopus_author_id']);
        $this->actingAs($this->admin)->post(route('admin.authors.store'), $this->dosenInput(['sinta_id' => 'abc', 'scopus_author_id' => 'x1', 'scholar_id' => 'bukan-id']))
            ->assertSessionHasErrors(['sinta_id', 'scopus_author_id', 'scholar_id']);
        $this->assertFalse(Author::query()->where('name', 'Dewi Sari')->exists());
    }

    public function test_ubah_dosen_mengosongkan_id_dan_tidak_bentrok_dengan_dirinya_sendiri(): void
    {
        $dosen = Fixtures::lecturer('Andi Wijaya', 'andi-wijaya', true, null, ['sinta_id' => '7001', 'scholar_id' => 'aaaaaaaaaaa1']);

        $this->actingAs($this->admin)->put(route('admin.authors.update', $dosen->id), [
            'name' => 'Andi Wijaya', 'type' => 'DOSEN', 'sinta_id' => '7001', 'scholar_id' => 'aaaaaaaaaaa1', 'academic_rank' => 'Lektor Kepala',
        ])->assertRedirect(route('admin.authors.index'));
        $this->assertSame('Lektor Kepala', $dosen->lecturerProfile->fresh()->academic_rank);

        $this->actingAs($this->admin)->put(route('admin.authors.update', $dosen->id), [
            'name' => 'Andi Wijaya', 'type' => 'DOSEN', 'sinta_id' => '7001', 'scholar_id' => '',
        ])->assertRedirect(route('admin.authors.index'));
        $this->assertNull($dosen->lecturerProfile->fresh()->scholar_id);
    }

    public function test_form_dosen_menampilkan_kolom_id(): void
    {
        $this->actingAs($this->admin)->get(route('admin.authors.create'))
            ->assertOk()->assertSee('ID SINTA')->assertSee('ID Google Scholar')->assertSee('Jabatan fungsional');
    }

    // ---- Buku & HKI -------------------------------------------------------------------

    /** @param  array<string, mixed>  $override */
    private function bukuInput(array $override = []): array
    {
        return array_replace([
            'type' => 'BUKU', 'title' => 'Manajemen Inovasi untuk UMKM', 'year' => 2024,
            'detail' => 'Buku Ajar', 'lecturers' => "Andi Wijaya\nCitra Lestari", 'authors_text' => 'Andi Wijaya; Citra Lestari; Rekan Luar',
        ], $override);
    }

    public function test_buku_ditambah_manual_dengan_dosen_yang_cocok_persis(): void
    {
        $andi = Fixtures::lecturer('Andi Wijaya', 'andi-wijaya', true, null, ['sinta_id' => '1001']);
        $citra = Fixtures::lecturer('Citra Lestari', 'citra-lestari', true, null, ['sinta_id' => '1002']);

        $this->actingAs($this->admin)->post(route('admin.book-hki.store'), $this->bukuInput())
            ->assertRedirect(route('admin.book-hki.index'))->assertSessionHas('success');

        $work = Work::query()->where('title', 'Manajemen Inovasi untuk UMKM')->firstOrFail();
        $this->assertSame('BUKU', $work->type->value);
        $this->assertSame('MANUAL', $work->source->value);
        $this->assertNull($work->external_key);
        $this->assertSame([$andi->id, $citra->id], $work->authors->pluck('id')->all());
        $this->assertSame('Andi Wijaya; Citra Lestari; Rekan Luar', $work->authors_text);

        $this->actingAs($this->admin)->get(route('admin.book-hki.index'))->assertOk()->assertSee('Manajemen Inovasi untuk UMKM')->assertSee('Manual');
    }

    public function test_hki_tanpa_dosen_diterima_bila_ada_penulis_asli(): void
    {
        $this->actingAs($this->admin)->post(route('admin.book-hki.store'), $this->bukuInput(['type' => 'HKI', 'lecturers' => '']))
            ->assertRedirect(route('admin.book-hki.index'));

        $this->assertSame(0, Work::query()->firstOrFail()->authors()->count());
    }

    public function test_dosen_tidak_dikenal_atau_hanya_mirip_ditolak_dan_tidak_membuat_penulis_baru(): void
    {
        Fixtures::lecturer('Andi Wijaya', 'andi-wijaya', true, null, ['sinta_id' => '1001']);
        $before = Author::query()->count();

        $this->actingAs($this->admin)->post(route('admin.book-hki.store'), $this->bukuInput(['lecturers' => 'Tamu Asing']))
            ->assertSessionHasErrors('lecturers');
        $this->actingAs($this->admin)->post(route('admin.book-hki.store'), $this->bukuInput(['lecturers' => 'Andi Wijayaa']))
            ->assertSessionHasErrors('lecturers');

        $this->assertSame(0, Work::query()->count());
        $this->assertSame($before, Author::query()->count());
    }

    public function test_buku_tanpa_dosen_dan_tanpa_penulis_asli_ditolak_dan_isian_lain_divalidasi(): void
    {
        $this->actingAs($this->admin)->post(route('admin.book-hki.store'), $this->bukuInput(['lecturers' => '', 'authors_text' => '']))
            ->assertSessionHasErrors('lecturers');
        $this->actingAs($this->admin)->post(route('admin.book-hki.store'), $this->bukuInput(['type' => 'PKM', 'title' => 'abc', 'year' => 1800]))
            ->assertSessionHasErrors(['type', 'title', 'year']);
        $this->assertSame(0, Work::query()->count());
    }

    public function test_ubah_dan_hapus_buku(): void
    {
        $andi = Fixtures::lecturer('Andi Wijaya', 'andi-wijaya', true, null, ['sinta_id' => '1001']);
        $this->actingAs($this->admin)->post(route('admin.book-hki.store'), $this->bukuInput(['lecturers' => 'Andi Wijaya']));
        $work = Work::query()->firstOrFail();

        $this->actingAs($this->admin)->get(route('admin.book-hki.edit', $work->id))->assertOk()->assertSee('Andi Wijaya');
        $this->actingAs($this->admin)->put(route('admin.book-hki.update', $work->id), $this->bukuInput(['title' => 'Judul Baru Buku Ajar', 'year' => 2025, 'lecturers' => 'Andi Wijaya']))
            ->assertRedirect(route('admin.book-hki.index'));
        $this->assertSame('Judul Baru Buku Ajar', $work->fresh()->title);
        $this->assertSame([$andi->id], $work->fresh()->authors->pluck('id')->all());

        $this->actingAs($this->admin)->delete(route('admin.book-hki.destroy', $work->id))->assertRedirect(route('admin.book-hki.index'));
        $this->assertSame(0, Work::query()->count());
    }

    public function test_halaman_buku_hki_tidak_membuka_karya_katalog(): void
    {
        $penelitian = Work::create(['type' => 'RESEARCH', 'title' => 'Penelitian Katalog Contoh', 'year' => 2024, 'status' => 'PUBLISHED', 'source' => 'MANUAL']);

        $this->actingAs($this->admin)->get(route('admin.book-hki.edit', $penelitian->id))->assertNotFound();
        $this->actingAs($this->admin)->delete(route('admin.book-hki.destroy', $penelitian->id))->assertNotFound();
        $this->assertSame(1, Work::query()->count());
    }

    // ---- Statistik publikasi ----------------------------------------------------------

    /** @param  array<string, mixed>  $override */
    private function statInput(array $override = []): array
    {
        return array_replace(['source' => 'SCOPUS', 'year' => 2025, 'category' => 'all', 'documents' => 120, 'citations' => 340], $override);
    }

    public function test_statistik_ditambah_manual_dengan_kategori_dinormalkan_dan_baris_ekspor_bawaan(): void
    {
        $this->actingAs($this->admin)->post(route('admin.publication-stats.store'), $this->statInput())
            ->assertRedirect(route('admin.publication-stats.index'));

        $stat = PublicationStat::query()->firstOrFail();
        $this->assertSame('ALL', $stat->category);
        $this->assertSame(120, $stat->rows_exported, 'dikosongkan = sama dengan jumlah karya');
        $this->assertSame(340, $stat->citations);

        $this->actingAs($this->admin)->post(route('admin.publication-stats.store'), $this->statInput(['category' => '', 'year' => 2024, 'citations' => '']))
            ->assertRedirect(route('admin.publication-stats.index'));
        $this->assertSame(['ALL'], PublicationStat::query()->where('year', 2024)->pluck('category')->all());
        $this->assertSame(0, PublicationStat::query()->where('year', 2024)->value('citations'));
    }

    public function test_statistik_kembar_ditolak_tetapi_ubah_dirinya_sendiri_boleh(): void
    {
        $this->actingAs($this->admin)->post(route('admin.publication-stats.store'), $this->statInput());

        $this->actingAs($this->admin)->post(route('admin.publication-stats.store'), $this->statInput(['category' => 'ALL']))
            ->assertSessionHasErrors('category');
        $this->assertSame(1, PublicationStat::query()->count());

        $stat = PublicationStat::query()->firstOrFail();
        $this->actingAs($this->admin)->put(route('admin.publication-stats.update', $stat->id), $this->statInput(['documents' => 130]))
            ->assertRedirect(route('admin.publication-stats.index'));
        $this->assertSame(130, $stat->fresh()->documents);
    }

    public function test_statistik_divalidasi_dan_bisa_dihapus(): void
    {
        $this->actingAs($this->admin)->post(route('admin.publication-stats.store'), $this->statInput(['source' => 'LAIN', 'documents' => -1, 'year' => 1800]))
            ->assertSessionHasErrors(['source', 'documents', 'year']);

        $this->actingAs($this->admin)->post(route('admin.publication-stats.store'), $this->statInput());
        $stat = PublicationStat::query()->firstOrFail();
        $this->actingAs($this->admin)->get(route('admin.publication-stats.index', ['source' => 'SCOPUS']))->assertOk()->assertSee('Scopus');
        $this->actingAs($this->admin)->delete(route('admin.publication-stats.destroy', $stat->id))->assertRedirect(route('admin.publication-stats.index'));
        $this->assertSame(0, PublicationStat::query()->count());
    }
}
