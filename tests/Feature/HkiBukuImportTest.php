<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\WorkSource;
use App\Models\Author;
use App\Models\User;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Fixtures;
use Tests\Support\Xlsx;
use Tests\TestCase;

/** Impor HKI dan buku dari ekspor mentah SINTA (Export Book dan Export IPR) lewat panel admin. */
class HkiBukuImportTest extends TestCase
{
    use RefreshDatabase;

    private const BOOK_HEADER = ['NO', 'TAHUN TERBIT', 'ISBN', 'KATEGORI', 'TITLE', 'AUTHOR', 'TEMPAT_TERBIT', 'PENERBIT', 'PAGE'];

    private const IPR_HEADER = [
        'NO', 'TAHUN_PERMOHONAN', 'NOMOR_PERMOHONAN', 'KATEGORI', 'TITLE', 'PEMEGANG_PATEN', 'INVENTOR', 'STATUS',
        'NO_PUBLIKASI', 'TGL_PUBLIKASI', 'FILING_DATE', 'RECEPTION_DATE', 'NO_REGISTRASI', 'TGL_REGISTRASI',
    ];

    private Author $andi;

    private Author $citra;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->andi = Fixtures::lecturer('Andi Wijaya', 'andi-wijaya');
        $this->citra = Fixtures::lecturer('Citra Lestari', 'citra-lestari');
        $this->admin = User::create([
            'name' => 'Admin Uji', 'email' => 'admin@kampus.ac.id', 'password' => 'rahasia123', 'role' => Role::Admin,
        ]);
    }

    /**
     * Isi file .xlsx berbentuk ekspor SINTA: beberapa baris judul, lalu header di baris kelima.
     *
     * @param  array<int, string>  $header
     * @param  array<int, array<int, string|int|null>>  $rows  baris data tanpa kolom NO
     */
    private function sintaContent(string $sheet, array $header, array $rows): string
    {
        $table = [['Export Document In Universitas Widyatama'], ['Export By : Admin Uji'], ['Export at : 2026-10-02 09:50:57'], [], $header];
        foreach (array_values($rows) as $i => $row) {
            $table[] = array_merge([$i + 1], $row);
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'sinta');
        Xlsx::write($path, [$sheet => $table]);
        $content = (string) file_get_contents($path);
        @unlink($path);

        return $content;
    }

    /** @param  array<int, array<int, string|int|null>>  $rows */
    private function book(array $rows, string $name = 'export_book_2026_Universitas_Widyatama.xlsx'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $this->sintaContent('Export Book', self::BOOK_HEADER, $rows));
    }

    /** @param  array<int, array<int, string|int|null>>  $rows */
    private function ipr(array $rows, string $name = 'export_ipr_2026_Universitas_Widyatama.xlsx'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $this->sintaContent('Export IPR', self::IPR_HEADER, $rows));
    }

    /** @return array<int, string|int> */
    private function bookRow(string $isbn = '9786342621158', string $title = 'MANAJEMEN AKUNTANSI', string $authors = 'Dr. Andi Wijaya, M.T.; Pihak Luar', int $year = 2026, string $publisher = 'Tahta Media Group', int $pages = 164): array
    {
        return [$year, $isbn, 'buku referensi', $title, $authors, 'Jawa Tengah', $publisher, $pages];
    }

    /** @param  array<int, UploadedFile>  $files */
    private function preview(array $files)
    {
        return $this->actingAs($this->admin)->post(route('admin.hki-buku.preview'), ['files' => $files]);
    }

    /** @param  array<int, UploadedFile>  $files */
    private function importNow(array $files)
    {
        $this->preview($files)->assertOk();

        return $this->actingAs($this->admin)->post(route('admin.hki-buku.commit'));
    }

    private function work(string $key): Work
    {
        return Work::query()->where('external_key', $key)->firstOrFail();
    }

    /** @return array<int, int> */
    private function authorIds(Work $work): array
    {
        $ids = $work->authors()->pluck('authors.id')->map(fn ($id): int => (int) $id)->all();
        sort($ids);

        return $ids;
    }

    public function test_tamu_diarahkan_ke_halaman_masuk(): void
    {
        $this->get(route('admin.hki-buku.index'))->assertRedirect(route('login'));
        $this->post(route('admin.hki-buku.preview'), ['files' => [$this->book([$this->bookRow()])]])->assertRedirect(route('login'));
        $this->post(route('admin.hki-buku.commit'))->assertRedirect(route('login'));
        $this->post(route('admin.hki-buku.cancel'))->assertRedirect(route('login'));
    }

    public function test_halaman_unggah_tampil_dan_menu_ada_di_samping(): void
    {
        $this->actingAs($this->admin)->get(route('admin.hki-buku.index'))->assertOk()
            ->assertSee('Impor HKI &amp; Buku', false)
            ->assertSee(route('admin.hki-buku.preview'), false);
    }

    public function test_pratinjau_tidak_menyimpan_apa_pun(): void
    {
        $this->preview([$this->book([$this->bookRow()])])->assertOk()
            ->assertSee('MANAJEMEN AKUNTANSI')
            ->assertSee('Baru')
            ->assertSee('Andi Wijaya');

        $this->assertSame(0, Work::query()->count());
        $this->assertCount(1, Storage::disk('local')->files('imports'));
    }

    public function test_konfirmasi_menyimpan_buku_lengkap_dan_menautkan_dosen(): void
    {
        $this->importNow([$this->book([$this->bookRow()])])->assertOk()->assertSee('1 karya baru', false);

        $work = $this->work('BUKU:9786342621158');
        $this->assertSame('BUKU', $work->type->value);
        $this->assertSame(2026, (int) $work->year);
        $this->assertSame('MANAJEMEN AKUNTANSI', $work->title);
        $this->assertSame('Buku Referensi · Penerbit: Tahta Media Group · Jawa Tengah · ISBN 9786342621158 · 164 hlm', $work->detail);
        $this->assertSame('Dr. Andi Wijaya, M.T.; Pihak Luar', $work->authors_text);
        $this->assertSame(WorkSource::Sinta, $work->source);
        $this->assertNotNull($work->published_at);
        $this->assertSame([$this->andi->id], $this->authorIds($work));
        $this->assertSame([], Storage::disk('local')->files('imports'));
    }

    public function test_hki_memuat_semua_kolom_dan_hanya_status_yang_dikenal(): void
    {
        $this->importNow([$this->ipr([
            [2026, 'EC002026001659', 'hak cipta', 'Judul HKI Satu', 'Universitas Widyatama', 'Andi Wijaya; Citra Lestari', 'Published', '001072619', '2025-11-16', '2026-01-05', '2026-01-06', '001072618', '2026-01-05'],
            [2026, 'EC002026001660', 'hak cipta', 'Judul HKI Dua', 'Universitas Widyatama', 'Citra Lestari', 'buku', null, '2025-11-17', '2026-01-07', '2026-01-08', '001072620', '2026-01-09'],
        ])])->assertOk()->assertSee('status yang tidak dikenali', false);

        $one = $this->work('HKI:EC002026001659');
        $this->assertSame('HKI', $one->type->value);
        $this->assertSame(
            'Hak Cipta · Status: Terbit · Pemegang: Universitas Widyatama · No. Registrasi: 001072618 · Tgl Registrasi: 2026-01-05 · Tgl Pengajuan: 2026-01-05 · Tgl Diterima: 2026-01-06 · No. Publikasi: 001072619 · Tgl Publikasi: 2025-11-16',
            $one->detail,
        );
        $this->assertSame('Andi Wijaya; Citra Lestari', $one->authors_text);
        $this->assertSame([$this->andi->id, $this->citra->id], $this->authorIds($one));

        $two = $this->work('HKI:EC002026001660');
        $this->assertStringNotContainsString('Status:', (string) $two->detail);
        $this->assertStringNotContainsString('No. Publikasi', (string) $two->detail);
        $this->assertStringContainsString('Tgl Diterima: 2026-01-08', (string) $two->detail);
    }

    public function test_dua_file_sekaligus_dikenali_dari_kolomnya(): void
    {
        $this->preview([
            $this->book([$this->bookRow()]),
            $this->ipr([[2026, 'EC002026001659', 'hak cipta', 'Judul HKI', 'Universitas Widyatama', 'Andi Wijaya', 'Granted', null, null, null, null, null, null]]),
        ])->assertOk()->assertSee('Buku')->assertSee('HKI');

        $this->actingAs($this->admin)->post(route('admin.hki-buku.commit'))->assertOk();

        $this->assertSame(2, Work::query()->count());
        $this->assertSame(['BUKU', 'HKI'], Work::query()->orderBy('type')->get()->map(fn (Work $w): string => $w->type->value)->all());
    }

    public function test_unggah_ulang_tidak_menggandakan_dan_dinyatakan_tanpa_perubahan(): void
    {
        $this->importNow([$this->book([$this->bookRow()])])->assertOk();

        $this->preview([$this->book([$this->bookRow()])])->assertOk()->assertSee('Tanpa perubahan');
        $this->actingAs($this->admin)->post(route('admin.hki-buku.commit'))->assertOk()
            ->assertSee('0 karya baru', false)->assertSee('0 karya diperbarui', false);

        $this->assertSame(1, Work::query()->count());
    }

    public function test_perubahan_di_file_memperbarui_karya(): void
    {
        $this->importNow([$this->book([$this->bookRow()])])->assertOk();

        $this->importNow([$this->book([$this->bookRow(title: 'MANAJEMEN AKUNTANSI EDISI 2', publisher: 'Penerbit Baru', pages: 200)])])
            ->assertOk()->assertSee('1 karya diperbarui', false);

        $work = $this->work('BUKU:9786342621158');
        $this->assertSame('MANAJEMEN AKUNTANSI EDISI 2', $work->title);
        $this->assertStringContainsString('Penerbit: Penerbit Baru', (string) $work->detail);
        $this->assertStringContainsString('200 hlm', (string) $work->detail);
        $this->assertSame(1, Work::query()->count());
    }

    public function test_dosen_yang_sudah_tertaut_tidak_dilepas_oleh_impor_ulang(): void
    {
        $this->importNow([$this->book([$this->bookRow(authors: 'Andi Wijaya; Citra Lestari')])])->assertOk();
        $this->assertSame([$this->andi->id, $this->citra->id], $this->authorIds($this->work('BUKU:9786342621158')));

        // Ekspor berikutnya hanya menyebut satu nama: tautan yang lain tidak boleh hilang.
        $this->importNow([$this->book([$this->bookRow(authors: 'Andi Wijaya')])])->assertOk();

        $this->assertSame([$this->andi->id, $this->citra->id], $this->authorIds($this->work('BUKU:9786342621158')));
    }

    public function test_karya_yang_hilang_dari_file_hanya_dilaporkan_dan_dibatasi_jenis_dan_tahun(): void
    {
        $this->importNow([$this->book([
            $this->bookRow('9786342621001', 'Buku A', 'Andi Wijaya'),
            $this->bookRow('9786342621002', 'Buku B', 'Andi Wijaya'),
            $this->bookRow('9786342621003', 'Buku C 2025', 'Andi Wijaya', 2025),
        ])])->assertOk();

        // File berikutnya hanya memuat tahun 2026 dan hanya Buku A: Buku B dilaporkan, Buku C (2025) tidak.
        $this->preview([$this->book([$this->bookRow('9786342621001', 'Buku A', 'Andi Wijaya')])])->assertOk()
            ->assertSee('<strong>1 karya</strong>', false)
            ->assertSee('Buku B')
            ->assertDontSee('Buku C 2025');

        $this->actingAs($this->admin)->post(route('admin.hki-buku.commit'))->assertOk();
        $this->assertSame(3, Work::query()->count());
    }

    public function test_baris_tanpa_isbn_atau_judul_dilewati_dan_sisanya_masuk(): void
    {
        $this->preview([$this->book([
            $this->bookRow('', 'Tanpa ISBN'),
            $this->bookRow('9786342621002', ''),
            $this->bookRow('9786342621003', 'Buku Valid'),
        ])])->assertOk()
            ->assertSee('ISBN kosong', false)
            ->assertSee('Judul kosong', false);

        $this->actingAs($this->admin)->post(route('admin.hki-buku.commit'))->assertOk();

        $this->assertSame(1, Work::query()->count());
        $this->assertSame('Buku Valid', $this->work('BUKU:9786342621003')->title);
    }

    public function test_kunci_yang_muncul_dua_kali_hanya_diimpor_sekali_dari_baris_pertama(): void
    {
        $this->preview([$this->book([
            $this->bookRow('9786342621158', 'Judul Pertama', 'Andi Wijaya'),
            $this->bookRow('9786342621158', 'Judul Kedua', 'Citra Lestari'),
        ])])->assertOk()
            ->assertSee('Kunci karya muncul dua kali di file', false);

        $this->actingAs($this->admin)->post(route('admin.hki-buku.commit'))->assertOk()
            ->assertSee('1 baris dilewati', false);

        $work = $this->work('BUKU:9786342621158');
        $this->assertSame(1, Work::query()->count());
        $this->assertSame('Judul Pertama', $work->title);
        $this->assertSame([$this->andi->id], $this->authorIds($work));
    }

    public function test_karya_tanpa_dosen_yang_dikenal_tetap_masuk_dengan_teks_penulis_asli(): void
    {
        $this->importNow([$this->book([$this->bookRow(authors: 'Orang Luar Satu; Orang Luar Dua')])])->assertOk();

        $work = $this->work('BUKU:9786342621158');
        $this->assertSame([], $this->authorIds($work));
        $this->assertSame('Orang Luar Satu; Orang Luar Dua', $work->authors_text);
    }

    public function test_nama_kembar_tidak_dipakai_untuk_menautkan(): void
    {
        Fixtures::lecturer('Dewi Sartika', 'dewi-sartika-1');
        Fixtures::lecturer('Dewi Sartika', 'dewi-sartika-2');

        $this->preview([$this->book([$this->bookRow(authors: 'Dewi Sartika; Andi Wijaya')])])->assertOk()
            ->assertSee('Nama kembar', false);

        $this->actingAs($this->admin)->post(route('admin.hki-buku.commit'))->assertOk();
        $this->assertSame([$this->andi->id], $this->authorIds($this->work('BUKU:9786342621158')));
    }

    public function test_file_yang_bukan_ekspor_sinta_ditolak(): void
    {
        $content = $this->sintaContent('Sheet1', ['NO', 'NAMA'], [['Seseorang']]);

        $this->preview([UploadedFile::fake()->createWithContent('lain.xlsx', $content)])
            ->assertRedirect(route('admin.hki-buku.index'))
            ->assertSessionHasErrors('files');

        $this->assertSame([], Storage::disk('local')->files('imports'));
        $this->assertSame(0, Work::query()->count());
    }

    public function test_format_atau_pilihan_file_yang_salah_ditolak(): void
    {
        $this->preview([UploadedFile::fake()->createWithContent('catatan.txt', 'bukan excel')])->assertSessionHasErrors('files.0');
        $this->actingAs($this->admin)->post(route('admin.hki-buku.preview'), [])->assertSessionHasErrors('files');
        $this->assertSame([], Storage::disk('local')->files('imports'));
    }

    public function test_konfirmasi_tanpa_sesi_ditolak_dan_batal_menghapus_file(): void
    {
        $this->actingAs($this->admin)->post(route('admin.hki-buku.commit'))
            ->assertRedirect(route('admin.hki-buku.index'))->assertSessionHasErrors('files');

        $this->preview([$this->book([$this->bookRow()])])->assertOk();
        $this->assertCount(1, Storage::disk('local')->files('imports'));

        $this->actingAs($this->admin)->post(route('admin.hki-buku.cancel'))->assertRedirect(route('admin.hki-buku.index'));
        $this->assertSame([], Storage::disk('local')->files('imports'));
        $this->assertSame(0, Work::query()->count());
    }

    public function test_template_bisa_diunduh_admin_dan_dilindungi(): void
    {
        $this->get(route('admin.hki-buku.template', 'buku'))->assertRedirect(route('login'));

        $this->actingAs($this->admin)->get(route('admin.hki-buku.template', 'buku'))
            ->assertOk()->assertDownload('template-impor-buku-lentera.xlsx');
        $this->actingAs($this->admin)->get(route('admin.hki-buku.template', 'hki'))
            ->assertOk()->assertDownload('template-impor-hki-lentera.xlsx');
        $this->actingAs($this->admin)->get('/admin/hki-buku/template/lainnya')->assertNotFound();
    }

    public function test_halaman_unggah_menaut_ke_kedua_template(): void
    {
        $this->actingAs($this->admin)->get(route('admin.hki-buku.index'))->assertOk()
            ->assertSee(route('admin.hki-buku.template', 'buku'), false)
            ->assertSee(route('admin.hki-buku.template', 'hki'), false);
    }

    public function test_template_kosong_dikenali_sebagai_format_yang_benar_dan_barisnya_tidak_diimpor(): void
    {
        foreach (['buku', 'hki'] as $jenis) {
            $content = (string) file_get_contents(public_path("templates/template-impor-{$jenis}.xlsx"));

            // Baris contoh (NO = CONTOH) dilewati, jadi file dibaca sah tetapi tanpa data.
            $this->preview([UploadedFile::fake()->createWithContent("template-{$jenis}.xlsx", $content)])
                ->assertRedirect(route('admin.hki-buku.index'))
                ->assertSessionHasErrors(['files' => 'File tidak berisi baris data.']);
        }

        $this->assertSame(0, Work::query()->count());
        $this->assertSame([], Storage::disk('local')->files('imports'));
    }

    public function test_impor_tidak_menyentuh_penelitian_dan_pkm(): void
    {
        $this->importNow([$this->book([$this->bookRow()])])->assertOk();

        $this->assertSame(0, Work::query()->whereIn('type', ['RESEARCH', 'PKM'])->count());
    }
}
