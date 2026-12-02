<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Author;
use App\Models\AuthorAlias;
use App\Models\Faculty;
use App\Models\LecturerProfile;
use App\Models\PublicationStat;
use App\Models\StudyProgram;
use App\Models\StudyProgramAlias;
use App\Models\Work;
use Database\Seeders\StudyProgramAliasSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\PendingCommand;
use Tests\Support\Fixtures;
use Tests\Support\Xlsx;
use Tests\TestCase;

/** Impor dari Excel ekspor SINTA yang dirapikan: dosen, buku & HKI, dan statistik publikasi. */
class SpreadsheetImportTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/lentera-'.uniqid();
        mkdir($this->dir);

        $fisip = Faculty::create(['name' => 'Ilmu Sosial dan Ilmu Politik']);
        $fdkv = Faculty::create(['name' => 'Desain Komunikasi Visual']);
        $teknik = Faculty::create(['name' => 'Teknik']);
        StudyProgram::create(['name' => 'Hukum Bisnis S1', 'faculty_id' => $fisip->id]);
        StudyProgram::create(['name' => 'Desain Multimedia', 'faculty_id' => $fdkv->id]);
        StudyProgram::create(['name' => 'Teknik Informatika', 'faculty_id' => $teknik->id]);
        $this->seed(StudyProgramAliasSeeder::class);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*') ?: []);
        @rmdir($this->dir);
        parent::tearDown();
    }

    /** @return array<int, string> */
    private function lecturerHeader(): array
    {
        return ['NO', 'SINTAID', 'NIDN', 'NAMA', 'AFILIASI', 'PRODI', 'PENDIDIKAN TERAKHIR', 'JABATAN FUNGSIONAL', 'GELAR DEPAN', 'GELAR BELAKANG',
            'SINTA SCORE OVERALL (Versi 3)', 'SINTA SCORE 3YR (Versi 3)', 'DOKUMEN SCOPUS', 'SITASI SCOPUS', 'H-INDEX SCOPUS', 'DOKUMEN GS', 'SITASI GS', 'H-INDEX GS',
            'DOKUMEN WOS', 'SITASI WOS', 'H-INDEX WOS', 'DOKUMEN GARUDA', 'STATUS AKTIF', 'STATUS VERIFIKASI', 'FAKULTAS', 'NAMA LENGKAP'];
    }

    private function lecturersFile(bool $withExcludedSheet = true): string
    {
        $header = $this->lecturerHeader();
        $rows = [
            ['EKSPOR SINTA', null],
            ['Dosen Universitas Widyatama', null],
            [],
            [],
            $header,
            // NIDN sengaja terisi untuk memastikan tidak pernah ikut tersimpan.
            [1, '1001', '0412345678', 'ANDI WIJAYA', 'Universitas Widyatama', 'S1 Hukum Bisnis', 'S3', 'Lektor Kepala', 'Dr.', 'M.H.', 120.5, 80, 10, 25, 3, 12, 40, 4, 5, 9, 2, 7, 'Active', 'Verify', 'FISIP', 'Dr. Andi Wijaya, M.H.'],
            [2, '1002', '0412345679', 'CITRA LESTARI', 'Universitas Widyatama', 'D3 Multimedia', 'S2', 'Lektor', null, 'S.Ds., M.Ds.', 50, 20, 1, 2, 1, 0, 0, 0, 0, 0, 0, 0, 'Active', 'Verify', 'FDKV', 'Citra Lestari, S.Ds., M.Ds.'],
            // Dosen daftar resmi tanpa SINTA ID dan tanpa status.
            [3, null, null, 'ANDI WIJAYA', 'Universitas Widyatama', 'S1 Teknik Informatika', 'S2', 'Tenaga Pengajar', null, 'M.T.', null, null, null, null, null, null, null, null, null, null, null, null, null, null, 'Teknik', 'Andi Wijaya, M.T.'],
        ];
        $sheets = ['Export Authors' => $rows];
        if ($withExcludedSheet) {
            $sheets['Tidak Masuk Daftar'] = [
                ['NO', 'SINTAID', 'NIDN', 'NAMA', 'AFILIASI', 'PRODI', 'GELAR DEPAN', 'GELAR BELAKANG', 'STATUS AKTIF', 'STATUS VERIFIKASI'],
                [1, '2001', '0000000001', 'ASE SURYANA', 'Universitas Widyatama', null, null, 'S.Si., M.T.', 'Active', 'Verify'],
            ];
        }

        return Xlsx::write($this->dir.'/dosen.xlsx', $sheets);
    }

    private function import(string $command, array $args): PendingCommand
    {
        return $this->artisan($command, $args);
    }

    public function test_impor_dosen_dari_excel_membaca_nama_bersih_prodi_alias_dan_metrik(): void
    {
        $this->import('lentera:import-dosen', ['file' => $this->lecturersFile(), '--apply' => true])->assertSuccessful();

        $andi = LecturerProfile::query()->where('sinta_id', '1001')->firstOrFail();
        $this->assertSame('Andi Wijaya', $andi->author->name);
        $this->assertSame('Dr.', $andi->title_prefix);
        $this->assertSame('M.H.', $andi->title_suffix);
        $this->assertSame('Dr. Andi Wijaya, M.H.', $andi->full_name);
        $this->assertSame('Lektor Kepala', $andi->academic_rank);
        $this->assertSame('S3', $andi->education);
        $this->assertSame('Hukum Bisnis S1', $andi->studyProgram->name, 'dikenali lewat tabel alias prodi');
        $this->assertSame('Ilmu Sosial dan Ilmu Politik', $andi->faculty->name);
        $this->assertTrue($andi->is_public);
        $this->assertSame(120.5, $andi->sinta_score_overall);
        $this->assertSame(3, $andi->scopus_h_index);
        $this->assertSame(5, $andi->wos_docs);
        $this->assertSame(9, $andi->wos_citations);
        $this->assertSame(2, $andi->wos_h_index);

        $citra = LecturerProfile::query()->where('sinta_id', '1002')->firstOrFail();
        $this->assertSame('Desain Multimedia', $citra->studyProgram->name);
        $this->assertSame('Citra Lestari', $citra->author->name);

        $this->assertSame(0, LecturerProfile::query()->whereNotNull('nidn')->count(), 'NIDN tidak pernah dibaca');
    }

    public function test_dosen_tanpa_sinta_id_tetap_masuk_dan_slug_nama_kembar_diberi_akhiran(): void
    {
        $this->import('lentera:import-dosen', ['file' => $this->lecturersFile(), '--apply' => true])->assertSuccessful();

        $slugs = LecturerProfile::query()->orderBy('slug')->pluck('slug')->all();
        $this->assertSame(['andi-wijaya', 'andi-wijaya-2', 'citra-lestari'], $slugs);
        $this->assertSame(1, LecturerProfile::query()->whereNull('sinta_id')->count());
        $this->assertTrue(LecturerProfile::query()->whereNull('sinta_id')->firstOrFail()->is_public);
    }

    public function test_sheet_tidak_masuk_daftar_hanya_diimpor_bila_diminta_dan_tersembunyi(): void
    {
        $file = $this->lecturersFile();
        $this->import('lentera:import-dosen', ['file' => $file, '--apply' => true])->assertSuccessful();
        $this->assertNull(LecturerProfile::query()->where('sinta_id', '2001')->first());

        $this->import('lentera:import-dosen', ['file' => $file, '--apply' => true, '--sertakan-tidak-masuk-daftar' => true])->assertSuccessful();

        $ase = LecturerProfile::query()->where('sinta_id', '2001')->firstOrFail();
        $this->assertSame('Ase Suryana', $ase->author->name);
        $this->assertFalse($ase->is_public);
        $this->assertTrue(LecturerProfile::query()->where('sinta_id', '1001')->firstOrFail()->is_public, 'dosen resmi tidak ikut tersembunyi');
    }

    public function test_opsi_tidak_masuk_daftar_diabaikan_bila_sheet_tidak_ada(): void
    {
        $file = $this->lecturersFile(withExcludedSheet: false);

        $this->import('lentera:import-dosen', ['file' => $file, '--apply' => true, '--sertakan-tidak-masuk-daftar' => true])->assertSuccessful();

        $this->assertSame(3, LecturerProfile::query()->count());
        $this->assertSame(3, LecturerProfile::query()->where('is_public', true)->count(), 'daftar resmi tidak dibaca dua kali');
    }

    public function test_impor_dosen_dari_excel_aman_diulang(): void
    {
        $file = $this->lecturersFile();
        $this->import('lentera:import-dosen', ['file' => $file, '--apply' => true, '--sertakan-tidak-masuk-daftar' => true])->assertSuccessful();
        $this->import('lentera:import-dosen', ['file' => $file, '--apply' => true, '--sertakan-tidak-masuk-daftar' => true])->assertSuccessful();

        $this->assertSame(4, Author::query()->count());
        $this->assertSame(4, LecturerProfile::query()->count());
    }

    public function test_prodi_baru_cukup_ditambahkan_sebagai_data_alias(): void
    {
        StudyProgramAlias::create([
            'study_program_id' => StudyProgram::query()->where('name', 'Teknik Informatika')->value('id'),
            'alias' => 'S1 Informatika Terapan',
        ]);
        $path = Xlsx::write($this->dir.'/dosen-baru.xlsx', ['Export Authors' => [
            ['NO', 'SINTAID', 'NAMA', 'PRODI', 'GELAR DEPAN', 'GELAR BELAKANG', 'NAMA LENGKAP'],
            [1, '3001', 'DEWI SARI', 'S1 Informatika Terapan', null, 'M.T.', 'Dewi Sari, M.T.'],
            [2, '3002', 'EKO PUTRO', 'S1 Prodi Tidak Dikenal', null, null, 'Eko Putro'],
        ]]);

        $this->import('lentera:import-dosen', ['file' => $path, '--apply' => true])
            ->expectsOutputToContain('Prodi tanpa padanan')->assertSuccessful();

        $this->assertSame('Teknik Informatika', LecturerProfile::query()->where('sinta_id', '3001')->firstOrFail()->studyProgram->name);
        $this->assertNull(LecturerProfile::query()->where('sinta_id', '3002')->firstOrFail()->study_program_id);
    }

    // ---- Buku & HKI -------------------------------------------------------------------

    private function bookHkiFile(): string
    {
        return Xlsx::write($this->dir.'/buku-hki.xlsx', [
            'Karya' => [
                ['no', 'external_key', 'kind', 'year', 'title', 'detail', 'lecturer_id', 'nama_dosen', 'penulis_asli'],
                [1, 'HKI:EC001', 'HKI', 2023, 'BUKU AJAR AKUNTANSI MANAJEMEN', 'Hak Cipta', '1', 'Citra Lestari', 'Citra Lestari, S.Ds.'],
                [2, 'HKI:EC002', 'HKI', 2023, 'Buku Ajar Akuntansi Manajemen', 'Hak Cipta', '1', 'Lestari Citra', 'Citra Lestari'],
                [3, 'BUKU:978001', 'BUKU', 2024, 'Manajemen Pemasaran', 'Penerbit A', null, null, 'Puji Muniarty, Verawaty, Syahril Hasan'],
                [4, 'BUKU:978002', 'BUKU', 2024, 'Kewirausahaan', 'Penerbit B', '5', 'Tamu Dosen', 'Tamu Dosen; Rekan Luar'],
            ],
            'work_contributors' => [
                ['external_key', 'lecturer_id', 'nama_dosen'],
                ['HKI:EC001', '1', 'Citra Lestari'],
                ['HKI:EC002', '1', 'Lestari Citra'],
                ['BUKU:978002', '5', 'Tamu Dosen'],
            ],
        ]);
    }

    private function seedLecturers(): void
    {
        $this->import('lentera:import-dosen', ['file' => $this->lecturersFile(), '--apply' => true])->assertSuccessful();
    }

    public function test_impor_buku_hki_menaut_dosen_lewat_nama_dan_menyimpan_karya_tanpa_dosen(): void
    {
        $this->seedLecturers();

        $this->import('lentera:import-karya', ['file' => $this->bookHkiFile(), '--apply' => true])->assertSuccessful();

        // Dua HKI berjudul sama pada tahun sama: nomornya berbeda, jadi dua karya.
        $this->assertSame(2, Work::query()->where('type', 'HKI')->count());
        $this->assertSame(4, Work::query()->count());

        // Nama dengan urutan terbalik ("Lestari Citra") ditemukan sebagai dosen yang sama, bukan penulis baru.
        $citra = LecturerProfile::query()->where('sinta_id', '1002')->firstOrFail();
        $this->assertSame(['HKI:EC001', 'HKI:EC002'], $citra->works()->orderBy('external_key')->pluck('external_key')->all());
        $this->assertNull(Author::query()->where('name', 'Lestari Citra')->first());

        // Karya tanpa dosen terdata tetap masuk, dengan penulis asli tersimpan.
        $book = Work::query()->where('external_key', 'BUKU:978001')->firstOrFail();
        $this->assertSame(0, $book->authors()->count());
        $this->assertSame('Puji Muniarty, Verawaty, Syahril Hasan', $book->authors_text);
<<<<<<< HEAD
        // HKI dan buku tidak punya halaman rincian.
=======
        // Buku tidak punya halaman detail; datanya hanya dihitung per dosen.
>>>>>>> c99af6e9db0da06727ab7edb3b881f599c8e753d
        $this->get(route('articles.show', $book))->assertNotFound();

        // Dosen yang belum terdata dibuat sebagai DOSEN tanpa profil dan dipakai ulang.
        $tamu = Author::query()->where('name', 'Tamu Dosen')->firstOrFail();
        $this->assertNull($tamu->lecturerProfile);
        $this->assertSame(1, $tamu->works()->count());
    }

    public function test_pratinjau_buku_hki_tidak_menulis_apa_pun_dan_impor_ulang_tidak_menggandakan(): void
    {
        $this->seedLecturers();
        $authors = Author::query()->count();

        $this->import('lentera:import-karya', ['file' => $this->bookHkiFile()])
            ->expectsOutputToContain('Tidak ada yang disimpan')->assertSuccessful();
        $this->assertSame(0, Work::query()->count());
        $this->assertSame($authors, Author::query()->count());
        $this->assertSame(0, AuthorAlias::query()->count());

        $file = $this->bookHkiFile();
        $this->import('lentera:import-karya', ['file' => $file, '--apply' => true])->assertSuccessful();
        $this->import('lentera:import-karya', ['file' => $file, '--apply' => true])->assertSuccessful();

        $this->assertSame(4, Work::query()->count());
        $this->assertSame(1, AuthorAlias::query()->where('origin', 'AUTO')->count(), 'penyatuan nama tercatat sebagai alias');
        $this->assertSame(1, Author::query()->where('name', 'Tamu Dosen')->count());
    }

    public function test_hki_dan_buku_boleh_berjudul_sama_tetapi_penelitian_tidak(): void
    {
        Work::create(['type' => 'HKI', 'year' => 2023, 'title' => 'Judul Sama', 'external_key' => 'HKI:1']);
        Work::create(['type' => 'HKI', 'year' => 2023, 'title' => 'Judul Sama', 'external_key' => 'HKI:2']);
        Work::create(['type' => 'BUKU', 'year' => 2023, 'title' => 'Judul Sama', 'external_key' => 'BUKU:1']);
        Work::create(['type' => 'BUKU', 'year' => 2023, 'title' => 'Judul Sama', 'external_key' => 'BUKU:2']);
        $this->assertSame(4, Work::query()->count());

        Work::create(['type' => 'RESEARCH', 'year' => 2023, 'title' => 'Judul Penelitian']);
        $this->expectException(QueryException::class);
        Work::create(['type' => 'RESEARCH', 'year' => 2023, 'title' => 'judul penelitian!']);
    }

    // ---- Statistik publikasi ---------------------------------------------------------

    private function statsFolder(): string
    {
        Xlsx::write($this->dir.'/export_google_publication_2024_Universitas_Widyatama.xlsx', ['Sheet1' => [
            ['Google Scholar'], ['NO', 'ACCREDITATION', 'TITLE', 'JOURNAL', 'AUTHORS', 'YEAR', 'CITATION'],
            [1, 'S2', 'Karya Satu', 'Jurnal A', 'A', 2024, 5],
            [2, 'S2', 'Karya satu!', 'Jurnal A', 'B', 2024, 7],    // judul sama dari dosen lain: dihitung sekali, sitasi terbesar
            [3, '-', 'Karya Dua', null, 'C', 2024, 1],
        ]]);
        Xlsx::write($this->dir.'/export_scopus_publication_2024_Universitas_Widyatama.xlsx', ['Sheet1' => [
            ['Scopus'], ['NO', 'IDENTIFIER', 'QUARTILE', 'TITLE', 'PUBLICATION_NAME', 'CREATOR', 'YEAR', 'CITATION'],
            [1, '1', 'Q1', 'Paper Scopus', 'Jurnal', 'X', 2024, 10],
            [2, '2', 'Q3', 'Paper Scopus Dua', 'Jurnal', 'Y', 2024, 2],
        ]]);

        return $this->dir;
    }

    public function test_impor_statistik_menghitung_judul_unik_dan_aman_diulang(): void
    {
        $folder = $this->statsFolder();

        $this->import('lentera:import-statistik', ['folder' => $folder, '--apply' => true])->assertSuccessful();
        $this->import('lentera:import-statistik', ['folder' => $folder, '--apply' => true])->assertSuccessful();

        $google = PublicationStat::query()->where('source', 'GOOGLE')->where('year', 2024)->where('category', 'ALL')->firstOrFail();
        $this->assertSame(2, $google->documents, 'judul yang sama dihitung sekali');
        $this->assertSame(3, $google->rows_exported);
        $this->assertSame(8, $google->citations, 'sitasi per judul memakai nilai terbesar (7 + 1)');
        $this->assertSame(1, PublicationStat::query()->where('source', 'GOOGLE')->where('category', 'S2')->value('documents'));

        $scopus = PublicationStat::query()->where('source', 'SCOPUS')->where('category', 'ALL')->firstOrFail();
        $this->assertSame(2, $scopus->documents);
        $this->assertSame(12, $scopus->citations);
        $this->assertSame(1, PublicationStat::query()->where('source', 'SCOPUS')->where('category', 'Q1')->value('documents'));

        // Satu baris per (sumber, tahun, kategori); impor ulang tidak menambah baris.
        $this->assertSame(6, PublicationStat::query()->count());
    }

    public function test_folder_tanpa_file_ekspor_ditolak_dengan_pesan(): void
    {
        $this->import('lentera:import-statistik', ['folder' => $this->dir])->assertFailed();
    }

    public function test_halaman_maestro_menampilkan_angka_publikasi_universitas(): void
    {
        $this->import('lentera:import-statistik', ['folder' => $this->statsFolder(), '--apply' => true])->assertSuccessful();
        Fixtures::lecturer('Dosen Uji', 'dosen-uji');

        $this->get(route('maestro.index'))->assertOk()
            ->assertSee('Publikasi Universitas Widyatama per tahun')
            ->assertSee('Google Scholar')->assertSee('Scopus')
            ->assertDontSee('Web of Science');
    }

    public function test_halaman_maestro_tanpa_statistik_tidak_menampilkan_tabel(): void
    {
        Fixtures::lecturer('Dosen Uji', 'dosen-uji');

        $this->get(route('maestro.index'))->assertOk()->assertDontSee('Publikasi Universitas Widyatama per tahun');
    }

    public function test_profil_dosen_menampilkan_metrik_web_of_science(): void
    {
        $this->seedLecturers();

        $this->get(route('maestro.show', 'andi-wijaya'))->assertOk()->assertSee('Web of Science: 5 dokumen, 9 sitasi');
    }
}
