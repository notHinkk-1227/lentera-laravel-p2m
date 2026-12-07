<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Author;
use App\Models\LecturerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Bio, foto, dan statistik indeks dosen yang diisi admin lewat formulir (untuk dosen di luar SINTA). */
class LecturerProfileInputTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->admin = User::create([
            'name' => 'Admin Uji', 'email' => 'admin@kampus.ac.id', 'password' => 'rahasia123', 'role' => Role::Admin,
        ]);
    }

    private function png(string $name = 'foto.png'): UploadedFile
    {
        $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

        return UploadedFile::fake()->createWithContent($name, (string) $bytes);
    }

    /** @param  array<string, mixed>  $override */
    private function input(array $override = []): array
    {
        return array_replace(['name' => 'Dewi Sari', 'type' => 'DOSEN'], $override);
    }

    private function profileOf(string $name): LecturerProfile
    {
        return Author::query()->where('name', $name)->firstOrFail()->lecturerProfile;
    }

    public function test_bio_dan_statistik_disimpan_dan_kosong_berarti_nol(): void
    {
        $this->actingAs($this->admin)->post(route('admin.authors.store'), $this->input([
            'bio' => 'Dosen manajemen inovasi.', 'sinta_score_overall' => '312.5', 'scopus_docs' => '12', 'scopus_h_index' => '', 'gs_citations' => '450',
        ]))->assertRedirect(route('admin.authors.index'));

        $profile = $this->profileOf('Dewi Sari');
        $this->assertSame('Dosen manajemen inovasi.', $profile->bio);
        $this->assertSame(312.5, $profile->sinta_score_overall);
        $this->assertSame(12, $profile->scopus_docs);
        $this->assertSame(0, $profile->scopus_h_index);
        $this->assertSame(450, $profile->gs_citations);
        $this->assertSame(0, $profile->wos_docs);
    }

    public function test_statistik_negatif_atau_bukan_angka_ditolak(): void
    {
        $this->actingAs($this->admin)->post(route('admin.authors.store'), $this->input(['scopus_docs' => '-1', 'gs_docs' => 'banyak', 'sinta_score_3yr' => '-2']))
            ->assertSessionHasErrors(['scopus_docs', 'gs_docs', 'sinta_score_3yr']);
        $this->assertFalse(Author::query()->where('name', 'Dewi Sari')->exists());
    }

    public function test_foto_diunggah_disimpan_di_storage_dan_disajikan_publik(): void
    {
        $this->actingAs($this->admin)->post(route('admin.authors.store'), $this->input(['photo' => $this->png()]))
            ->assertRedirect(route('admin.authors.index'));

        $url = $this->profileOf('Dewi Sari')->photo_url;
        $this->assertStringStartsWith('foto-dosen/', $url);
        Storage::disk('local')->assertExists('lecturer-photos/'.basename($url));

        $this->get('/'.$url)->assertOk()->assertHeader('Cache-Control', 'max-age=86400, public');
    }

    public function test_foto_baru_menggantikan_dan_menghapus_file_lama_lalu_bisa_dihapus(): void
    {
        $this->actingAs($this->admin)->post(route('admin.authors.store'), $this->input(['photo' => $this->png()]));
        $author = Author::query()->where('name', 'Dewi Sari')->firstOrFail();
        $first = basename($author->lecturerProfile->photo_url);

        $this->actingAs($this->admin)->put(route('admin.authors.update', $author->id), $this->input(['photo' => $this->png('baru.png')]))
            ->assertSessionHasNoErrors();
        $second = basename($author->lecturerProfile()->first()->photo_url);
        $this->assertNotSame($first, $second);
        Storage::disk('local')->assertMissing('lecturer-photos/'.$first);
        Storage::disk('local')->assertExists('lecturer-photos/'.$second);

        $this->actingAs($this->admin)->put(route('admin.authors.update', $author->id), $this->input(['remove_photo' => '1']))
            ->assertSessionHasNoErrors();
        $this->assertNull($author->lecturerProfile()->first()->photo_url);
        Storage::disk('local')->assertMissing('lecturer-photos/'.$second);

        // Tanpa unggahan dan tanpa centang hapus, foto yang ada tidak berubah.
        $this->actingAs($this->admin)->put(route('admin.authors.update', $author->id), $this->input(['photo' => $this->png()]));
        $kept = $author->lecturerProfile()->first()->photo_url;
        $this->actingAs($this->admin)->put(route('admin.authors.update', $author->id), $this->input(['bio' => 'Bio baru.']));
        $this->assertSame($kept, $author->lecturerProfile()->first()->photo_url);
    }

    public function test_foto_dari_impor_tidak_dihapus_saat_dikosongkan(): void
    {
        $dosen = Fixtures::lecturer('Andi Wijaya', 'andi-wijaya', true, null, ['sinta_id' => '1001', 'photo_url' => 'images/dosen/andi.jpg']);

        $this->actingAs($this->admin)->put(route('admin.authors.update', $dosen->id), $this->input(['name' => 'Andi Wijaya', 'remove_photo' => '1']))
            ->assertSessionHasNoErrors();

        $this->assertNull($dosen->lecturerProfile()->first()->photo_url);
    }

    public function test_file_foto_yang_salah_ditolak(): void
    {
        $this->actingAs($this->admin)->post(route('admin.authors.store'), $this->input(['photo' => UploadedFile::fake()->createWithContent('a.pdf', '%PDF-1.4 palsu')]))
            ->assertSessionHasErrors('photo');
        $this->actingAs($this->admin)->post(route('admin.authors.store'), $this->input(['photo' => UploadedFile::fake()->create('besar.png', 3000, 'image/png')]))
            ->assertSessionHasErrors('photo');
        $this->assertSame([], Storage::disk('local')->allFiles('lecturer-photos'));
    }

    public function test_foto_tidak_disimpan_untuk_penulis_bukan_dosen(): void
    {
        $this->actingAs($this->admin)->post(route('admin.authors.store'), $this->input(['name' => 'Rina Mahasiswa', 'type' => 'MAHASISWA', 'photo' => $this->png()]))
            ->assertRedirect(route('admin.authors.index'));

        $this->assertSame([], Storage::disk('local')->allFiles('lecturer-photos'));
    }

    public function test_route_foto_menolak_nama_tidak_valid_atau_file_tidak_ada(): void
    {
        $this->get('/foto-dosen/tidak-ada.png')->assertNotFound();
        $this->get('/foto-dosen/..%2F..%2F.env')->assertNotFound();
        $this->get('/foto-dosen/file.php')->assertNotFound();
    }

    public function test_profil_publik_menampilkan_foto_bio_dan_statistik(): void
    {
        $this->actingAs($this->admin)->post(route('admin.authors.store'), $this->input([
            'bio' => 'Bio singkat Dewi untuk profil.', 'scopus_docs' => '12', 'photo' => $this->png(),
        ]));
        $profile = $this->profileOf('Dewi Sari');
        $profile->update(['is_public' => true]);

        $this->get(route('maestro.show', $profile->slug))
            ->assertOk()
            ->assertSee('Bio singkat Dewi untuk profil.')
            ->assertSee(url($profile->photo_url), false);
    }

    public function test_form_menampilkan_bio_foto_dan_statistik(): void
    {
        $this->actingAs($this->admin)->get(route('admin.authors.create'))
            ->assertOk()->assertSee('Bio singkat')->assertSee('name="photo"', false)->assertSee('Statistik indeks')->assertSee('enctype="multipart/form-data"', false);
    }
}
