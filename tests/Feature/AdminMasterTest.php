<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AuthorType;
use App\Enums\Role;
use App\Models\Author;
use App\Models\Faculty;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\Work;
use App\Repositories\WorkRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Kelola data master oleh admin: fakultas, program studi, dan penulis. */
class AdminMasterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Faculty $teknik;

    private StudyProgram $informatika;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Admin Uji', 'email' => 'admin@kampus.ac.id', 'password' => 'rahasia123', 'role' => Role::Admin,
        ]);
        $this->teknik = Faculty::create(['name' => 'Teknik', 'code' => 'FT']);
        $this->informatika = StudyProgram::create(['faculty_id' => $this->teknik->id, 'name' => 'Teknik Informatika']);
    }

    /** Satu karya yang memakai fakultas, prodi, dan penulis tertentu. */
    private function makeArticle(Author $author): Work
    {
        return (new WorkRepository)->create([
            'title' => 'Karya Pemakai', 'year' => 2025, 'created_by' => $this->admin->id,
            'faculty_id' => $this->teknik->id, 'study_program_id' => $this->informatika->id,
            'authors' => [['author_id' => $author->id, 'corresponding' => true]],
        ]);
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        foreach (['admin.faculties.index', 'admin.programs.index', 'admin.authors.index', 'admin.authors.create'] as $name) {
            $this->get(route($name))->assertRedirect(route('login'));
        }
        $this->post(route('admin.faculties.store'), ['name' => 'Fakultas Gelap'])->assertRedirect(route('login'));
        $this->assertNull(Faculty::query()->where('name', 'Fakultas Gelap')->first());
    }

    public function test_menu_data_master_tampil_di_dasbor(): void
    {
        $this->actingAs($this->admin)->get(route('admin.dashboard'))
            ->assertOk()->assertSee('Data master')->assertSee('Program studi')->assertSee('Penulis');
    }

    // ---- Fakultas -------------------------------------------------------------------

    public function test_fakultas_tambah_ubah_dan_validasi_nama_ganda(): void
    {
        $this->actingAs($this->admin)->get(route('admin.faculties.index'))
            ->assertOk()->assertSee('Teknik')->assertSee('FT');

        $this->actingAs($this->admin)->post(route('admin.faculties.store'), ['name' => 'Ilmu Budaya', 'code' => 'FIB'])
            ->assertRedirect(route('admin.faculties.index'))->assertSessionHas('success');
        $budaya = Faculty::query()->where('name', 'Ilmu Budaya')->firstOrFail();
        $this->assertSame('FIB', $budaya->code);

        $this->actingAs($this->admin)->post(route('admin.faculties.store'), ['name' => 'Ilmu Budaya'])
            ->assertSessionHasErrors('name');
        $this->actingAs($this->admin)->post(route('admin.faculties.store'), ['name' => 'Lain', 'code' => 'FIB'])
            ->assertSessionHasErrors('code');

        $this->actingAs($this->admin)->get(route('admin.faculties.edit', $budaya->id))->assertOk()->assertSee('Ubah fakultas');
        $this->actingAs($this->admin)->put(route('admin.faculties.update', $budaya->id), ['name' => 'Ilmu Budaya dan Bahasa', 'code' => ''])
            ->assertRedirect(route('admin.faculties.index'));
        $budaya->refresh();
        $this->assertSame('Ilmu Budaya dan Bahasa', $budaya->name);
        $this->assertNull($budaya->code);

        // Mengubah tanpa mengganti nama sendiri tidak dianggap ganda.
        $this->actingAs($this->admin)->put(route('admin.faculties.update', $this->teknik->id), ['name' => 'Teknik', 'code' => 'FT'])
            ->assertSessionHasNoErrors();
    }

    public function test_fakultas_yang_masih_dipakai_tidak_bisa_dihapus(): void
    {
        $this->actingAs($this->admin)->delete(route('admin.faculties.destroy', $this->teknik->id))
            ->assertRedirect(route('admin.faculties.index'))->assertSessionHas('error');
        $this->assertNotNull(Faculty::query()->find($this->teknik->id));

        $kosong = Faculty::create(['name' => 'Fakultas Kosong']);
        $this->actingAs($this->admin)->delete(route('admin.faculties.destroy', $kosong->id))
            ->assertRedirect(route('admin.faculties.index'))->assertSessionHas('success');
        $this->assertNull(Faculty::query()->find($kosong->id));

        $this->actingAs($this->admin)->delete('/admin/faculties/99999')->assertNotFound();
    }

    // ---- Program studi --------------------------------------------------------------

    public function test_prodi_tambah_ubah_dan_pindah_fakultas(): void
    {
        $ekonomi = Faculty::create(['name' => 'Ekonomi dan Bisnis']);

        $this->actingAs($this->admin)->get(route('admin.programs.index'))
            ->assertOk()->assertSee('Teknik Informatika');

        $this->actingAs($this->admin)->post(route('admin.programs.store'), ['faculty_id' => $ekonomi->id, 'name' => 'Manajemen S1'])
            ->assertRedirect(route('admin.programs.index'))->assertSessionHas('success');
        $manajemen = StudyProgram::query()->where('name', 'Manajemen S1')->firstOrFail();
        $this->assertSame($ekonomi->id, $manajemen->faculty_id);

        $this->actingAs($this->admin)->post(route('admin.programs.store'), ['faculty_id' => $ekonomi->id, 'name' => 'Manajemen S1'])
            ->assertSessionHasErrors('name');
        $this->actingAs($this->admin)->post(route('admin.programs.store'), ['faculty_id' => 99999, 'name' => 'Prodi Hantu'])
            ->assertSessionHasErrors('faculty_id');

        $this->actingAs($this->admin)->put(route('admin.programs.update', $manajemen->id), ['faculty_id' => $this->teknik->id, 'name' => 'Manajemen Industri'])
            ->assertRedirect(route('admin.programs.index'));
        $manajemen->refresh();
        $this->assertSame('Manajemen Industri', $manajemen->name);
        $this->assertSame($this->teknik->id, $manajemen->faculty_id);
    }

    public function test_prodi_yang_dipakai_karya_tidak_bisa_pindah_fakultas(): void
    {
        $ekonomi = Faculty::create(['name' => 'Ekonomi dan Bisnis']);
        $this->makeArticle(Author::create(['name' => 'Penulis Uji', 'type' => AuthorType::Dosen->value]));

        $this->actingAs($this->admin)->put(route('admin.programs.update', $this->informatika->id), ['faculty_id' => $ekonomi->id, 'name' => 'Nama Baru'])
            ->assertSessionHasErrors(['faculty_id' => 'Prodi ini masih dipakai karya atau dosen, jadi tidak bisa dipindah ke fakultas lain.']);

        $this->informatika->refresh();
        $this->assertSame($this->teknik->id, $this->informatika->faculty_id);
        $this->assertSame('Teknik Informatika', $this->informatika->name);
    }

    public function test_prodi_yang_dipakai_karya_tetap_bisa_diganti_nama(): void
    {
        $this->makeArticle(Author::create(['name' => 'Penulis Uji', 'type' => AuthorType::Dosen->value]));

        $this->actingAs($this->admin)->put(route('admin.programs.update', $this->informatika->id), ['faculty_id' => $this->teknik->id, 'name' => 'Informatika'])
            ->assertRedirect(route('admin.programs.index'))->assertSessionHasNoErrors();

        $this->assertSame('Informatika', $this->informatika->refresh()->name);
    }

    public function test_prodi_yang_dipakai_karya_tidak_bisa_dihapus(): void
    {
        $this->makeArticle(Author::create(['name' => 'Penulis Uji', 'type' => AuthorType::Dosen->value]));

        $this->actingAs($this->admin)->delete(route('admin.programs.destroy', $this->informatika->id))
            ->assertRedirect(route('admin.programs.index'))->assertSessionHas('error');
        $this->assertNotNull(StudyProgram::query()->find($this->informatika->id));

        $kosong = StudyProgram::create(['faculty_id' => $this->teknik->id, 'name' => 'Teknik Kosong']);
        $this->actingAs($this->admin)->delete(route('admin.programs.destroy', $kosong->id))->assertSessionHas('success');
        $this->assertNull(StudyProgram::query()->find($kosong->id));
    }

    public function test_daftar_prodi_menampilkan_jumlah_dan_tombol_hapus_hanya_untuk_yang_kosong(): void
    {
        $this->makeArticle(Fixtures::lecturer('Penulis Uji', 'penulis-uji', true, null, ['study_program_id' => $this->informatika->id]));
        $kosong = StudyProgram::create(['faculty_id' => $this->teknik->id, 'name' => 'Teknik Kosong']);

        $response = $this->actingAs($this->admin)->get(route('admin.programs.index'))->assertOk();

        $response->assertViewHas('programs', function ($programs) use ($kosong): bool {
            $items = $programs['Teknik']->keyBy('id');

            // Hitungan dari database bisa berupa teks di SQL Server, jadi dibandingkan sebagai angka.
            return (int) $items[$this->informatika->id]->works_count === 1
                && (int) $items[$this->informatika->id]->lecturers_count === 1
                && (int) $items[$kosong->id]->works_count === 0;
        });
        $response->assertSee('action="'.route('admin.programs.destroy', $kosong->id).'"', false);
        $response->assertDontSee('action="'.route('admin.programs.destroy', $this->informatika->id).'"', false);
    }

    public function test_prodi_yang_dipakai_dosen_tidak_bisa_dihapus_atau_pindah_fakultas(): void
    {
        $ekonomi = Faculty::create(['name' => 'Ekonomi dan Bisnis']);
        Fixtures::lecturer('Dosen Prodi', 'dosen-prodi', true, null, ['study_program_id' => $this->informatika->id]);

        $this->actingAs($this->admin)->delete(route('admin.programs.destroy', $this->informatika->id))
            ->assertRedirect(route('admin.programs.index'))->assertSessionHas('error', 'Prodi ini masih dipakai karya atau dosen, jadi tidak bisa dihapus.');
        $this->assertNotNull(StudyProgram::query()->find($this->informatika->id));

        $this->actingAs($this->admin)->put(route('admin.programs.update', $this->informatika->id), ['faculty_id' => $ekonomi->id, 'name' => 'Teknik Informatika'])
            ->assertSessionHasErrors('faculty_id');
        $this->assertSame($this->teknik->id, $this->informatika->refresh()->faculty_id);
    }

    // ---- Penulis --------------------------------------------------------------------

    public function test_daftar_penulis_bisa_dicari_dan_difilter_tipe(): void
    {
        Author::create(['name' => 'Andi Wijaya', 'type' => AuthorType::Dosen->value]);
        Author::create(['name' => 'Rizky Pratama', 'type' => AuthorType::Mahasiswa->value]);

        $this->actingAs($this->admin)->get(route('admin.authors.index'))
            ->assertOk()->assertSee('Andi Wijaya')->assertSee('Rizky Pratama')->assertSee('2 penulis');

        $this->actingAs($this->admin)->get(route('admin.authors.index', ['q' => 'Rizky']))
            ->assertOk()->assertSee('Rizky Pratama')->assertDontSee('Andi Wijaya');

        $this->actingAs($this->admin)->get(route('admin.authors.index', ['type' => 'DOSEN']))
            ->assertOk()->assertSee('Andi Wijaya')->assertDontSee('Rizky Pratama');
    }

    public function test_penulis_tambah_ubah_dan_nama_tipe_ganda_ditolak(): void
    {
        $this->actingAs($this->admin)->get(route('admin.authors.create'))->assertOk()->assertSee('Tambah penulis');

        $this->actingAs($this->admin)->post(route('admin.authors.store'), [
            'name' => 'Dewi Lestari', 'type' => 'DOSEN',
            'title_prefix' => 'Dr.', 'title_suffix' => 'M.T.', 'affiliation' => 'Teknik',
        ])->assertRedirect(route('admin.authors.index'))->assertSessionHas('success');
        $dewi = Author::query()->where('name', 'Dewi Lestari')->firstOrFail();
        $this->assertSame('Dr.', $dewi->lecturerProfile->title_prefix);
        $this->assertFalse($dewi->lecturerProfile->is_public, 'dosen baru tidak langsung tampil publik');

        // Nama dan tipe sama ditolak, tetapi tipe lain boleh.
        $this->actingAs($this->admin)->post(route('admin.authors.store'), ['name' => 'Dewi Lestari', 'type' => 'DOSEN'])
            ->assertSessionHasErrors('name');
        $this->actingAs($this->admin)->post(route('admin.authors.store'), ['name' => 'Dewi Lestari', 'type' => 'MAHASISWA'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('admin.authors.store'), ['name' => 'Tanpa Tipe'])
            ->assertSessionHasErrors('type');

        // Permintaan gagal di atas menyisakan isian lama di sesi; kosongkan agar halaman ubah tidak memakainya.
        $this->flushSession();
        $this->actingAs($this->admin)->get(route('admin.authors.edit', $dewi->id))->assertOk()->assertSee('Ubah penulis')->assertSee('Dewi Lestari');
        $this->actingAs($this->admin)->put(route('admin.authors.update', $dewi->id), ['name' => 'Dewi Lestari Putri', 'type' => 'DOSEN'])
            ->assertRedirect(route('admin.authors.index'));
        $this->assertSame('Dewi Lestari Putri', $dewi->refresh()->name);
    }

    public function test_prodi_penulis_menentukan_fakultasnya(): void
    {
        $ekonomi = Faculty::create(['name' => 'Ekonomi dan Bisnis']);
        $author = Author::create(['name' => 'Dosen Uji', 'type' => AuthorType::Dosen->value]);

        $this->actingAs($this->admin)->put(route('admin.authors.update', $author->id), [
            'name' => 'Dosen Uji', 'type' => 'DOSEN', 'faculty_id' => $ekonomi->id, 'study_program_id' => $this->informatika->id,
        ])->assertSessionHasNoErrors();

        $profile = $author->refresh()->lecturerProfile;
        $this->assertSame($this->informatika->id, $profile->study_program_id);
        $this->assertSame($this->teknik->id, $profile->faculty->id);

        $this->actingAs($this->admin)->put(route('admin.authors.update', $author->id), [
            'name' => 'Dosen Uji', 'type' => 'DOSEN', 'study_program_id' => 99999,
        ])->assertSessionHasErrors('study_program_id');
    }

    public function test_admin_bisa_menyembunyikan_profil_dosen_yang_punya_slug(): void
    {
        $author = Fixtures::lecturer('Dosen Publik', 'dosen-publik');
        $payload = ['name' => 'Dosen Publik', 'type' => 'DOSEN'];

        $this->actingAs($this->admin)->get(route('admin.authors.edit', $author->id))->assertOk()->assertSee('Tampilkan profil di MAESTRO');

        $this->actingAs($this->admin)->put(route('admin.authors.update', $author->id), $payload)->assertSessionHasNoErrors();
        $this->assertFalse($author->refresh()->lecturerProfile->is_public);
        $this->get(route('maestro.show', 'dosen-publik'))->assertNotFound();

        $this->actingAs($this->admin)->put(route('admin.authors.update', $author->id), $payload + ['is_public' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue($author->refresh()->lecturerProfile->is_public);
    }

    public function test_penulis_tanpa_slug_tidak_bisa_dijadikan_publik(): void
    {
        $author = Author::create(['name' => 'Penulis Biasa', 'type' => AuthorType::Dosen->value]);

        $this->actingAs($this->admin)->get(route('admin.authors.edit', $author->id))->assertOk()->assertDontSee('Tampilkan profil di MAESTRO');
        $this->actingAs($this->admin)->put(route('admin.authors.update', $author->id), ['name' => 'Penulis Biasa', 'type' => 'DOSEN', 'is_public' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertFalse($author->refresh()->lecturerProfile->is_public);
    }

    public function test_penulis_yang_tercatat_di_karya_tidak_bisa_dihapus(): void
    {
        $dipakai = Author::create(['name' => 'Penulis Dipakai', 'type' => AuthorType::Dosen->value]);
        $bebas = Author::create(['name' => 'Penulis Bebas', 'type' => AuthorType::Eksternal->value]);
        $this->makeArticle($dipakai);

        $this->actingAs($this->admin)->delete(route('admin.authors.destroy', $dipakai->id))->assertSessionHas('error');
        $this->assertNotNull(Author::query()->find($dipakai->id));

        $this->actingAs($this->admin)->delete(route('admin.authors.destroy', $bebas->id))->assertSessionHas('success');
        $this->assertNull(Author::query()->find($bebas->id));

        $this->actingAs($this->admin)->get('/admin/authors/99999/edit')->assertNotFound();
    }
}
