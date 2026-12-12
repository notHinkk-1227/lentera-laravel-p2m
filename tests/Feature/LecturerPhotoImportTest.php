<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\LecturerProfile;
use App\Models\User;
use App\Support\PortraitCropper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Fixtures;
use Tests\TestCase;
use ZipArchive;

/** Foto dosen: impor massal dari ZIP (nama file = ID SINTA) dan pemotongan persegi dengan wajah di tengah. */
class LecturerPhotoImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $zipPath;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->admin = User::create(['name' => 'Admin Uji', 'email' => 'admin@kampus.ac.id', 'password' => 'rahasia123', 'role' => Role::Admin]);
        $this->zipPath = sys_get_temp_dir().'/foto-'.uniqid().'.zip';
    }

    protected function tearDown(): void
    {
        @unlink($this->zipPath);

        parent::tearDown();
    }

    /**
     * Foto studio tiruan: latar abu-abu gelap polos dengan "kepala" terang berbentuk lingkaran.
     */
    private function studioPortrait(int $width = 427, int $height = 640, int $headCenterX = 213, int $headTop = 80, int $headRadius = 60): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 60, 60, 60));
        $skin = (int) imagecolorallocate($image, 230, 190, 160);
        imagefilledellipse($image, $headCenterX, $headTop + $headRadius, $headRadius * 2, $headRadius * 2, $skin);

        ob_start();
        imagejpeg($image, null, 95);

        return (string) ob_get_clean();
    }

    /** @param  array<string, string>  $files  nama di dalam ZIP => isi */
    private function zipUpload(array $files): UploadedFile
    {
        $zip = new ZipArchive;
        $zip->open($this->zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($files as $name => $contents) {
            $zip->addFromString($name, $contents);
        }
        $zip->close();

        return UploadedFile::fake()->createWithContent('foto-dosen.zip', (string) file_get_contents($this->zipPath));
    }

    private function photoOf(string $sintaId): ?string
    {
        return LecturerProfile::query()->where('sinta_id', $sintaId)->value('photo_url');
    }

    public function test_pratinjau_tidak_menyimpan_dan_konfirmasi_memasang_foto_sesuai_id_sinta(): void
    {
        Fixtures::lecturer('Feri Sulianta', 'feri-sulianta', true, null, ['sinta_id' => '5979661']);
        Fixtures::lecturer('Fitrah Rumaisa', 'fitrah-rumaisa', true, null, ['sinta_id' => '6002887']);
        $upload = $this->zipUpload([
            'PROFIL MAESTRO DOSEN/5979661.jpg' => $this->studioPortrait(),
            'PROFIL MAESTRO DOSEN/6002887.JPG' => $this->studioPortrait(),
        ]);

        $this->actingAs($this->admin)->post(route('admin.import.preview'), ['kind' => 'foto', 'file' => $upload])
            ->assertOk()->assertSee('Feri Sulianta (SINTA 5979661)')->assertSee('Impor 2 foto');
        $this->assertNull($this->photoOf('5979661'));
        $this->assertSame([], Storage::disk('local')->allFiles('lecturer-photos'));

        $this->actingAs($this->admin)->post(route('admin.import.commit'))->assertOk()->assertSee('berhasil diimpor');

        foreach (['5979661', '6002887'] as $sintaId) {
            $url = (string) $this->photoOf($sintaId);
            $this->assertStringStartsWith('foto-dosen/', $url);
            $stored = Storage::disk('local')->get('lecturer-photos/'.basename($url));
            $this->assertSame([PortraitCropper::SIZE, PortraitCropper::SIZE, IMAGETYPE_JPEG], array_slice((array) getimagesizefromstring((string) $stored), 0, 3));
        }
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
    }

    public function test_foto_lama_unggahan_diganti_dan_filenya_dihapus(): void
    {
        Storage::disk('local')->put('lecturer-photos/lama-123.jpg', 'foto lama');
        Fixtures::lecturer('Feri Sulianta', 'feri-sulianta', true, null, ['sinta_id' => '5979661', 'photo_url' => 'foto-dosen/lama-123.jpg']);

        $this->actingAs($this->admin)->post(route('admin.import.preview'), ['kind' => 'foto', 'file' => $this->zipUpload(['5979661.png' => $this->studioPortrait()])])
            ->assertOk()->assertSee('Menggantikan foto yang sudah ada');
        $this->actingAs($this->admin)->post(route('admin.import.commit'))->assertOk();

        $this->assertNotSame('foto-dosen/lama-123.jpg', $this->photoOf('5979661'));
        Storage::disk('local')->assertMissing('lecturer-photos/lama-123.jpg');
    }

    public function test_file_bermasalah_dilewati_dan_foto_lain_tetap_masuk(): void
    {
        Fixtures::lecturer('Feri Sulianta', 'feri-sulianta', true, null, ['sinta_id' => '5979661']);
        Fixtures::lecturer('Fitrah Rumaisa', 'fitrah-rumaisa', true, null, ['sinta_id' => '6002887']);
        $upload = $this->zipUpload([
            '5979661.jpg' => $this->studioPortrait(),
            'cadangan/5979661.jpg' => $this->studioPortrait(),
            '9999999.jpg' => $this->studioPortrait(),
            'Fitrah Rumaisa.jpg' => $this->studioPortrait(),
            '6002887.jpg' => 'bukan gambar',
            '6002887.gif' => 'GIF89a',
            '__MACOSX/._5979661.jpg' => 'metadata mac',
            'Thumbs.db' => 'cache windows',
        ]);

        $this->actingAs($this->admin)->post(route('admin.import.preview'), ['kind' => 'foto', 'file' => $upload])
            ->assertOk()
            ->assertSee('sudah ada di file 5979661.jpg')
            ->assertSee('Tidak ada dosen ber-ID SINTA 9999999')
            ->assertSee('Nama file harus ID SINTA dosen saja')
            ->assertSee('File rusak atau bukan gambar')
            ->assertSee('Format harus JPG, PNG, atau WEBP')
            ->assertDontSee('metadata mac')
            ->assertSee('Impor 1 foto');
        $this->actingAs($this->admin)->post(route('admin.import.commit'))->assertOk();

        $this->assertNotNull($this->photoOf('5979661'));
        $this->assertNull($this->photoOf('6002887'));
    }

    public function test_file_selain_zip_atau_zip_rusak_ditolak(): void
    {
        $this->actingAs($this->admin)->post(route('admin.import.preview'), ['kind' => 'foto', 'file' => UploadedFile::fake()->create('foto.rar', 10)])
            ->assertSessionHasErrors('file');

        $this->actingAs($this->admin)->post(route('admin.import.preview'), ['kind' => 'foto', 'file' => UploadedFile::fake()->createWithContent('foto.zip', 'bukan zip')])
            ->assertRedirect(route('admin.import.index', ['jenis' => 'foto']))
            ->assertSessionHasErrors('file');
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
    }

    public function test_kepala_yang_tidak_di_tengah_foto_dipindah_ke_tengah_potongan(): void
    {
        // Kepala di kiri atas foto (pusat x = 150 dari lebar 427), latar polos.
        $photo = imagecreatefromstring($this->studioPortrait(headCenterX: 150, headTop: 120));
        [$x, $y, $side] = (new PortraitCropper)->cropBox($photo);

        $headCenterInCrop = (150 - $x) / $side;
        $headTopInCrop = (120 - $y) / $side;
        $this->assertEqualsWithDelta(0.5, $headCenterInCrop, 0.05);
        $this->assertEqualsWithDelta(0.13, $headTopInCrop, 0.05);
        $this->assertSame(290, $side);
    }

    public function test_foto_tanpa_latar_polos_dipotong_dari_bagian_atas_tengah(): void
    {
        $photo = imagecreatetruecolor(400, 800);
        for ($y = 0; $y < 800; $y += 4) {
            imageline($photo, 0, $y, 399, $y, (int) imagecolorallocate($photo, ($y * 7) % 256, ($y * 3) % 256, ($y * 5) % 256));
        }

        [$x, $y, $side] = (new PortraitCropper)->cropBox($photo);

        $this->assertSame((int) round((400 - $side) / 2), $x);
        $this->assertLessThan(800 * 0.1, $y);
    }

    public function test_unggahan_satu_per_satu_juga_dipotong_persegi_dan_foto_rusak_ditolak_rapi(): void
    {
        $author = Fixtures::lecturer('Feri Sulianta', 'feri-sulianta', true, null, ['sinta_id' => '5979661']);
        $input = ['name' => 'Feri Sulianta', 'type' => 'DOSEN'];

        $this->actingAs($this->admin)->put(route('admin.authors.update', $author->id), [...$input, 'photo' => UploadedFile::fake()->createWithContent('feri.jpg', $this->studioPortrait())])
            ->assertRedirect(route('admin.authors.index'));
        $stored = Storage::disk('local')->get('lecturer-photos/'.basename((string) $this->photoOf('5979661')));
        $this->assertSame([PortraitCropper::SIZE, PortraitCropper::SIZE], array_slice((array) getimagesizefromstring((string) $stored), 0, 2));

        $this->actingAs($this->admin)->put(route('admin.authors.update', $author->id), [...$input, 'photo' => UploadedFile::fake()->createWithContent('rusak.jpg', "\xFF\xD8\xFF rusak")])
            ->assertSessionHasErrors('photo');
    }
}
