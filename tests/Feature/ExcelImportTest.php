<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Region;
use App\Enums\Role;
use App\Models\Author;
use App\Models\User;
use App\Models\Work;
use App\Services\WorkExcelImportService;
use App\Support\ImportReport;
use App\Support\SpreadsheetReader;
use Database\Seeders\FacultySeeder;
use Database\Seeders\RoadmapSeeder;
use Database\Seeders\SdgSeeder;
use Exception;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** Impor massal Excel/CSV: pembaca file, service impor, dan alur pratinjau lalu konfirmasi. */
class ExcelImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->seed([FacultySeeder::class, SdgSeeder::class, RoadmapSeeder::class]);
        $this->admin = User::create([
            'name' => 'Admin Uji', 'email' => 'admin@kampus.ac.id', 'password' => 'rahasia123', 'role' => Role::Admin,
        ]);
    }

    private function fixture(string $name): string
    {
        return base_path('tests/fixtures/'.$name);
    }

    private function upload(string $fixture, string $asName = 'karya.xlsx'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($asName, (string) file_get_contents($this->fixture($fixture)));
    }

    // ---- Pembaca file ---------------------------------------------------------------

    public function test_pembaca_membaca_xlsx_dan_melewati_baris_contoh(): void
    {
        $sheet = (new SpreadsheetReader)->read($this->fixture('import-contoh.xlsx'), 'xlsx');

        $this->assertContains('judul', $sheet['header']);
        $this->assertContains('bidang_fokus_pkm', $sheet['header']);
        $this->assertCount(8, $sheet['rows']);
        $this->assertSame([3, 4, 5, 6, 7, 8, 9, 10], array_column($sheet['rows'], 'row'));

        $first = $sheet['rows'][0]['data'];
        $this->assertSame('Penelitian Energi Surya Rumah Tangga', $first['judul']);
        $this->assertSame('2025', $first['tahun']);   // sel angka dibaca sebagai teks bulat
        $this->assertSame('7; 13', $first['sdg']);
        $this->assertNull($first['doi']);             // sel kosong menjadi null
        $this->assertSame('8', $sheet['rows'][1]['data']['sdg']);
    }

    public function test_pembaca_membaca_csv_dengan_pemisah_titik_koma_dan_bom(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, "\xEF\xBB\xBFjudul;tahun;Jenis\nKarya satu;2025;PKM\n;;\nKarya \"dua\";2024;RESEARCH\n");

        $sheet = (new SpreadsheetReader)->read($path, 'csv');
        unlink($path);

        $this->assertSame(['judul', 'tahun', 'jenis'], $sheet['header']);
        $this->assertCount(2, $sheet['rows']);
        $this->assertSame('PKM', $sheet['rows'][0]['data']['jenis']);
        $this->assertSame('Karya "dua"', $sheet['rows'][1]['data']['judul']);
    }

    public function test_pembaca_menolak_file_rusak_dan_sheet_salah(): void
    {
        $rusak = tempnam(sys_get_temp_dir(), 'xls');
        file_put_contents($rusak, 'ini bukan file zip');

        try {
            (new SpreadsheetReader)->read($rusak, 'xlsx');
            $this->fail('File rusak seharusnya ditolak.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('tidak bisa dibuka', $e->getMessage());
        } finally {
            unlink($rusak);
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Sheet "Karya" tidak ditemukan');
        (new SpreadsheetReader)->read($this->fixture('import-sheet-salah.xlsx'), 'xlsx');
    }

    // ---- Service impor --------------------------------------------------------------

    public function test_pratinjau_menghitung_hasil_tanpa_menyimpan_apa_pun(): void
    {
        $report = app(WorkExcelImportService::class)->run($this->admin, $this->fixture('import-contoh.xlsx'), 'xlsx', true);

        $this->assertSame(8, $report->total());
        $this->assertSame(3, $report->ok());
        $this->assertSame(1, $report->duplicates());
        $this->assertSame(4, $report->errors());
        $this->assertSame(0, Work::query()->count());
        $this->assertSame(0, Author::query()->count());
    }

    public function test_impor_menyimpan_baris_valid_dan_melaporkan_sisanya(): void
    {
        $report = app(WorkExcelImportService::class)->run($this->admin, $this->fixture('import-contoh.xlsx'), 'xlsx', false);

        $byRow = [];
        foreach ($report->items as $item) {
            $byRow[$item['row']] = $item;
        }
        $this->assertSame(ImportReport::OK, $byRow[3]['status']);
        $this->assertSame(ImportReport::OK, $byRow[4]['status']);
        $this->assertSame(ImportReport::ERROR, $byRow[5]['status']);
        $this->assertStringContainsString('Fakultas Hantu', $byRow[5]['messages'][0]);
        $this->assertSame(ImportReport::ERROR, $byRow[6]['status']);
        $this->assertStringContainsString('tidak sesuai dengan fakultas', implode(' ', $byRow[6]['messages']));
        $this->assertSame(ImportReport::DUPLICATE, $byRow[7]['status']);
        $this->assertSame(ImportReport::ERROR, $byRow[8]['status']);
        $this->assertSame(ImportReport::OK, $byRow[9]['status']);
        $this->assertSame(ImportReport::ERROR, $byRow[10]['status']);
        $this->assertStringContainsString('tipe harus DOSEN, MAHASISWA, atau EKSTERNAL', $byRow[10]['messages'][0]);

        $this->assertSame(3, Work::query()->count());

        $riset = Work::query()->with(['authors', 'keywords', 'sdgs', 'roadmapTopic'])->where('title', 'Penelitian Energi Surya Rumah Tangga')->firstOrFail();
        $this->assertSame('PUBLISHED', $riset->status->value);
        $this->assertSame('Teknik', $riset->faculty->name);
        $this->assertSame('Teknik Informatika', $riset->studyProgram->name);
        $this->assertSame('Jurnal Uji', $riset->venue);
        $this->assertSame('Jurnal Nasional Terakreditasi SINTA 2', $riset->venue_classification);
        $this->assertSame('research-sustainability-2024-a', $riset->roadmapTopic->slug);
        $this->assertEquals([7, 13], $riset->sdgs->pluck('number')->all());
        $this->assertSame(['Dr. Andi Wijaya, M.T.', 'Rizky Pratama'], $riset->authors->pluck('name')->all());

        $pkm = Work::query()->with('pkmFocusAreas')->where('title', 'Pelatihan Pembukuan UMKM Desa')->firstOrFail();
        $this->assertSame(Region::Lokal, $pkm->region);
        $this->assertSame('Desa Contoh', $pkm->partner);
        $this->assertSame(['pemberdayaan-masyarakat-desa-binaan'], $pkm->pkmFocusAreas->pluck('slug')->all());
        $this->assertSame('pkm-2026-b', $pkm->roadmapTopic->slug);

        // Kode fakultas, huruf kecil, alias jenis, dan kata kunci ganda dinormalkan.
        $kecil = Work::query()->with(['keywords', 'authors'])->where('year', 2024)->firstOrFail();
        $this->assertSame('Teknik', $kecil->faculty->name);
        $this->assertSame('RESEARCH', $kecil->type->value);
        $this->assertEqualsCanonicalizing(['dup', 'baru'], $kecil->keywords->pluck('keyword')->all());
        $this->assertSame('MAHASISWA', $kecil->authors->first()->type->value);

        // Penulis yang sama dipakai ulang: Andi, Rizky, Dewi.
        $this->assertSame(3, Author::query()->count());
        // Baris bermasalah tidak meninggalkan penulis yatim ("Hantu", "Tanpa Tipe", ...).
        $this->assertSame(0, Author::query()->whereIn('name', ['Hantu', 'Salah Prodi', 'Andi Ganda'])->count());
    }

    public function test_impor_ulang_membuat_semua_baris_valid_menjadi_duplikat(): void
    {
        $service = app(WorkExcelImportService::class);
        $service->run($this->admin, $this->fixture('import-contoh.xlsx'), 'xlsx', false);

        $report = $service->run($this->admin, $this->fixture('import-contoh.xlsx'), 'xlsx', false);

        $this->assertSame(0, $report->ok());
        $this->assertSame(4, $report->duplicates());
        $this->assertSame(3, Work::query()->count());
    }

    public function test_kolom_wajib_yang_hilang_ditolak(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Kolom wajib tidak ditemukan: prodi');

        app(WorkExcelImportService::class)->run($this->admin, $this->fixture('import-tanpa-prodi.xlsx'), 'xlsx', true);
    }

    // ---- Alur lewat halaman admin ---------------------------------------------------

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(route('admin.import.index'))->assertRedirect(route('login'));
        $this->get(route('admin.import.template'))->assertRedirect(route('login'));
        $this->post(route('admin.import.preview'), ['file' => $this->upload('import-contoh.xlsx')])->assertRedirect(route('login'));
        $this->post(route('admin.import.commit'))->assertRedirect(route('login'));
        $this->assertSame(0, Work::query()->count());
    }

    public function test_halaman_impor_dan_unduh_template(): void
    {
        $this->actingAs($this->admin)->get(route('admin.import.index'))
            ->assertOk()->assertSee('Impor massal')->assertSee('Karya (Penelitian & PkM)')->assertSee('Unduh template');

        $this->actingAs($this->admin)->get(route('admin.import.template'))
            ->assertOk()->assertDownload('template-data-karya-lentera.xlsx');
    }

    public function test_pratinjau_menampilkan_ringkasan_tanpa_menyimpan(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.import.preview'), ['file' => $this->upload('import-contoh.xlsx')])
            ->assertOk()
            ->assertSee('Pratinjau impor')
            ->assertSee('<span class="stat-value">8</span><span class="stat-label">Total baris</span>', false)
            ->assertSee('<span class="stat-value">3</span><span class="stat-label">Siap diimpor</span>', false)
            ->assertSee('<span class="stat-value">4</span><span class="stat-label">Bermasalah</span>', false)
            ->assertSee('Impor 3 karya')
            ->assertSee('tidak ada di data master');

        $this->assertSame(0, Work::query()->count());
        $this->assertCount(1, Storage::disk('local')->files('imports'));
    }

    public function test_konfirmasi_menyimpan_karya_dan_menghapus_file_sementara(): void
    {
        $this->actingAs($this->admin)->post(route('admin.import.preview'), ['file' => $this->upload('import-contoh.xlsx')])->assertOk();

        $this->actingAs($this->admin)->post(route('admin.import.commit'))
            ->assertOk()
            ->assertSee('Hasil impor')
            ->assertSee('3 karya')
            ->assertSee('Baris yang dilewati');

        $this->assertSame(3, Work::query()->count());
        $this->assertSame([], Storage::disk('local')->files('imports'));

        $id = Work::query()->where('title', 'Pelatihan Pembukuan UMKM Desa')->value('id');
        $this->get(route('articles.show', $id))->assertOk()->assertSee('Pelatihan Pembukuan UMKM Desa');

        // Tanpa pratinjau baru, konfirmasi kedua ditolak.
        $this->actingAs($this->admin)->post(route('admin.import.commit'))
            ->assertRedirect(route('admin.import.index'))->assertSessionHasErrors('file');
    }

    public function test_batal_menghapus_file_sementara_dan_membatalkan_konfirmasi(): void
    {
        $this->actingAs($this->admin)->post(route('admin.import.preview'), ['file' => $this->upload('import-contoh.xlsx')]);

        $this->actingAs($this->admin)->post(route('admin.import.cancel'))
            ->assertRedirect(route('admin.import.index'))->assertSessionHas('success');
        $this->assertSame([], Storage::disk('local')->files('imports'));

        $this->actingAs($this->admin)->post(route('admin.import.commit'))->assertSessionHasErrors('file');
        $this->assertSame(0, Work::query()->count());
    }

    public function test_file_tidak_valid_ditolak_dengan_pesan(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.import.preview'), ['file' => UploadedFile::fake()->createWithContent('catatan.txt', 'bukan excel')])
            ->assertSessionHasErrors('file');

        $this->actingAs($this->admin)
            ->post(route('admin.import.preview'), ['file' => $this->upload('import-tanpa-prodi.xlsx')])
            ->assertRedirect(route('admin.import.index'))->assertSessionHasErrors('file');
        $this->assertStringContainsString('prodi', session('errors')->first('file'));

        $this->actingAs($this->admin)->post(route('admin.import.preview'), [])->assertSessionHasErrors('file');
        $this->assertSame([], Storage::disk('local')->files('imports'));
    }

    public function test_error_database_saat_pratinjau_dicatat_dan_tidak_tampil_sebagai_pesan_file(): void
    {
        Exceptions::fake();
        $this->mock(WorkExcelImportService::class)->shouldReceive('run')
            ->andThrow(new QueryException('sqlsrv', 'select rahasia', [], new Exception('gagal')));

        $this->actingAs($this->admin)
            ->post(route('admin.import.preview'), ['file' => $this->upload('import-contoh.xlsx')])
            ->assertServerError()
            ->assertSessionDoesntHaveErrors('file');

        Exceptions::assertReported(QueryException::class);
    }

    public function test_unggahan_baru_menghapus_file_sementara_yang_sudah_lewat_sehari(): void
    {
        $disk = Storage::disk('local');
        $disk->put('imports/lama.xlsx', 'isi');
        touch($disk->path('imports/lama.xlsx'), now()->subHours(25)->getTimestamp());
        $disk->put('imports/baru.xlsx', 'isi');
        touch($disk->path('imports/baru.xlsx'), now()->subHours(23)->getTimestamp());

        $this->actingAs($this->admin)
            ->post(route('admin.import.preview'), ['file' => $this->upload('import-contoh.xlsx')])
            ->assertOk();

        $this->assertFalse($disk->exists('imports/lama.xlsx'));
        $this->assertTrue($disk->exists('imports/baru.xlsx'));
        $this->assertCount(2, $disk->files('imports'));
    }

    public function test_csv_didukung_lewat_halaman_impor(): void
    {
        $csv = "judul;tahun;jenis;fakultas;prodi;penulis\nKarya Dari CSV Uji;2025;RESEARCH;Teknik;Teknik Informatika;Andi CSV | DOSEN\n";

        $this->actingAs($this->admin)
            ->post(route('admin.import.preview'), ['file' => UploadedFile::fake()->createWithContent('data.csv', $csv)])
            ->assertOk()->assertSee('Impor 1 karya');

        $this->actingAs($this->admin)->post(route('admin.import.commit'))->assertOk();
        $this->assertSame('Karya Dari CSV Uji', Work::query()->firstOrFail()->title);
    }
}
