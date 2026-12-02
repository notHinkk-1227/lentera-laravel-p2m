<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Author;
use App\Models\Faculty;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\Work;
use App\Repositories\MaestroRepository;
use App\Repositories\WorkRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Fixtures;
use Tests\TestCase;

class MaestroRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private MaestroRepository $maestro;

    private WorkRepository $articles;

    private Faculty $teknik;

    private Faculty $ekonomi;

    private Author $andi;

    private User $admin;

    private StudyProgram $program;

    protected function setUp(): void
    {
        parent::setUp();
        $this->maestro = new MaestroRepository;
        $this->articles = new WorkRepository;
        $this->teknik = Faculty::create(['name' => 'Teknik']);
        $this->ekonomi = Faculty::create(['name' => 'Ekonomi']);
        $this->program = StudyProgram::create(['faculty_id' => $this->teknik->id, 'name' => 'Teknik Informatika']);

        $this->admin = User::create([
            'name' => 'Admin Uji', 'email' => 'admin@kampus.ac.id', 'password' => 'rahasia123', 'role' => Role::Admin,
        ]);

        $this->andi = $this->makeDosen('Andi Wijaya', 'andi-wijaya', true, $this->teknik);
        $this->makeDosen('Farah Amelia', 'farah-amelia', true, $this->ekonomi);
        $this->makeDosen('Dosen Privat', 'dosen-privat', false, $this->teknik); // tidak publik
    }

    private function makeDosen(string $name, string $slug, bool $public, Faculty $faculty): Author
    {
        return Fixtures::lecturer($name, $slug, $public, $faculty);
    }

    private function makeWork(Author $author, int $downloads = 0): Work
    {
        static $n = 0;
        $article = $this->articles->create([
            'title' => 'Karya '.$author->name.' nomor '.++$n, 'abstract' => 'Abstrak.', 'year' => 2026,
            'created_by' => $this->admin->id, 'study_program_id' => $this->program->id,
            'authors' => [['author_id' => $author->id, 'corresponding' => true]],
        ]);
        Work::query()->whereKey($article->id)->update(['download_count' => $downloads]);

        return $article;
    }

    public function test_direktori_hanya_memuat_profil_publik(): void
    {
        $names = collect($this->maestro->paginatePublic()->items())->pluck('name')->all();

        $this->assertSame(['Andi Wijaya', 'Farah Amelia'], $names);
    }

    public function test_filter_fakultas_dan_pencarian_nama(): void
    {
        $this->assertSame(1, $this->maestro->paginatePublic(null, $this->ekonomi->id)->total());
        $this->assertSame(1, $this->maestro->paginatePublic('andi')->total());
        $this->assertSame(0, $this->maestro->paginatePublic('%')->total());
    }

    public function test_profil_tidak_publik_tidak_bisa_dibuka_lewat_slug(): void
    {
        $this->assertNotNull($this->maestro->findPublicBySlug('andi-wijaya'));
        $this->assertNull($this->maestro->findPublicBySlug('dosen-privat'));
        $this->assertNull($this->maestro->findPublicBySlug('tidak-ada'));
    }

    public function test_statistik_menghitung_karya_terbit_dan_unduhan(): void
    {
        $this->makeWork($this->andi, downloads: 7);
        $this->makeWork($this->andi, downloads: 3);

        $stats = $this->articles->statsByAuthor($this->andi->id);
        $this->assertSame(2, $stats['total']);
        $this->assertSame(10, $stats['opened']);
        $this->assertCount(2, $this->articles->findByAuthor($this->andi->id));

        $row = collect($this->maestro->paginatePublic('andi')->items())->first();
        $this->assertEquals(2, $row->works_count);
    }

    public function test_nidn_tidak_pernah_ikut_ke_data_tampilan(): void
    {
        $author = $this->maestro->findPublicBySlug('andi-wijaya');

        $this->assertArrayNotHasKey('nidn', $author->toArray());
    }

    public function test_hki_dan_buku_dihitung_sebagai_angka_dan_tidak_masuk_daftar_karya(): void
    {
        $this->makeWork($this->andi, downloads: 4);
        $this->articles->saveFromSinta(null, ['external_key' => 'HKI-1', 'type' => 'HKI', 'year' => 2026, 'title' => 'Hak Cipta Uji'], [$this->andi->id]);
        $this->articles->saveFromSinta(null, ['external_key' => 'BUKU-1', 'type' => 'BUKU', 'year' => 2026, 'title' => 'Buku Ajar Uji'], [$this->andi->id]);

        $stats = $this->articles->statsByAuthor($this->andi->id);
        $this->assertSame(1, $stats['counts']['RESEARCH']);
        $this->assertSame(1, $stats['counts']['HKI']);
        $this->assertSame(1, $stats['counts']['BUKU']);
        $this->assertSame(1, $stats['total']);
        $this->assertSame(4, $stats['opened']);
        $this->assertCount(1, $this->articles->findByAuthor($this->andi->id));

        $row = collect($this->maestro->paginatePublic('andi')->items())->first();
        $this->assertEquals(1, $row->works_count);
        $this->assertEquals(1, $row->hki_count);
        $this->assertEquals(1, $row->books_count);
    }
}
