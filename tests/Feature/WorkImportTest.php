<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\WorkSource;
use App\Enums\WorkType;
use App\Models\Author;
use App\Models\Faculty;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\Work;
use App\Repositories\WorkRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\PendingCommand;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Impor karya dari ekspor SINTA: tautan ke dosen dan katalog, aman diulang, dan aturan hapus. */
class WorkImportTest extends TestCase
{
    use RefreshDatabase;

    private Author $andi;

    private Author $citra;

    private User $admin;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();

        $this->andi = Fixtures::lecturer('Andi Wijaya', 'andi-wijaya', true, null, ['sinta_id' => '1001']);
        $this->citra = Fixtures::lecturer('Citra Lestari', 'citra-lestari', true, null, ['sinta_id' => '1002']);
        $this->admin = User::create([
            'name' => 'Admin Uji', 'email' => 'admin@kampus.ac.id', 'password' => 'rahasia123', 'role' => Role::Admin,
        ]);
        $this->file = (string) tempnam(sys_get_temp_dir(), 'karya');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);

        parent::tearDown();
    }

    /** @param  array<string, mixed>  $override */
    private function row(string $key, string $kind, string $title, array $override = []): array
    {
        return array_replace([
            'externalKey' => $key, 'kind' => $kind, 'year' => 2025, 'title' => $title, 'detail' => 'Rincian',
            'roadmap' => null, 'relevanceScore' => null, 'relevanceCategory' => null, 'sintaIds' => ['1001'],
        ], $override);
    }

    /** @param  array<int, array<string, mixed>>  $rows */
    private function writeFile(array $rows): void
    {
        file_put_contents($this->file, json_encode($rows, JSON_THROW_ON_ERROR));
    }

    /** @param  array<string, mixed>  $options */
    private function import(array $options = []): PendingCommand
    {
        return $this->artisan('lentera:import-karya', ['file' => $this->file] + $options);
    }

    private function catalogArticle(string $title, string $type, int $year = 2025): Work
    {
        $faculty = Faculty::firstOrCreate(['name' => 'Teknik']);
        $program = StudyProgram::firstOrCreate(['name' => 'Teknik Informatika'], ['faculty_id' => $faculty->id]);

        return (new WorkRepository)->create([
            'title' => $title, 'year' => $year, 'type' => $type, 'created_by' => $this->admin->id,
            'study_program_id' => $program->id,
            'authors' => [['author_id' => $this->andi->id, 'corresponding' => true]],
        ]);
    }

    public function test_tanpa_apply_tidak_menyimpan_apa_pun(): void
    {
        $this->writeFile([$this->row('HKI-1', 'HKI', 'Hak Cipta Uji')]);

        $this->import()->assertSuccessful()->expectsOutputToContain('Tidak ada yang disimpan');

        $this->assertSame(0, Work::query()->count());
    }

    public function test_karya_disimpan_dan_ditaut_ke_semua_dosen(): void
    {
        $this->writeFile([$this->row('BUKU-1', 'BUKU', 'Buku Ajar Uji', ['sintaIds' => ['1001', '1002']])]);

        $this->import(['--apply' => true])->assertSuccessful();

        $work = Work::query()->firstOrFail();
        $this->assertSame(WorkType::Buku, $work->type);
        $this->assertSame(WorkSource::Sinta, $work->source);
        $this->assertSame('Rincian', $work->detail);
        $this->assertEqualsCanonicalizing([$this->andi->id, $this->citra->id], $work->authors->pluck('id')->all());
        $this->assertSame(1, $this->citra->works()->count());
    }

    public function test_impor_ulang_memperbarui_isi_dan_dosen_tanpa_menggandakan(): void
    {
        $this->writeFile([$this->row('PKM-1', 'PKM', 'Judul Lama', ['sintaIds' => ['1001', '1002']])]);
        $this->import(['--apply' => true])->assertSuccessful();

        $this->writeFile([$this->row('PKM-1', 'PKM', 'Judul Baru', ['sintaIds' => ['1002']])]);
        $this->import(['--apply' => true])->assertSuccessful();

        $work = Work::query()->sole();
        $this->assertSame('Judul Baru', $work->title);
        $this->assertSame([$this->citra->id], $work->authors->pluck('id')->all());
    }

    public function test_karya_dengan_jenis_tahun_dan_judul_sama_disatukan_dengan_yang_sudah_ada(): void
    {
        $article = $this->catalogArticle('Pelatihan Literasi Digital', 'PKM');
        $this->writeFile([
            $this->row('PKM-1', 'PKM', 'PELATIHAN  literasi digital!', ['sintaIds' => ['1001', '1002']]),
            $this->row('PKM-2', 'PKM', 'Pelatihan Literasi Digital', ['year' => 2024]),
            $this->row('RISET-1', 'RISET', 'Pelatihan Literasi Digital'),
            $this->row('HKI-1', 'HKI', 'Pelatihan Literasi Digital'),
        ]);

        $this->import(['--apply' => true])->assertSuccessful();

        // Hanya baris pertama yang identik; sisanya karya terpisah karena tahun atau jenisnya berbeda.
        $this->assertSame(4, Work::query()->count());
        $linked = Work::query()->findOrFail($article->id);
        $this->assertSame('PKM-1', $linked->external_key);
        $this->assertSame('Rincian', $linked->detail);
        $this->assertSame(WorkSource::Manual, $linked->source, 'asal karya tidak berubah');
        $this->assertSame([$this->andi->id, $this->citra->id], $linked->authors->pluck('id')->all(), 'dosen baru ditambahkan di akhir');
        $this->assertSame(WorkType::Research, Work::query()->where('external_key', 'RISET-1')->sole()->type);
    }

    public function test_impor_ulang_tidak_menggandakan_karya_yang_sudah_disatukan(): void
    {
        $this->catalogArticle('Karya Tertaut', 'PKM');
        $this->writeFile([$this->row('PKM-1', 'PKM', 'Karya Tertaut')]);

        $this->import(['--apply' => true])->assertSuccessful();
        $this->import(['--apply' => true])->assertSuccessful();

        $this->assertSame(1, Work::query()->count());
    }

    public function test_baris_bermasalah_dilewati_dan_yang_lain_tetap_masuk(): void
    {
        $this->writeFile([
            $this->row('OK-1', 'BUKU', 'Buku Sah'),
            $this->row('X-1', 'JURNAL', 'Jenis Tidak Dikenal'),
            $this->row('X-2', 'BUKU', 'Dosen Tidak Dikenal', ['sintaIds' => ['9999']]),
            $this->row('X-3', 'BUKU', str_repeat('a', 501)),
            $this->row('ok-1', 'BUKU', 'Kunci Ganda Beda Huruf'),
        ]);

        $this->import(['--apply' => true])->assertSuccessful()->expectsOutputToContain('Jenis karya "JURNAL" tidak dikenal.');

        $this->assertSame(['OK-1'], Work::query()->pluck('external_key')->all());
    }

    public function test_karya_yang_hilang_dari_file_tidak_dihapus(): void
    {
        $this->writeFile([$this->row('BUKU-1', 'BUKU', 'Buku Satu'), $this->row('BUKU-2', 'BUKU', 'Buku Dua')]);
        $this->import(['--apply' => true])->assertSuccessful();

        $this->writeFile([$this->row('BUKU-1', 'BUKU', 'Buku Satu')]);
        $this->import(['--apply' => true])->assertSuccessful();

        $this->assertSame(2, Work::query()->count());
    }

    public function test_file_tidak_valid_ditolak(): void
    {
        file_put_contents($this->file, 'bukan json');
        $this->import(['--apply' => true])->assertFailed();

        $this->writeFile([['title' => 'Tanpa Kunci']]);
        $this->import(['--apply' => true])->assertFailed();

        $this->assertSame(0, Work::query()->count());
    }

    public function test_dosen_yang_punya_karya_sinta_tidak_bisa_dihapus(): void
    {
        $this->writeFile([$this->row('BUKU-1', 'BUKU', 'Buku Satu', ['sintaIds' => ['1002']])]);
        $this->import(['--apply' => true])->assertSuccessful();

        $this->actingAs($this->admin)->delete(route('admin.authors.destroy', $this->citra->id))
            ->assertRedirect(route('admin.authors.index'))->assertSessionHas('error');

        $this->assertNotNull($this->citra->fresh());
    }
}
