<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AuthorType;
use App\Enums\Role;
use App\Models\Author;
use App\Models\AuthorAlias;
use App\Models\Faculty;
use App\Models\LecturerProfile;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\Work;
use App\Repositories\WorkRepository;
use App\Services\WorkService;
use App\Support\TitleKey;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Aturan integritas yang dijaga langsung oleh database (unique index) dan service pendampingnya. */
class DatabaseIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private WorkRepository $articles;

    private User $admin;

    private Faculty $faculty;

    private StudyProgram $program;

    protected function setUp(): void
    {
        parent::setUp();
        $this->articles = new WorkRepository;
        $this->faculty = Faculty::create(['name' => 'Teknik']);
        $this->program = StudyProgram::create(['faculty_id' => $this->faculty->id, 'name' => 'Teknik Informatika']);
        $this->admin = User::create([
            'name' => 'Admin Uji', 'email' => 'uji@kampus.ac.id', 'password' => 'rahasia123', 'role' => Role::Admin,
        ]);
    }

    /** @param  array<string, mixed>  $extra */
    private function makeArticle(array $extra = []): Work
    {
        return $this->articles->create($extra + [
            'title' => 'Judul uji', 'abstract' => 'Abstrak uji.', 'year' => 2026,
            'created_by' => $this->admin->id,
            'study_program_id' => $this->program->id,
        ]);
    }

    private function makeAuthor(string $name): Author
    {
        return Author::create(['name' => $name, 'type' => AuthorType::Dosen->value]);
    }

    // ---- Kata kunci --------------------------------------------------------------

    public function test_kata_kunci_yang_sama_dalam_satu_karya_ditolak_database(): void
    {
        $article = $this->makeArticle();
        $article->keywords()->create(['keyword' => 'energi']);

        $this->expectException(QueryException::class);
        $article->keywords()->create(['keyword' => 'energi']);
    }

    public function test_kata_kunci_yang_sama_boleh_dipakai_karya_berbeda(): void
    {
        $this->makeArticle(['title' => 'Karya satu', 'keywords' => ['energi']]);
        $this->makeArticle(['title' => 'Karya dua', 'keywords' => ['energi']]);

        $this->assertSame(2, DB::table('work_keywords')->where('keyword', 'energi')->count());
    }

    public function test_repository_membuang_kata_kunci_kembar_tanpa_peduli_huruf_dan_spasi(): void
    {
        $article = $this->makeArticle(['keywords' => ['Energi', 'energi', ' Surya ', 'surya', '']]);

        $this->assertEqualsCanonicalizing(['Energi', 'Surya'], $article->keywords->pluck('keyword')->all());
    }

    // ---- Posisi penulis ----------------------------------------------------------

    public function test_dua_penulis_tidak_boleh_menempati_posisi_yang_sama(): void
    {
        $andi = $this->makeAuthor('Andi Wijaya');
        $budi = $this->makeAuthor('Budi Santoso');
        $article = $this->makeArticle(['authors' => [
            ['author_id' => $andi->id, 'corresponding' => true],
            ['author_id' => $budi->id, 'corresponding' => false],
        ]]);

        $this->expectException(QueryException::class);
        DB::table('work_authors')
            ->where('work_id', $article->id)->where('author_id', $budi->id)
            ->update(['position' => 1]);
    }

    public function test_urutan_penulis_bisa_ditukar_lewat_repository(): void
    {
        $andi = $this->makeAuthor('Andi Wijaya');
        $budi = $this->makeAuthor('Budi Santoso');
        $citra = $this->makeAuthor('Citra Lestari');
        $article = $this->makeArticle(['authors' => [
            ['author_id' => $andi->id, 'corresponding' => true],
            ['author_id' => $budi->id],
            ['author_id' => $citra->id],
        ]]);

        $updated = $this->articles->update($article, ['authors' => [
            ['author_id' => $citra->id],
            ['author_id' => $andi->id, 'corresponding' => true],
            ['author_id' => $budi->id],
        ]]);

        $this->assertEquals([$citra->id, $andi->id, $budi->id], $updated->authors->pluck('id')->all());
        $this->assertEquals([1, 2, 3], $updated->authors->pluck('pivot.position')->all());
    }

    public function test_penulis_yang_dihapus_dari_daftar_tidak_menyisakan_posisi_sementara(): void
    {
        $andi = $this->makeAuthor('Andi Wijaya');
        $budi = $this->makeAuthor('Budi Santoso');
        $article = $this->makeArticle(['authors' => [['author_id' => $andi->id], ['author_id' => $budi->id]]]);

        $this->articles->update($article, ['authors' => [['author_id' => $budi->id]]]);

        $this->assertEquals([1], DB::table('work_authors')->where('work_id', $article->id)->pluck('position')->all());
    }

    // ---- Identitas penulis -------------------------------------------------------

    public function test_nidn_sinta_scopus_id_dan_slug_dosen_unik_bila_terisi(): void
    {
        foreach (['nidn', 'sinta_id', 'scopus_author_id'] as $column) {
            Fixtures::lecturer("Pertama {$column}", "pertama-{$column}", true, null, [$column => '12345']);

            try {
                Fixtures::lecturer("Kedua {$column}", "kedua-{$column}", true, null, [$column => '12345']);
                $this->fail("Kolom {$column} seharusnya menolak nilai ganda.");
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->expectException(QueryException::class);
        Fixtures::lecturer('Slug Kembar', 'pertama-nidn');
    }

    public function test_orcid_penulis_unik_bila_terisi(): void
    {
        Author::create(['name' => 'Pertama', 'type' => 'DOSEN', 'orcid' => '0000-0001']);

        $this->expectException(QueryException::class);
        Author::create(['name' => 'Kedua', 'type' => 'DOSEN', 'orcid' => '0000-0001']);
    }

    public function test_banyak_dosen_boleh_tanpa_nidn(): void
    {
        $a = Fixtures::lecturer('Tanpa NIDN satu', 'satu');
        $b = Fixtures::lecturer('Tanpa NIDN dua', 'dua');
        $a->lecturerProfile->update(['nidn' => null]);
        $b->lecturerProfile->update(['nidn' => null]);

        $this->assertSame(2, LecturerProfile::query()->whereNull('nidn')->count());
    }

    public function test_alias_nama_unik_di_seluruh_tabel(): void
    {
        $a = Author::create(['name' => 'Andi Wijaya', 'type' => 'DOSEN']);
        $b = Author::create(['name' => 'Budi Santoso', 'type' => 'DOSEN']);
        AuthorAlias::create(['author_id' => $a->id, 'alias' => 'A. Wijaya', 'origin' => 'MANUAL']);

        $this->expectException(QueryException::class);
        AuthorAlias::create(['author_id' => $b->id, 'alias' => 'a wijaya', 'origin' => 'MANUAL']);
    }

    public function test_nama_penulis_dan_kunci_namanya_selalu_sejalan(): void
    {
        $author = Author::create(['name' => 'Dr. Andi Wijaya, M.T.', 'type' => 'DOSEN']);
        $this->assertSame('andi wijaya', $author->name_key);

        $author->update(['name' => 'Andi Pratama']);
        $this->assertSame('andi pratama', $author->fresh()->name_key);
    }

    // ---- Duplikat karya ------------------------------------------------------------

    public function test_judul_yang_sama_pada_jenis_dan_tahun_yang_sama_ditolak_database(): void
    {
        $this->makeArticle(['title' => 'Energi Surya di Desa']);

        $this->expectException(QueryException::class);
        // Hanya beda huruf besar/kecil dan tanda baca; lolos dari pengecekan aplikasi pun tetap ditolak database.
        Work::create(['type' => 'RESEARCH', 'year' => 2026, 'title' => 'ENERGI surya, di desa!']);
    }

    public function test_judul_sama_boleh_bila_jenis_atau_tahun_berbeda(): void
    {
        $this->makeArticle(['title' => 'Energi Surya di Desa']);
        $this->makeArticle(['title' => 'Energi Surya di Desa', 'type' => 'PKM']);
        $this->makeArticle(['title' => 'Energi Surya di Desa', 'year' => 2025]);

        $this->assertSame(3, Work::query()->count());
    }

    public function test_kunci_judul_selalu_mengikuti_judul(): void
    {
        $work = $this->makeArticle(['title' => 'Judul Pertama']);
        $before = $work->title_hash;

        $work->update(['title' => 'Judul Kedua']);

        $this->assertNotSame($before, $work->fresh()->title_hash);
        $this->assertSame(TitleKey::hash('judul kedua'), $work->fresh()->title_hash);
    }

    public function test_kunci_eksternal_sinta_unik_bila_terisi(): void
    {
        $this->makeArticle(['title' => 'Satu', 'external_key' => 'PKM-1']);
        $this->makeArticle(['title' => 'Dua']);
        $this->makeArticle(['title' => 'Tiga']);

        $this->expectException(QueryException::class);
        $this->makeArticle(['title' => 'Empat', 'external_key' => 'PKM-1']);
    }

    public function test_hanya_satu_penulis_korespondensi_per_karya(): void
    {
        $andi = $this->makeAuthor('Andi Wijaya');
        $budi = $this->makeAuthor('Budi Santoso');
        $article = $this->makeArticle(['authors' => [
            ['author_id' => $andi->id, 'corresponding' => true],
            ['author_id' => $budi->id, 'corresponding' => false],
        ]]);

        $this->expectException(QueryException::class);
        DB::table('work_authors')->where('work_id', $article->id)->where('author_id', $budi->id)->update(['corresponding' => true]);
    }

    public function test_kolom_khusus_pkm_ditolak_pada_jenis_lain(): void
    {
        foreach (['region' => 'LOKAL', 'partner' => 'Desa Uji', 'relevance_score' => 50, 'roadmap_note' => 'x'] as $column => $value) {
            try {
                Work::create(['type' => 'HKI', 'year' => 2026, 'title' => "HKI {$column}", $column => $value]);
                $this->fail("Kolom {$column} seharusnya ditolak pada karya non-PkM.");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $pkm = Work::create(['type' => 'PKM', 'year' => 2026, 'title' => 'PkM sah', 'region' => 'LOKAL', 'partner' => 'Desa Uji']);
        $this->assertSame('Desa Uji', $pkm->partner);
    }

    public function test_karya_tidak_boleh_menjadi_sumber_riset_bagi_dirinya_sendiri(): void
    {
        $pkm = Work::create(['type' => 'PKM', 'year' => 2026, 'title' => 'PkM sendiri']);

        $this->expectException(\InvalidArgumentException::class);
        $pkm->update(['source_work_id' => $pkm->id]);
    }

    // ---- DOI ---------------------------------------------------------------------

    public function test_doi_yang_sama_ditolak_database(): void
    {
        $this->makeArticle(['title' => 'Karya satu', 'doi' => '10.1234/uji']);

        $this->expectException(QueryException::class);
        $this->makeArticle(['title' => 'Karya dua', 'doi' => '10.1234/uji']);
    }

    public function test_banyak_karya_boleh_tanpa_doi(): void
    {
        $this->makeArticle(['title' => 'Karya satu']);
        $this->makeArticle(['title' => 'Karya dua']);

        $this->assertSame(2, Work::query()->whereNull('doi')->count());
    }

    public function test_service_menolak_doi_yang_sudah_dipakai_tanpa_peduli_huruf_besar_kecil(): void
    {
        $this->makeArticle(['title' => 'Karya satu', 'doi' => '10.1234/Uji']);

        try {
            app(WorkService::class)->create($this->admin, $this->serviceInput(['doi' => '10.1234/uji']));
            $this->fail('DOI ganda seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('doi', $e->errors());
        }

        $this->assertSame(1, Work::query()->count());
    }

    public function test_service_mengizinkan_karya_mempertahankan_doinya_sendiri_saat_diubah(): void
    {
        $penulis = $this->makeAuthor('Andi Wijaya');
        $article = $this->makeArticle(['doi' => '10.1234/uji', 'authors' => [['author_id' => $penulis->id]]]);

        $updated = app(WorkService::class)->update($article, $this->serviceInput([
            'title' => 'Judul diperbarui', 'doi' => '10.1234/uji',
            'authors' => [['author_id' => $penulis->id]],
        ]));

        $this->assertSame('Judul diperbarui', $updated->title);
        $this->assertSame('10.1234/uji', $updated->doi);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function serviceInput(array $extra = []): array
    {
        return $extra + [
            'title' => 'Judul lain', 'year' => 2026, 'type' => 'RESEARCH',
            'study_program_id' => $this->program->id,
            'authors' => [['name' => 'Penulis Baru', 'type' => AuthorType::Eksternal->value]],
        ];
    }
}
