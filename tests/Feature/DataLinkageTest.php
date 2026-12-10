<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Author;
use App\Models\Faculty;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\Work;
use App\Repositories\AuthorRepository;
use App\Services\WorkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Tests\Support\Fixtures;
use Tests\TestCase;

/**
 * Masalah yang ditemukan saat demo: karya ada, tetapi tidak muncul di halaman dosennya karena nama
 * penulis di karya tidak persis sama dengan nama dosen, sehingga dibuatkan "penulis hantu".
 */
class DataLinkageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private StudyProgram $program;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['name' => 'Admin', 'email' => 'a@kampus.ac.id', 'password' => 'rahasia123', 'role' => Role::Admin]);
        $this->program = Fixtures::program(Faculty::create(['name' => 'Teknik']));
        $this->app->singleton(WorkService::class);
    }

    /** @param  array<string, mixed>  $author */
    private function createWork(string $title, array $author): Work
    {
        return app(WorkService::class)->create($this->admin, [
            'title' => $title, 'year' => 2026, 'type' => 'RESEARCH', 'study_program_id' => $this->program->id,
            'authors' => [$author + ['type' => 'DOSEN']], 'corresponding' => 0,
        ]);
    }

    public function test_karya_dengan_ejaan_nama_dosen_berbeda_tetap_tampil_di_halaman_dosen(): void
    {
        $andi = Fixtures::lecturer('Andi Pratama Wijaya', 'andi-pratama-wijaya');

        foreach (['Wijaya Andi Pratama', 'A. P. Wijaya', 'Dr. Andi Pratama Wijaya, M.T.'] as $i => $variant) {
            $this->createWork("Karya nomor {$i}", ['name' => $variant]);
        }

        $this->assertSame(1, Author::query()->count(), 'tidak boleh ada penulis hantu');
        $this->assertSame(3, $andi->works()->count());
        $this->get(route('maestro.show', 'andi-pratama-wijaya'))->assertOk()
            ->assertSee('Karya nomor 0')->assertSee('Karya nomor 1')->assertSee('Karya nomor 2');
    }

    public function test_nama_ambigu_ditolak_alih_alih_membuat_penulis_hantu(): void
    {
        Fixtures::lecturer('Andi Pratama Wijaya', 'andi-pratama');
        Fixtures::lecturer('Andi Saputra Wijaya', 'andi-saputra');

        try {
            $this->createWork('Karya ambigu', ['name' => 'Andi Wijaya']);
            $this->fail('Nama ambigu seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('authors', $e->errors());
        }

        $this->assertSame(0, Work::query()->count());
        $this->assertSame(2, Author::query()->count());
    }

    public function test_peringatan_dilaporkan_untuk_penyatuan_otomatis_dan_dosen_yang_belum_terdata(): void
    {
        Fixtures::lecturer('Andi Pratama Wijaya', 'andi-pratama-wijaya');
        $service = app(WorkService::class);

        $this->createWork('Karya satu', ['name' => 'Wijaya Andi Pratama']);
        $this->assertSame(['Penulis "Wijaya Andi Pratama" disatukan dengan dosen "Andi Pratama Wijaya".'], $service->pullWarnings());

        $this->createWork('Karya dua', ['name' => 'Dosen Belum Terdata']);
        $this->assertSame(['Dosen "Dosen Belum Terdata" belum ada di data dosen; dibuat sebagai penulis baru.'], $service->pullWarnings());
    }

    public function test_penggabungan_memindahkan_karya_dan_nama_lama_menjadi_alias(): void
    {
        $dosen = Fixtures::lecturer('Andi Pratama Wijaya', 'andi-pratama-wijaya');
        $hantu = Author::create(['name' => 'Andi P Wijaya Hantu', 'type' => 'DOSEN']);
        $work = $this->createWork('Karya hantu', ['author_id' => $hantu->id]);

        app(AuthorRepository::class)->merge($hantu, $dosen);

        $this->assertNull(Author::query()->find($hantu->id));
        $this->assertSame([$dosen->id], $work->fresh()->authors->pluck('id')->all());
        $this->assertTrue($dosen->aliases()->where('alias', 'Andi P Wijaya Hantu')->exists());
        $this->get(route('maestro.show', 'andi-pratama-wijaya'))->assertOk()->assertSee('Karya hantu');
    }

    public function test_penggabungan_dua_dosen_berprofil_ditolak(): void
    {
        $a = Fixtures::lecturer('Andi Wijaya', 'andi');
        $b = Fixtures::lecturer('Budi Santoso', 'budi');

        $this->expectException(InvalidArgumentException::class);
        app(AuthorRepository::class)->merge($a, $b);
    }

    public function test_audit_menemukan_penulis_hantu_dan_perbaiki_menggabungkannya(): void
    {
        $dosen = Fixtures::lecturer('Andi Pratama Wijaya', 'andi-pratama-wijaya');
        $hantu = Author::create(['name' => 'Wijaya Andi Pratama', 'type' => 'DOSEN']);
        $work = $this->createWork('Karya hantu', ['author_id' => $hantu->id]);

        $this->artisan('lentera:audit-data')->assertSuccessful()
            ->expectsOutputToContain('belum punya profil dosen');
        $this->assertNotNull(Author::query()->find($hantu->id));

        $this->artisan('lentera:audit-data', ['--perbaiki' => true])->assertSuccessful()->expectsOutputToContain('digabung');

        $this->assertNull(Author::query()->find($hantu->id));
        $this->assertSame([$dosen->id], $work->fresh()->authors->pluck('id')->all());
    }

    public function test_perintah_gabung_penulis(): void
    {
        $dosen = Fixtures::lecturer('Andi Wijaya', 'andi');
        $ganda = Author::create(['name' => 'Andi W.', 'type' => 'DOSEN']);

        $this->artisan('lentera:gabung-penulis', ['dari' => $ganda->id, 'ke' => $dosen->id])->assertSuccessful();
        $this->artisan('lentera:gabung-penulis', ['dari' => 99999, 'ke' => $dosen->id])->assertFailed();

        $this->assertSame(1, Author::query()->count());
    }
}
