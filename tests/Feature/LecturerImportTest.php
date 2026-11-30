<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AuthorType;
use App\Models\Author;
use App\Models\Faculty;
use App\Models\LecturerProfile;
use App\Models\StudyProgram;
use Database\Seeders\StudyProgramAliasSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\PendingCommand;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Impor dosen dari ekspor SINTA: pencocokan ke penulis yang ada, aman diulang, dan tanpa NIDN. */
class LecturerImportTest extends TestCase
{
    use RefreshDatabase;

    private Faculty $teknik;

    private StudyProgram $informatika;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();

        $this->teknik = Faculty::create(['name' => 'Teknik']);
        $this->informatika = StudyProgram::create(['faculty_id' => $this->teknik->id, 'name' => 'Teknik Informatika']);
        // Nama prodi SINTA ("S1 Teknik Informatika") dikenali lewat tabel alias, bukan daftar di dalam kode.
        $this->seed(StudyProgramAliasSeeder::class);
        $this->file = (string) tempnam(sys_get_temp_dir(), 'dosen');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);

        parent::tearDown();
    }

    /** @param  array<string, mixed>  $override */
    private function row(string $sintaId, string $name, array $override = []): array
    {
        return array_replace([
            'sintaId' => $sintaId, 'slug' => str_replace(' ', '-', strtolower($name)), 'name' => $name,
            'titleFront' => null, 'titleBack' => null, 'nidn' => '9999999999', 'studyProgram' => 'S1 Teknik Informatika',
            'education' => 'S2', 'academicRank' => 'Lektor', 'isActive' => true, 'isVerified' => true,
            'sintaScoreOverall' => 120.5, 'sintaScore3Yr' => 40, 'scopusDocs' => 3, 'scopusCitations' => 7, 'scopusHIndex' => 2,
            'gsDocs' => 11, 'gsCitations' => 22, 'gsHIndex' => 5, 'garudaDocs' => 4, 'photoUrl' => null,
        ], $override);
    }

    /** @param  array<int, array<string, mixed>>  $rows */
    private function writeFile(array $rows): void
    {
        file_put_contents($this->file, json_encode($rows, JSON_THROW_ON_ERROR));
    }

    private function profile(string $sintaId): LecturerProfile
    {
        return LecturerProfile::query()->where('sinta_id', $sintaId)->firstOrFail();
    }

    private function dosen(string $name): Author
    {
        return Author::create(['name' => $name, 'type' => AuthorType::Dosen->value]);
    }

    /** @param  array<string, mixed>  $options */
    private function import(array $options = []): PendingCommand
    {
        return $this->artisan('lentera:import-dosen', ['file' => $this->file] + $options);
    }

    public function test_tanpa_apply_tidak_menyimpan_apa_pun(): void
    {
        $author = $this->dosen('Dr. Andi Wijaya, M.T.');
        $this->writeFile([$this->row('1001', 'Andi Wijaya'), $this->row('1002', 'Citra Lestari')]);

        $this->import()->assertSuccessful()->expectsOutputToContain('Tidak ada yang disimpan');

        $this->assertSame(1, Author::query()->count());
        $this->assertSame('Dr. Andi Wijaya, M.T.', $author->fresh()->name);
        $this->assertNull($author->fresh()->lecturerProfile);
    }

    public function test_dosen_bergelar_ditaut_ke_penulis_yang_sama_dengan_nama_dan_gelar_dipisah(): void
    {
        $author = $this->dosen('Dr. Andi Wijaya, M.T.');
        $this->writeFile([$this->row('1001', 'Andi Wijaya', ['titleFront' => 'Dr.', 'titleBack' => 'M.T.'])]);

        $this->import(['--apply' => true])->assertSuccessful();

        $this->assertSame(1, Author::query()->count());
        $fresh = $author->fresh()->load('lecturerProfile');
        $profile = $fresh->lecturerProfile;
        $this->assertSame('1001', $profile->sinta_id);
        $this->assertSame('Andi Wijaya', $fresh->name);
        $this->assertSame('Dr. Andi Wijaya, M.T.', $fresh->full_name);
        $this->assertSame('andi-wijaya', $profile->slug);
        $this->assertSame($this->informatika->id, $profile->study_program_id);
        $this->assertSame($this->teknik->id, $profile->faculty->id);
        $this->assertTrue($profile->is_public);
        $this->assertSame(120.5, $profile->sinta_score_overall);
        $this->assertSame(2, $profile->scopus_h_index);
    }

    public function test_nidn_tidak_pernah_diimpor(): void
    {
        $linked = $this->dosen('Andi Wijaya, M.T.');
        $this->writeFile([$this->row('1001', 'Andi Wijaya'), $this->row('1002', 'Citra Lestari')]);

        $this->import(['--apply' => true])->assertSuccessful();

        $this->assertNull($linked->fresh()->lecturerProfile->nidn);
        $this->assertNull($this->profile('1002')->nidn);
    }

    public function test_dosen_yang_belum_ada_dibuat_dan_yang_nonaktif_tidak_publik(): void
    {
        $this->writeFile([$this->row('1002', 'Citra Lestari'), $this->row('1003', 'Eko Prasetyo', ['isActive' => false])]);

        $this->import(['--apply' => true])->assertSuccessful();

        $citra = $this->profile('1002');
        $this->assertSame(AuthorType::Dosen, $citra->author->type);
        $this->assertTrue($citra->is_public);
        $this->assertNotNull($citra->metrics_synced_at);
        $this->assertFalse($this->profile('1003')->is_public);
    }

    public function test_impor_ulang_memperbarui_menurut_sinta_id_tanpa_menggandakan(): void
    {
        $this->writeFile([$this->row('1002', 'Citra Lestari')]);
        $this->import(['--apply' => true])->assertSuccessful();

        $this->writeFile([$this->row('1002', 'Citra Lestari Putri', ['slug' => 'citra-lestari-putri', 'scopusHIndex' => 9])]);
        $this->import(['--apply' => true])->assertSuccessful();

        $this->assertSame(1, Author::query()->count());
        $fresh = $this->profile('1002');
        $this->assertSame('Citra Lestari Putri', $fresh->author->name);
        $this->assertSame(9, $fresh->scopus_h_index);
    }

    public function test_profil_yang_disembunyikan_admin_tetap_tersembunyi_tetapi_dosen_nonaktif_selalu_disembunyikan(): void
    {
        $this->writeFile([$this->row('1002', 'Citra Lestari'), $this->row('1003', 'Eko Prasetyo')]);
        $this->import(['--apply' => true])->assertSuccessful();
        $this->profile('1002')->update(['is_public' => false]);

        $this->writeFile([$this->row('1002', 'Citra Lestari'), $this->row('1003', 'Eko Prasetyo', ['isActive' => false])]);
        $this->import(['--apply' => true])->assertSuccessful();

        $this->assertFalse($this->profile('1002')->is_public);
        $this->assertFalse($this->profile('1003')->is_public);
    }

    public function test_nama_yang_hanya_mirip_tidak_digabung_sampai_dikonfirmasi(): void
    {
        $mirip = $this->dosen('Budi Santosa, S.T.');
        $this->writeFile([$this->row('1004', 'Budi Santoso')]);

        $this->import(['--apply' => true])->assertSuccessful()->expectsOutputToContain('Budi Santosa, S.T.');

        $this->assertSame(1, Author::query()->count());
        $this->assertNull($mirip->fresh()->lecturerProfile);

        $this->import(['--apply' => true, '--link' => ['1004='.$mirip->id]])->assertSuccessful();

        $this->assertSame(1, Author::query()->count());
        $this->assertSame('1004', $mirip->fresh()->lecturerProfile->sinta_id);
        $this->assertSame('Budi Santoso', $mirip->fresh()->name);
    }

    public function test_nama_ambigu_dilewati_dan_dilaporkan(): void
    {
        $pertama = $this->dosen('Dr. Dewi Anggraini');
        $kedua = $this->dosen('Dewi Anggraini, M.M.');
        $this->writeFile([$this->row('1005', 'Dewi Anggraini')]);

        $this->import(['--apply' => true])->assertSuccessful()->expectsOutputToContain('Dewi Anggraini');

        $this->assertSame(2, Author::query()->count());
        $this->assertNull($pertama->fresh()->lecturerProfile);
        $this->assertNull($kedua->fresh()->lecturerProfile);
    }

    public function test_slug_yang_dipakai_penulis_lain_dilewati(): void
    {
        Fixtures::lecturer('Orang Lain', 'citra-lestari');
        $this->writeFile([$this->row('1002', 'Citra Lestari')]);

        $this->import(['--apply' => true])->assertSuccessful();

        $this->assertNull(LecturerProfile::query()->where('sinta_id', '1002')->first());
    }

    public function test_link_ke_penulis_yang_tidak_ada_atau_bukan_dosen_dilewati(): void
    {
        $mahasiswa = Author::create(['name' => 'Budi Santosa', 'type' => AuthorType::Mahasiswa->value]);
        $this->writeFile([$this->row('1004', 'Budi Santoso'), $this->row('1006', 'Fajar Nugraha')]);

        $this->import(['--apply' => true, '--link' => ['1004='.$mahasiswa->id, '1006=99999']])->assertSuccessful();

        $this->assertNull($mahasiswa->fresh()->lecturerProfile);
        $this->assertSame(1, Author::query()->count());
    }

    public function test_prodi_yang_belum_dipetakan_dikosongkan_dan_dilaporkan(): void
    {
        $this->writeFile([$this->row('1002', 'Citra Lestari', ['studyProgram' => 'D3 Manajemen'])]);

        $this->import(['--apply' => true])->assertSuccessful()->expectsOutputToContain('D3 Manajemen');

        $this->assertNull($this->profile('1002')->study_program_id);
    }

    public function test_file_tidak_valid_ditolak_tanpa_menyimpan(): void
    {
        file_put_contents($this->file, 'bukan json');
        $this->import(['--apply' => true])->assertFailed();

        $this->writeFile([['name' => 'Tanpa Sinta']]);
        $this->import(['--apply' => true])->assertFailed();

        $this->artisan('lentera:import-dosen', ['file' => $this->file.'-hilang'])->assertFailed();

        $this->assertSame(0, Author::query()->count());
    }

    public function test_format_link_yang_salah_ditolak(): void
    {
        $this->writeFile([$this->row('1002', 'Citra Lestari')]);

        $this->import(['--apply' => true, '--link' => ['1002']])->assertFailed();

        $this->assertSame(0, Author::query()->count());
    }
}
