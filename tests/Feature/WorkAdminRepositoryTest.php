<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\WorkStatus;
use App\Models\Author;
use App\Models\Faculty;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\Work;
use App\Repositories\AuthorRepository;
use App\Repositories\WorkRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Daftar tahun, daftar admin, dan pencarian penulis. */
class WorkAdminRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private WorkRepository $articles;

    private AuthorRepository $authors;

    private User $uploader;

    private Faculty $faculty;

    private StudyProgram $program;

    protected function setUp(): void
    {
        parent::setUp();
        $this->articles = new WorkRepository;
        $this->authors = new AuthorRepository;
        $this->faculty = Faculty::create(['name' => 'Teknik']);
        $this->program = StudyProgram::create(['faculty_id' => $this->faculty->id, 'name' => 'Teknik Informatika']);
        $this->uploader = User::create([
            'name' => 'Admin Uji', 'email' => 'uji@kampus.ac.id', 'password' => 'rahasia123',
            'role' => Role::Admin,
        ]);
    }

    private function makeArticle(int $year, string $title = 'Judul uji'): Work
    {
        return $this->articles->create([
            'title' => $title, 'abstract' => 'Abstrak uji.', 'year' => $year,
            'created_by' => $this->uploader->id,
            'study_program_id' => $this->program->id,
        ]);
    }

    public function test_daftar_tahun_berisi_tahun_karya_terbaru_dulu_tanpa_duplikat(): void
    {
        $this->makeArticle(2025);
        $this->makeArticle(2026);
        $this->makeArticle(2024);
        $this->makeArticle(2026, 'Judul uji lain');

        $this->assertSame([2026, 2025, 2024], $this->articles->getPublishedYears());
    }

    public function test_daftar_admin_memuat_semua_karya_dan_bisa_dicari(): void
    {
        $this->makeArticle(2026, 'Karya pertama');
        $this->makeArticle(2026, 'Karya kedua');

        $this->assertSame(2, $this->articles->paginateForAdmin()->total());
        $this->assertSame(2, $this->articles->paginateForAdmin(WorkStatus::Published)->total());
        $this->assertSame(1, $this->articles->paginateForAdmin(null, 'pertama')->total());
        $this->assertSame(0, $this->articles->paginateForAdmin(null, '%')->total());
    }

    public function test_pencarian_penulis_sebagian_dan_wildcard_dinetralkan(): void
    {
        Author::create(['name' => 'Nadia Putri', 'type' => 'EKSTERNAL']);
        Author::create(['name' => 'Budi Santoso', 'type' => 'EKSTERNAL']);

        $this->assertCount(1, $this->authors->searchByName('nad'));
        $this->assertCount(1, $this->authors->searchByName('SANTOSO'));
        $this->assertCount(0, $this->authors->searchByName('%'));
    }

    public function test_pencarian_penulis_dibatasi_jumlahnya(): void
    {
        foreach (range(1, 15) as $i) {
            Author::create(['name' => "Penulis {$i}", 'type' => 'EKSTERNAL']);
        }

        $this->assertCount(10, $this->authors->searchByName('Penulis'));
        $this->assertCount(3, $this->authors->searchByName('Penulis', 3));
    }
}
