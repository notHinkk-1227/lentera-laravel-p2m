<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AuthorType;
use App\Enums\Region;
use App\Enums\Role;
use App\Enums\WorkType;
use App\Models\Author;
use App\Models\Faculty;
use App\Models\PkmFocusArea;
use App\Models\ResearchTheme;
use App\Models\RoadmapTopic;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\Work;
use App\Repositories\WorkRepository;
use Database\Seeders\RoadmapSeeder;
use Database\Seeders\SdgSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Input karya satuan oleh admin: daftar, tambah, ubah, hapus, dan aturan validasinya. */
class AdminWorkTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Faculty $faculty;

    private StudyProgram $program;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SdgSeeder::class);
        $this->admin = User::create([
            'name' => 'Admin Uji', 'email' => 'admin@kampus.ac.id', 'password' => 'rahasia123', 'role' => Role::Admin,
        ]);
        $this->faculty = Faculty::create(['name' => 'Teknik']);
        $this->program = StudyProgram::create(['faculty_id' => $this->faculty->id, 'name' => 'Teknik Informatika']);
    }

    /** @param  array<string, mixed>  $override */
    private function payload(array $override = []): array
    {
        return array_replace([
            'title' => 'Judul Karya Uji',
            'abstract' => 'Ringkasan karya uji.',
            'year' => 2025,
            'type' => 'RESEARCH',
            'faculty_id' => $this->faculty->id,
            'study_program_id' => $this->program->id,
            'venue' => 'Jurnal Uji',
            'venue_classification' => 'Jurnal Nasional Terakreditasi SINTA 2',
            'keywords' => ['energi', 'surya'],
            'sdg_numbers' => [7, 13],
            'authors' => [
                ['name' => 'Andi Wijaya', 'type' => 'DOSEN', 'affiliation' => 'Teknik'],
                ['name' => 'Rizky Pratama', 'type' => 'MAHASISWA'],
            ],
            'corresponding' => 1,
        ], $override);
    }

    /** Karya langsung lewat repository, untuk menyiapkan data tanpa melalui form. */
    private function makeArticle(string $title, array $extra = []): Work
    {
        $author = Author::firstOrCreate(['name' => 'Penulis Dasar', 'type' => AuthorType::Dosen->value]);

        return (new WorkRepository)->create(array_merge([
            'title' => $title, 'year' => 2025, 'created_by' => $this->admin->id,
            'faculty_id' => $this->faculty->id, 'study_program_id' => $this->program->id,
            'authors' => [['author_id' => $author->id, 'corresponding' => true]],
        ], $extra));
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(route('admin.articles.index'))->assertRedirect(route('login'));
        $this->get(route('admin.articles.create'))->assertRedirect(route('login'));
        $this->post(route('admin.articles.store'), $this->payload())->assertRedirect(route('login'));
        $this->assertSame(0, Work::query()->count());
    }

    public function test_daftar_karya_bisa_dicari_dan_difilter(): void
    {
        $this->makeArticle('Karya Listrik');
        $this->makeArticle('Karya Sipil', ['type' => 'PKM']);

        $this->actingAs($this->admin)->get(route('admin.articles.index'))
            ->assertOk()->assertSee('Karya Listrik')->assertSee('Karya Sipil')->assertSee('2 karya');

        $this->actingAs($this->admin)->get(route('admin.articles.index', ['q' => 'Sipil']))
            ->assertOk()->assertSee('Karya Sipil')->assertDontSee('Karya Listrik');

        $this->actingAs($this->admin)->get(route('admin.articles.index', ['type' => 'PKM']))
            ->assertOk()->assertSee('Karya Sipil')->assertDontSee('Karya Listrik');
    }

    public function test_halaman_tambah_karya_memuat_form_dan_pilihan_prodi(): void
    {
        $this->actingAs($this->admin)->get(route('admin.articles.create'))
            ->assertOk()
            ->assertSee('id="article-form"', false)
            ->assertSee('name="study_program_id"', false)
            ->assertSee('Teknik Informatika')
            ->assertSee('Simpan karya');
    }

    public function test_karya_baru_langsung_terbit_dengan_penulis_berurutan(): void
    {
        $this->actingAs($this->admin)->post(route('admin.articles.store'), $this->payload())
            ->assertRedirect(route('admin.articles.index'))
            ->assertSessionHas('success');

        $article = Work::query()->with(['authors', 'keywords', 'sdgs'])->firstOrFail();
        $this->assertSame('PUBLISHED', $article->status->value);
        $this->assertNotNull($article->published_at);
        $this->assertEquals($this->admin->id, $article->created_by);
        $this->assertSame($this->program->id, $article->study_program_id);
        $this->assertSame('Jurnal Uji', $article->venue);
        $this->assertSame('Jurnal Nasional Terakreditasi SINTA 2', $article->venue_classification);
        $this->assertEqualsCanonicalizing(['energi', 'surya'], $article->keywords->pluck('keyword')->all());
        $this->assertEquals([7, 13], $article->sdgs->pluck('number')->all());
        $this->assertSame(['Andi Wijaya', 'Rizky Pratama'], $article->authors->pluck('name')->all());
        $this->assertSame([false, true], $article->authors->map(fn ($a) => (bool) $a->pivot->corresponding)->all());
        $this->assertSame(AuthorType::Dosen, Author::query()->where('name', 'Andi Wijaya')->firstOrFail()->type);

        $this->get(route('articles.show', $article->id))->assertOk()->assertSee('Judul Karya Uji');
    }

    public function test_abstrak_kata_kunci_dan_sdg_boleh_kosong(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.articles.store'), $this->payload(['abstract' => null, 'keywords' => [], 'sdg_numbers' => [], 'venue' => null]))
            ->assertRedirect(route('admin.articles.index'));

        $article = Work::query()->with(['keywords', 'sdgs'])->firstOrFail();
        $this->assertNull($article->abstract);
        $this->assertNull($article->venue);
        $this->assertCount(0, $article->keywords);
        $this->assertCount(0, $article->sdgs);
    }

    public function test_isian_wajib_divalidasi(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.articles.store'), $this->payload(['title' => '', 'authors' => [], 'faculty_id' => null, 'study_program_id' => null]))
            ->assertSessionHasErrors(['title', 'authors', 'faculty_id', 'study_program_id']);

        $this->actingAs($this->admin)
            ->post(route('admin.articles.store'), $this->payload(['year' => 1800, 'download_url' => 'javascript:alert(1)', 'doi' => 'bukan-doi']))
            ->assertSessionHasErrors(['year', 'download_url', 'doi']);

        $this->assertSame(0, Work::query()->count());
    }

    public function test_prodi_harus_milik_fakultas_yang_dipilih(): void
    {
        $lain = Faculty::create(['name' => 'Ekonomi dan Bisnis']);
        $prodiLain = StudyProgram::create(['faculty_id' => $lain->id, 'name' => 'Manajemen S1']);

        $this->actingAs($this->admin)
            ->post(route('admin.articles.store'), $this->payload(['study_program_id' => $prodiLain->id]))
            ->assertSessionHasErrors('study_program_id');

        $this->assertSame(0, Work::query()->count());
    }

    public function test_penulis_terdaftar_dipakai_ulang_dan_tidak_boleh_ganda(): void
    {
        $dewi = Author::create(['name' => 'Dewi Lestari', 'type' => AuthorType::Dosen->value]);

        // Nama + tipe yang sama dengan penulis terdaftar: dipakai ulang, bukan dibuat baru.
        $this->actingAs($this->admin)->post(route('admin.articles.store'), $this->payload([
            'authors' => [['name' => 'Dewi Lestari', 'type' => 'DOSEN']], 'corresponding' => 0,
        ]))->assertRedirect(route('admin.articles.index'));
        $this->assertSame(1, Author::query()->where('name', 'Dewi Lestari')->count());

        // Penulis yang sama dua kali dalam satu karya ditolak.
        $this->actingAs($this->admin)->post(route('admin.articles.store'), $this->payload([
            'title' => 'Karya Kedua',
            'authors' => [['author_id' => $dewi->id], ['name' => 'Dewi Lestari', 'type' => 'DOSEN']],
        ]))->assertSessionHasErrors('authors');
        $this->assertSame(1, Work::query()->count());
    }

    public function test_pkm_menyimpan_wilayah_mitra_dan_bidang_fokus(): void
    {
        $this->seed(RoadmapSeeder::class);
        $fokus = PkmFocusArea::query()->firstOrFail();

        $this->actingAs($this->admin)->post(route('admin.articles.store'), $this->payload([
            'type' => 'PKM', 'region' => 'LOKAL', 'partner' => 'PT Mitra Uji', 'pkm_focus_area_ids' => [$fokus->id],
        ]))->assertRedirect(route('admin.articles.index'));

        $article = Work::query()->with('pkmFocusAreas')->firstOrFail();
        $this->assertSame(Region::Lokal, $article->region);
        $this->assertSame('PT Mitra Uji', $article->partner);
        $this->assertSame([$fokus->id], $article->pkmFocusAreas->pluck('id')->all());
    }

    public function test_topik_roadmap_harus_sesuai_jenis_karya(): void
    {
        $this->seed(RoadmapSeeder::class);
        $topikPkm = RoadmapTopic::query()->where('type', 'PKM')->firstOrFail();

        $this->actingAs($this->admin)
            ->post(route('admin.articles.store'), $this->payload(['roadmap_topic_id' => $topikPkm->id]))
            ->assertSessionHasErrors('roadmap_topic_id');
        $this->assertSame(0, Work::query()->count());
    }

    public function test_tema_harus_sesuai_spesialisasi_topik(): void
    {
        $this->seed(RoadmapSeeder::class);
        $topik = RoadmapTopic::query()->with('stream.themes')->where('type', 'RESEARCH')->whereNotNull('research_stream_id')->firstOrFail();
        $diLuar = ResearchTheme::query()->whereNotIn('id', $topik->stream->themes->pluck('id'))->first();
        $diDalam = $topik->stream->themes->first();

        if ($diLuar === null || $diDalam === null) {
            $this->markTestSkipped('Data seed tidak punya tema di luar spesialisasi topik ini.');
        }

        $this->actingAs($this->admin)
            ->post(route('admin.articles.store'), $this->payload(['roadmap_topic_id' => $topik->id, 'theme_ids' => [$diLuar->id]]))
            ->assertSessionHasErrors('theme_ids');

        $this->actingAs($this->admin)
            ->post(route('admin.articles.store'), $this->payload(['roadmap_topic_id' => $topik->id, 'theme_ids' => [$diDalam->id]]))
            ->assertRedirect(route('admin.articles.index'));
        $this->assertSame(1, Work::query()->count());
    }

    public function test_ubah_karya_mengganti_isi_tanpa_mengubah_waktu_terbit(): void
    {
        $article = $this->makeArticle('Judul Awal', ['keywords' => ['lama']]);
        $terbit = $article->refresh()->published_at;

        $this->actingAs($this->admin)->get(route('admin.articles.edit', $article->id))
            ->assertOk()->assertSee('Judul Awal')->assertSee('Ubah karya')->assertSee('Penulis Dasar');

        $this->actingAs($this->admin)
            ->put(route('admin.articles.update', $article->id), $this->payload(['title' => 'Judul Sudah Diubah', 'keywords' => ['baru']]))
            ->assertRedirect(route('admin.articles.index'))
            ->assertSessionHas('success');

        $article->refresh()->load(['keywords', 'authors']);
        $this->assertSame('Judul Sudah Diubah', $article->title);
        $this->assertSame(['baru'], $article->keywords->pluck('keyword')->all());
        $this->assertSame(['Andi Wijaya', 'Rizky Pratama'], $article->authors->pluck('name')->all());
        $this->assertEquals($terbit, $article->published_at);
        $this->assertSame(1, Work::query()->count());
    }

    public function test_hapus_karya_menghapus_relasinya_tetapi_penulis_tetap_ada(): void
    {
        $article = $this->makeArticle('Akan Dihapus', ['keywords' => ['x'], 'sdg_numbers' => [4]]);
        $penulis = Author::query()->count();

        $this->actingAs($this->admin)->delete(route('admin.articles.destroy', $article->id))
            ->assertRedirect(route('admin.articles.index'))->assertSessionHas('success');

        $this->assertSame(0, Work::query()->count());
        $this->assertSame(0, DB::table('work_authors')->count());
        $this->assertSame(0, DB::table('work_keywords')->count());
        $this->assertSame($penulis, Author::query()->count());
    }

    public function test_karya_yang_menjadi_sumber_riset_tidak_bisa_dihapus(): void
    {
        $riset = $this->makeArticle('Riset Sumber');
        $this->makeArticle('PkM Lanjutan', ['type' => 'PKM', 'source_work_id' => $riset->id]);

        $this->actingAs($this->admin)->delete(route('admin.articles.destroy', $riset->id))
            ->assertRedirect(route('admin.articles.index'))->assertSessionHas('error');

        $this->assertNotNull(Work::query()->find($riset->id));
    }

    public function test_karya_yang_menjadi_sumber_riset_tidak_bisa_diubah_menjadi_pkm(): void
    {
        $riset = $this->makeArticle('Riset Sumber');
        $this->makeArticle('PkM Lanjutan', ['type' => 'PKM', 'source_work_id' => $riset->id]);

        $this->actingAs($this->admin)->put(route('admin.articles.update', $riset->id), $this->payload(['type' => 'PKM']))
            ->assertSessionHasErrors(['type' => 'Karya ini masih menjadi sumber riset bagi PkM lain, jadi jenisnya tidak bisa diubah.']);

        $this->assertSame(WorkType::Research, $riset->fresh()->type);
    }

    public function test_penelitian_tanpa_tindak_lanjut_bisa_diubah_menjadi_pkm(): void
    {
        $riset = $this->makeArticle('Riset Mandiri');

        $this->actingAs($this->admin)->put(route('admin.articles.update', $riset->id), $this->payload(['type' => 'PKM']))
            ->assertRedirect(route('admin.articles.index'))->assertSessionHasNoErrors();

        $this->assertSame(WorkType::Pkm, $riset->fresh()->type);
    }

    public function test_ubah_karya_mempertahankan_pencatat_awal_relasi_dan_mencatat_pengubahnya(): void
    {
        $this->actingAs($this->admin)->post(route('admin.articles.store'), $this->payload())->assertSessionHasNoErrors();
        $article = Work::query()->firstOrFail();
        $tanggalAwal = DB::table('work_sdgs')->where('sdg_number', 7)->value('updated_date');

        $pengubah = User::create([
            'name' => 'Admin Kedua', 'email' => 'admin2@kampus.ac.id', 'password' => 'rahasia123', 'role' => Role::Admin,
        ]);
        $this->travel(1)->days();
        $this->actingAs($pengubah)->put(route('admin.articles.update', $article->id), $this->payload(['sdg_numbers' => [7, 4]]))
            ->assertSessionHasNoErrors();

        $lama = DB::table('work_sdgs')->where('sdg_number', 7)->first();
        $this->assertSame($this->admin->id, (int) $lama->created_by);
        $this->assertSame($pengubah->id, (int) $lama->updated_by);
        $this->assertNotEquals($tanggalAwal, $lama->updated_date);

        $baru = DB::table('work_sdgs')->where('sdg_number', 4)->first();
        $this->assertSame($pengubah->id, (int) $baru->created_by);

        $penulis = DB::table('work_authors')->where('work_id', $article->id)->first();
        $this->assertSame($this->admin->id, (int) $penulis->created_by);
        $this->assertSame($pengubah->id, (int) $penulis->updated_by);
    }

    public function test_karya_yang_tidak_ada_mengembalikan_404(): void
    {
        $this->actingAs($this->admin)->get('/admin/articles/99999/edit')->assertNotFound();
        $this->actingAs($this->admin)->put('/admin/articles/99999', $this->payload())->assertNotFound();
        $this->actingAs($this->admin)->delete('/admin/articles/99999')->assertNotFound();
    }

    public function test_pencarian_penulis_untuk_form(): void
    {
        Author::create(['name' => 'Andi Wijaya', 'type' => AuthorType::Dosen->value, 'nidn' => '0123456789']);

        $this->actingAs($this->admin)->getJson(route('admin.authors.search', ['q' => 'And']))
            ->assertOk()
            ->assertJsonFragment(['name' => 'Andi Wijaya', 'type' => 'DOSEN'])
            ->assertJsonMissing(['nidn' => '0123456789']);

        $this->actingAs($this->admin)->getJson(route('admin.authors.search', ['q' => 'A']))->assertStatus(422);
    }

    public function test_hki_dan_buku_tidak_bisa_diinput_atau_diubah_lewat_form_admin(): void
    {
        $this->actingAs($this->admin)->post(route('admin.articles.store'), $this->payload(['type' => 'HKI']))
            ->assertSessionHasErrors('type');
        $this->assertSame(0, Work::query()->count());

        $hki = Work::create(['type' => 'HKI', 'year' => 2025, 'title' => 'Hak Cipta Impor', 'external_key' => 'HKI:1']);
        $this->makeArticle('Karya Katalog Admin');

        $this->actingAs($this->admin)->get(route('admin.articles.index'))->assertOk()
            ->assertSee('Karya Katalog Admin')->assertDontSee('Hak Cipta Impor');
        $this->actingAs($this->admin)->get(route('admin.articles.edit', $hki->id))->assertNotFound();
        $this->actingAs($this->admin)->delete(route('admin.articles.destroy', $hki->id))->assertNotFound();
        $this->assertNotNull(Work::query()->find($hki->id));
    }
}
