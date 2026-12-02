<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\WorkStatus;
use App\Models\Faculty;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\Work;
use App\Repositories\WorkRepository;
use Database\Seeders\SdgSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Jalankan terhadap SQL Server (DB_CONNECTION=sqlsrv di phpunit.xml / .env.testing),
 * bukan hanya SQLite, karena perilaku NULL pada unique index dan collation berbeda.
 */
class WorkRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private WorkRepository $repo;

    private User $uploader;

    private Faculty $faculty;

    private StudyProgram $program;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SdgSeeder::class);
        $this->repo = new WorkRepository;
        $this->faculty = Faculty::create(['name' => 'Teknik']);
        $this->program = StudyProgram::create(['faculty_id' => $this->faculty->id, 'name' => 'Teknik Informatika']);
        $this->uploader = User::create([
            'name' => 'Admin Uji', 'email' => 'uji@kampus.ac.id', 'password' => 'rahasia123',
            'role' => Role::Admin,
        ]);
    }

    private function makeArticle(array $override = []): Work
    {
        return $this->repo->create(array_merge([
            'title' => 'Judul karya uji',
            'abstract' => 'Abstrak karya uji yang cukup panjang.',
            'year' => 2026,
            'created_by' => $this->uploader->id,
            'faculty_id' => $this->faculty->id,
            'study_program_id' => $this->program->id,
            'keywords' => ['energi', 'surya'],
            'sdg_numbers' => [7, 13],
        ], $override));
    }

    public function test_karya_baru_langsung_terbit_dan_tampil_publik(): void
    {
        $article = $this->makeArticle();

        $this->assertSame(WorkStatus::Published, $article->status);
        $this->assertNotNull($article->published_at);
        $this->assertSame(1, $this->repo->countPublished());
        $this->assertNotNull($this->repo->findPublishedById($article->id));
        $this->assertCount(1, $this->repo->findPublished()->items());
    }

    public function test_ubah_karya_tidak_mengubah_waktu_terbit(): void
    {
        $article = $this->makeArticle();
        $publishedAt = $article->published_at;

        $this->repo->update($article, ['title' => 'Judul baru', 'published_at' => now()->subYear()]);

        $this->assertSame('Judul baru', $article->refresh()->title);
        $this->assertEquals($publishedAt, $article->published_at);
    }

    public function test_hitung_karya_terbit_per_jenis(): void
    {
        $this->makeArticle();
        $this->makeArticle(['title' => 'Riset lain']);
        $this->makeArticle(['title' => 'Karya PkM', 'type' => 'PKM']);

        $this->assertEquals(['RESEARCH' => 2, 'PKM' => 1], $this->repo->countPublishedByType());
    }

    public function test_pencarian_sebagian_tanpa_peka_huruf_dan_wildcard_dinetralkan(): void
    {
        $a = $this->makeArticle(['title' => 'Panel Surya Hemat Energi']);

        $this->assertCount(1, $this->repo->findPublished(['query' => 'hemat'])->items());
        $this->assertCount(1, $this->repo->findPublished(['query' => 'SURYA'])->items());
        $this->assertCount(0, $this->repo->findPublished(['query' => '%'])->items());
    }

    public function test_filter_sdg_dan_kombinasi(): void
    {
        $a = $this->makeArticle(['sdg_numbers' => [7]]);
        $b = $this->makeArticle(['title' => 'Karya lain', 'sdg_numbers' => [4]]);

        $this->assertCount(1, $this->repo->findPublished(['sdg' => 7])->items());
        $this->assertCount(0, $this->repo->findPublished(['sdg' => 7, 'year' => 1999])->items());
    }

    public function test_kata_kunci_unik_dan_unduhan_bertambah(): void
    {
        $article = $this->makeArticle(['keywords' => ['energi', 'energi', ' surya ']]);

        $this->assertSame(2, $article->keywords()->count());

        $this->repo->incrementDownloadCount($article->id);
        $this->repo->incrementDownloadCount($article->id);
        $this->assertSame(2, $article->refresh()->download_count);
    }

    public function test_kolom_audit_terisi(): void
    {
        $article = $this->makeArticle();

        $this->assertNotNull($article->created_date);
        $this->assertNotNull($article->updated_date);
    }

    public function test_filter_prodi_dan_field_baru_tersimpan(): void
    {
        $lain = StudyProgram::create(['faculty_id' => $this->faculty->id, 'name' => 'Teknik Sipil']);
        $this->makeArticle(['title' => 'Karya A', 'venue' => 'Jurnal A', 'venue_classification' => 'Jurnal Internasional']);
        $this->makeArticle(['title' => 'Karya B', 'study_program_id' => $lain->id, 'abstract' => null]);

        $hasil = $this->repo->findPublished(['study_program_id' => $lain->id]);

        $this->assertSame(['Karya B'], collect($hasil->items())->pluck('title')->all());
        $this->assertNull($hasil->items()[0]->abstract);
        $a = $this->repo->findPublished(['study_program_id' => $this->program->id])->items()[0];
        $this->assertSame('Jurnal A', $a->venue);
        $this->assertSame('Jurnal Internasional', $a->venue_classification);
        $this->assertSame('Teknik Informatika', $a->studyProgram->name);
    }

    public function test_hki_dan_buku_tidak_masuk_katalog_tetapi_tetap_dihitung_per_jenis(): void
    {
        $article = $this->makeArticle();
        $hki = Work::create(['type' => 'HKI', 'year' => 2020, 'title' => 'Hak Cipta Uji', 'external_key' => 'HKI:1']);
        Work::create(['type' => 'BUKU', 'year' => 2019, 'title' => 'Buku Ajar Uji', 'external_key' => 'BUKU:1', 'download_url' => 'https://contoh.ac.id/buku']);

        $this->assertSame(1, $this->repo->countPublished());
        $this->assertEquals(['RESEARCH' => 1, 'HKI' => 1, 'BUKU' => 1], $this->repo->countPublishedByType());
        $this->assertNotNull($this->repo->findPublishedById($article->id));
        $this->assertNull($this->repo->findPublishedById($hki->id));
        $this->assertNull($this->repo->findDownloadInfo($hki->id));
        $this->assertCount(1, $this->repo->findPublished()->items());
        $this->assertCount(1, $this->repo->latestPublished(10));
        $this->assertCount(1, $this->repo->mostDownloaded(10));
        $this->assertSame([2026], $this->repo->getPublishedYears());
    }
}
