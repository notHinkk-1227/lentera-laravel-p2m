<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Faculty;
use App\Models\StudyProgram;
use App\Repositories\FacultyRepository;
use App\Repositories\StudyProgramRepository;
use Database\Seeders\FacultySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudyProgramTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_mengisi_fakultas_dan_prodi_asli_dan_aman_diulang(): void
    {
        $this->seed(FacultySeeder::class);
        $this->seed(FacultySeeder::class);

        $this->assertSame(6, Faculty::query()->count());
        $this->assertSame(25, StudyProgram::query()->count());
        $this->assertSame('FEB', Faculty::query()->where('name', 'Ekonomi dan Bisnis')->value('code'));

        $program = (new StudyProgramRepository)->findByName('manajemen s1');
        $this->assertSame('Ekonomi dan Bisnis', $program->faculty->name);
        $this->assertSame(
            'Sekolah Pascasarjana',
            (new StudyProgramRepository)->findByName('Doktor Ilmu Manajemen')->faculty->name,
        );
    }

    public function test_daftar_prodi_diurutkan_menurut_fakultas_lalu_nama(): void
    {
        $this->seed(FacultySeeder::class);

        $names = (new StudyProgramRepository)->getAll()->map(fn ($p) => $p->faculty->name.' / '.$p->name)->all();

        $sorted = $names;
        sort($sorted, SORT_STRING | SORT_FLAG_CASE);
        $this->assertSame(25, count($names));
        $this->assertSame('Desain Komunikasi Visual / Desain Grafis', $names[0]);
        $this->assertSame($sorted, $names);
    }

    public function test_prodi_per_fakultas_dan_pemakaian(): void
    {
        $this->seed(FacultySeeder::class);
        $teknik = Faculty::query()->where('name', 'Teknik')->firstOrFail();
        $repo = new StudyProgramRepository;

        $this->assertCount(6, $repo->getByFaculty($teknik->id));
        $this->assertSame(0, $repo->usageCount($repo->findByName('Teknik Sipil')->id));
        $this->assertSame(6 + 0 + 0, (new FacultyRepository)->usageCount($teknik->id));

        $baru = $repo->create($teknik->id, '  Teknik Kimia ');
        $this->assertSame('Teknik Kimia', $baru->name);
        $repo->delete($baru->id);
        $this->assertNull($repo->findByName('Teknik Kimia'));
    }
}
