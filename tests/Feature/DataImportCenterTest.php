<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ImportKind;
use App\Enums\Role;
use App\Models\Author;
use App\Models\LecturerProfile;
use App\Models\PublicationStat;
use App\Models\User;
use App\Models\Work;
use App\Services\LecturerImportService;
use App\Services\ScholarIdImportService;
use App\Services\WorkImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\Fixtures;
use Tests\Support\Xlsx;
use Tests\TestCase;

/** Impor massal lewat halaman admin untuk dosen, buku & HKI, statistik, dan ID Scholar: pratinjau lalu konfirmasi. */
class DataImportCenterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->admin = User::create([
            'name' => 'Admin Uji', 'email' => 'admin@kampus.ac.id', 'password' => 'rahasia123', 'role' => Role::Admin,
        ]);
        $this->dir = sys_get_temp_dir().'/impor-'.uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*') ?: []);
        @rmdir($this->dir);

        parent::tearDown();
    }

    /** @param  array<string, array<int, array<int, string|int|float|null>>>  $sheets */
    private function xlsxUpload(string $name, array $sheets): UploadedFile
    {
        $path = Xlsx::write($this->dir.'/'.uniqid().'.xlsx', $sheets);

        return UploadedFile::fake()->createWithContent($name, (string) file_get_contents($path));
    }

    private function preview(ImportKind $kind, UploadedFile $file, array $extra = []): TestResponse
    {
        return $this->actingAs($this->admin)->post(route('admin.import.preview'), ['kind' => $kind->value, 'file' => $file] + $extra);
    }

    /** @return array<int, array<int, string|int|null>> */
    private function dosenSheet(array ...$rows): array
    {
        return ['Export Authors' => [
            ['Export Author In Universitas'],
            ['NO', 'SINTAID', 'NIDN', 'NAMA LENGKAP', 'NAMA', 'PRODI', 'GELAR DEPAN', 'GELAR BELAKANG', 'STATUS AKTIF'],
            ...$rows,
        ]];
    }

    // ---- Halaman dan template ---------------------------------------------------------

    public function test_tamu_diarahkan_ke_login_untuk_semua_jenis(): void
    {
        $this->get(route('admin.import.index', ['jenis' => 'dosen']))->assertRedirect(route('login'));
        $this->get(route('admin.import.template', 'dosen'))->assertRedirect(route('login'));
        $this->post(route('admin.import.preview'), ['kind' => 'dosen'])->assertRedirect(route('login'));
    }

    public function test_halaman_impor_menampilkan_tab_tiap_jenis_dan_input_manualnya(): void
    {
        foreach (ImportKind::cases() as $kind) {
            $this->actingAs($this->admin)->get(route('admin.import.index', ['jenis' => $kind->value]))
                ->assertOk()
                ->assertSee('Unggah file: '.$kind->label())
                ->assertSee($kind->manualLabel());
        }

        $this->actingAs($this->admin)->get(route('admin.import.index', ['jenis' => 'tidak-ada']))
            ->assertOk()->assertSee('Unggah file: Karya');
    }

    public function test_template_tiap_jenis_bisa_diunduh_dan_statistik_memakai_file_sinta(): void
    {
        $names = [
            'karya' => 'template-data-karya-lentera.xlsx', 'buku-hki' => 'template-buku-hki-lentera.xlsx',
            'dosen' => 'template-dosen-lentera.xlsx', 'scholar' => 'template-scholar-lentera.csv',
        ];
        foreach ($names as $kind => $fileName) {
            $this->actingAs($this->admin)->get(route('admin.import.template', $kind))->assertOk()->assertDownload($fileName);
        }

        $this->actingAs($this->admin)->get(route('admin.import.template', 'statistik'))->assertNotFound();
        $this->actingAs($this->admin)->get(route('admin.import.template', 'tidak-ada'))->assertNotFound();
    }

    public function test_template_yang_dibagikan_bisa_dibaca_importer_dan_barisnya_kosong(): void
    {
        $this->assertSame([], app(WorkImportService::class)->plan(public_path('templates/template-buku-hki.xlsx'))['items']);
        $this->assertSame([], app(LecturerImportService::class)->plan(public_path('templates/template-dosen.xlsx'))['items']);
        $this->assertSame([], app(ScholarIdImportService::class)->plan(public_path('templates/template-scholar.csv')));
    }

    public function test_jenis_tidak_dikenal_ditolak(): void
    {
        $this->actingAs($this->admin)->post(route('admin.import.preview'), ['kind' => 'tidak-ada', 'file' => UploadedFile::fake()->create('a.xlsx', 1)])
            ->assertNotFound();
    }

    public function test_format_file_divalidasi_sesuai_jenis(): void
    {
        $this->actingAs($this->admin)->post(route('admin.import.preview'), ['kind' => 'scholar', 'file' => $this->xlsxUpload('a.xlsx', ['Sheet1' => [['a']]])])
            ->assertSessionHasErrors('file');
        $this->actingAs($this->admin)->post(route('admin.import.preview'), ['kind' => 'dosen'])->assertSessionHasErrors('file');
        $this->actingAs($this->admin)->post(route('admin.import.preview'), ['kind' => 'statistik'])->assertSessionHasErrors('files');
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
    }

    // ---- Buku & HKI -------------------------------------------------------------------

    private function bukuHkiFile(): UploadedFile
    {
        return $this->xlsxUpload('buku.xlsx', [
            'Karya' => [
                ['no', 'external_key', 'kind', 'year', 'title', 'detail', 'penulis_asli'],
                ['CONTOH', 'BUKU:000', 'BUKU', 2020, 'Contoh', 'Contoh', 'Contoh'],
                [1, 'BUKU:978001', 'BUKU', 2024, 'Manajemen Inovasi untuk UMKM', 'Buku Ajar', 'Andi Wijaya; Rekan Luar'],
                [2, 'HKI:EC001', 'HKI', 2023, 'Aplikasi Pelaporan Penelitian', 'Hak Cipta', 'Andi Wijaya'],
                [3, 'ZZZ:1', 'LAIN', 2023, 'Jenis Tidak Dikenal', null, null],
            ],
            'work_contributors' => [
                ['no', 'external_key', 'nama_dosen'],
                [1, 'BUKU:978001', 'Andi Wijaya'],
                [2, 'HKI:EC001', 'Andi Wijaya'],
            ],
        ]);
    }

    public function test_buku_hki_pratinjau_tidak_menyimpan_lalu_konfirmasi_menyimpan_dan_aman_diulang(): void
    {
        $andi = Fixtures::lecturer('Andi Wijaya', 'andi-wijaya', true, null, ['sinta_id' => '1001']);

        $this->preview(ImportKind::BukuHki, $this->bukuHkiFile())
            ->assertOk()
            ->assertSee('Pratinjau impor: Buku &amp; HKI', false)
            ->assertSee('Impor 2 karya')
            ->assertSee('Manajemen Inovasi untuk UMKM');
        $this->assertSame(0, Work::query()->count());

        $this->actingAs($this->admin)->post(route('admin.import.commit'))
            ->assertOk()->assertSee('Hasil impor: Buku &amp; HKI', false)->assertSee('2 karya');
        $this->assertSame(2, Work::query()->count());
        $buku = Work::query()->where('external_key', 'BUKU:978001')->firstOrFail();
        $this->assertSame('BUKU', $buku->type->value);
        $this->assertSame([$andi->id], $buku->authors->pluck('id')->all());
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));

        // Impor ulang file yang sama memperbarui karya yang ada, bukan menggandakannya.
        $this->preview(ImportKind::BukuHki, $this->bukuHkiFile())->assertOk();
        $this->actingAs($this->admin)->post(route('admin.import.commit'))->assertOk();
        $this->assertSame(2, Work::query()->count());
    }

    // ---- Dosen ------------------------------------------------------------------------

    public function test_dosen_nama_mirip_menunggu_keputusan_dan_tidak_disimpan_tanpa_centang(): void
    {
        $lama = Author::create(['name' => 'Budi Santoso', 'type' => 'DOSEN']);

        $file = fn () => $this->xlsxUpload('dosen.xlsx', $this->dosenSheet(
            [1, '7001', '0011223344', 'Dewi Sari, M.T.', 'DEWI SARI', 'S1 Prodi Tidak Dikenal', null, 'M.T.', 'Active'],
            [2, '7002', '0099887766', 'Budi Santosa', 'BUDI SANTOSA', null, null, null, 'Active'],
        ));

        $this->preview(ImportKind::Dosen, $file())
            ->assertOk()
            ->assertSee('Pratinjau impor: Dosen')
            ->assertSee('Dewi Sari (SINTA 7001)')
            ->assertSee('name="links[7002]" value="'.$lama->id.'"', false)
            ->assertSee('tidak punya padanan di data master')
            ->assertSee('NIDN, NUPTK, dan NRK');
        $this->assertSame(0, LecturerProfile::query()->count());

        // Tanpa centang: dosen baru masuk, yang mirip tidak disimpan dan tidak menggandakan penulis.
        $this->actingAs($this->admin)->post(route('admin.import.commit'))->assertOk()->assertSee('1 baris perlu diperiksa');
        $this->assertSame(1, LecturerProfile::query()->count());
        $this->assertNull(LecturerProfile::query()->where('sinta_id', '7002')->first());
        $this->assertNull($lama->fresh()->lecturerProfile);
        $this->assertFalse(Author::query()->where('name', 'Budi Santosa')->exists());

        // Dengan centang: ditautkan ke penulis lama, tanpa membuat penulis baru.
        $this->preview(ImportKind::Dosen, $file())->assertOk();
        $this->actingAs($this->admin)->post(route('admin.import.commit'), ['links' => ['7002' => $lama->id]])->assertOk();
        $this->assertSame('7002', $lama->fresh()->lecturerProfile->sinta_id);
        $this->assertSame(1, Author::query()->where('name', 'like', 'Budi%')->count());
    }

    public function test_dosen_nidn_di_file_tidak_pernah_disimpan(): void
    {
        $this->preview(ImportKind::Dosen, $this->xlsxUpload('dosen.xlsx', $this->dosenSheet(
            [1, '7001', '0011223344', 'Dewi Sari, M.T.', 'DEWI SARI', null, null, 'M.T.', 'Active'],
        )))->assertOk();
        $this->actingAs($this->admin)->post(route('admin.import.commit'))->assertOk();

        $this->assertNull(LecturerProfile::query()->where('sinta_id', '7001')->firstOrFail()->nidn);
    }

    public function test_dosen_sheet_tidak_masuk_daftar_hanya_ikut_bila_dicentang(): void
    {
        $sheets = $this->dosenSheet([1, '7001', '1', 'Dewi Sari', 'DEWI SARI', null, null, null, 'Active']);
        $sheets['Tidak Masuk Daftar'] = [
            ['NO', 'SINTAID', 'NIDN', 'NAMA', 'PRODI'],
            [1, '7500', '2', 'EKO PUTRO', null],
        ];

        $this->preview(ImportKind::Dosen, $this->xlsxUpload('dosen.xlsx', $sheets))->assertOk()->assertSee('Impor 1 dosen');
        $this->preview(ImportKind::Dosen, $this->xlsxUpload('dosen.xlsx', $sheets), ['include_excluded' => '1'])->assertOk()->assertSee('Impor 2 dosen');
        $this->actingAs($this->admin)->post(route('admin.import.commit'))->assertOk();

        $this->assertFalse(LecturerProfile::query()->where('sinta_id', '7500')->firstOrFail()->is_public);
    }

    public function test_file_dosen_yang_salah_ditolak_dengan_pesan_dan_file_sementara_dihapus(): void
    {
        $this->preview(ImportKind::Dosen, $this->xlsxUpload('dosen.xlsx', ['Lain' => [['a', 'b']]]))
            ->assertRedirect(route('admin.import.index', ['jenis' => 'dosen']))
            ->assertSessionHasErrors('file');
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
    }

    // ---- Statistik --------------------------------------------------------------------

    /** @return array<int, UploadedFile> */
    private function statisticFiles(): array
    {
        return [
            $this->xlsxUpload('export_scopus_publication_2024_Universitas_Widyatama.xlsx', ['Sheet1' => [
                ['Scopus'], ['NO', 'IDENTIFIER', 'QUARTILE', 'TITLE', 'CITATION'],
                [1, '1', 'Q1', 'Paper Scopus', 10],
                [2, '2', 'Q3', 'Paper Scopus Dua', 2],
            ]]),
            $this->xlsxUpload('export_google_publication_2024_Universitas_Widyatama.xlsx', ['Sheet1' => [
                ['Google'], ['NO', 'ACCREDITATION', 'TITLE', 'CITATION'],
                [1, 'S2', 'Karya Satu', 5],
            ]]),
        ];
    }

    public function test_statistik_banyak_file_pratinjau_lalu_konfirmasi_dan_mengganti_angka_lama(): void
    {
        PublicationStat::create(['source' => 'SCOPUS', 'year' => 2024, 'category' => 'ALL', 'documents' => 1, 'rows_exported' => 1, 'citations' => 1]);

        $this->actingAs($this->admin)->post(route('admin.import.preview'), ['kind' => 'statistik', 'files' => $this->statisticFiles()])
            ->assertOk()
            ->assertSee('Scopus 2024')
            ->assertSee('Google Scholar 2024')
            ->assertSee('Menggantikan angka sebelumnya: 1 karya, 1 sitasi.')
            ->assertSee('Impor 2 baris statistik');
        $this->assertSame(1, PublicationStat::query()->count());

        $this->actingAs($this->admin)->post(route('admin.import.commit'))->assertOk()->assertSee('2 baris statistik');
        $this->assertSame(2, PublicationStat::query()->where('source', 'SCOPUS')->where('category', 'ALL')->value('documents'));
        $this->assertSame(1, PublicationStat::query()->where('source', 'GOOGLE')->where('category', 'ALL')->value('documents'));
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
    }

    public function test_statistik_menolak_nama_file_yang_tidak_berpola_dan_batal_menghapus_folder(): void
    {
        $salah = $this->xlsxUpload('rekap-2024.xlsx', ['Sheet1' => [['a']]]);
        $this->actingAs($this->admin)->post(route('admin.import.preview'), ['kind' => 'statistik', 'files' => [$salah]])
            ->assertRedirect(route('admin.import.index', ['jenis' => 'statistik']))
            ->assertSessionHasErrors('files');
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));

        $this->actingAs($this->admin)->post(route('admin.import.preview'), ['kind' => 'statistik', 'files' => $this->statisticFiles()])->assertOk();
        $this->assertCount(2, Storage::disk('local')->allFiles('imports'));

        $this->actingAs($this->admin)->post(route('admin.import.cancel'))
            ->assertRedirect(route('admin.import.index', ['jenis' => 'statistik']))->assertSessionHas('success');
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
        $this->assertSame(0, PublicationStat::query()->count());
    }

    // ---- ID Scholar -------------------------------------------------------------------

    public function test_scholar_pratinjau_lalu_konfirmasi_dan_baris_yang_sama_dilewati(): void
    {
        $andi = Fixtures::lecturer('Andi Wijaya', 'andi-wijaya', true, null, ['sinta_id' => '1001']);
        Fixtures::lecturer('Citra Lestari', 'citra-lestari', true, null, ['sinta_id' => '1002', 'scholar_id' => 'ccccccccccc1']);

        $csv = "sinta_id,name,gs_url_atau_id\r\n1001,Andi Wijaya,https://scholar.google.com/citations?user=aaaaaaaaaaa1&hl=id\r\n1002,Citra Lestari,ccccccccccc1\r\n9999,Tidak Ada,bbbbbbbbbbb2\r\n";
        $upload = fn () => UploadedFile::fake()->createWithContent('gs.csv', $csv);

        $this->preview(ImportKind::Scholar, $upload())
            ->assertOk()
            ->assertSee('Impor 1 ID Scholar')
            ->assertSee('Sama dengan yang sudah tersimpan.')
            ->assertSee('dosen tidak ada');
        $this->assertNull($andi->lecturerProfile->fresh()->scholar_id);

        $this->actingAs($this->admin)->post(route('admin.import.commit'))->assertOk()->assertSee('1 ID Scholar');
        $this->assertSame('aaaaaaaaaaa1', $andi->lecturerProfile->fresh()->scholar_id);
    }

    // ---- Sesi -------------------------------------------------------------------------

    public function test_konfirmasi_tanpa_pratinjau_ditolak(): void
    {
        $this->actingAs($this->admin)->post(route('admin.import.commit'))
            ->assertRedirect(route('admin.import.index'))->assertSessionHasErrors('file');
    }
}
