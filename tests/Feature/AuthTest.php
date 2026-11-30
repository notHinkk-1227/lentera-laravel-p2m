<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(bool $active = true, string $email = 'admin@kampus.ac.id'): User
    {
        return User::create([
            'name' => 'Admin Uji', 'email' => $email, 'password' => 'rahasia123',
            'role' => Role::Admin, 'is_active' => $active,
        ]);
    }

    public function test_halaman_login_tampil_untuk_tamu(): void
    {
        $this->get('/login')->assertOk()->assertSee('Masuk');
    }

    public function test_admin_login_diarahkan_ke_dasbor_admin(): void
    {
        $user = $this->makeAdmin();

        $this->post('/login', ['email' => $user->email, 'password' => 'rahasia123'])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_kata_sandi_salah_ditolak(): void
    {
        $user = $this->makeAdmin();

        $this->post('/login', ['email' => $user->email, 'password' => 'salah'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_akun_nonaktif_tidak_bisa_login_dengan_pesan_yang_sama(): void
    {
        $user = $this->makeAdmin(active: false);

        $this->post('/login', ['email' => $user->email, 'password' => 'rahasia123'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_admin_yang_sudah_login_membuka_dasbor(): void
    {
        $this->actingAs($this->makeAdmin())
            ->get('/admin')
            ->assertOk()
            ->assertSee('Dasbor');
    }

    public function test_tamu_diarahkan_ke_login_saat_membuka_halaman_admin(): void
    {
        $this->get('/admin')->assertRedirect(route('login'));
    }

    public function test_halaman_dosen_lama_sudah_tidak_ada(): void
    {
        $this->actingAs($this->makeAdmin())->get('/dosen')->assertNotFound();
    }

    public function test_akun_yang_dinonaktifkan_saat_login_langsung_kehilangan_akses(): void
    {
        $user = $this->makeAdmin();
        $this->actingAs($user)->get('/admin')->assertOk();

        $user->update(['is_active' => false]);

        $this->get('/admin')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_logout_mengakhiri_sesi(): void
    {
        $this->actingAs($this->makeAdmin())
            ->post('/logout')
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_percobaan_login_dibatasi_setelah_lima_kali_gagal(): void
    {
        $user = $this->makeAdmin();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'salah']);
        }

        // Percobaan ke-6 ditolak walau kata sandinya benar.
        $this->post('/login', ['email' => $user->email, 'password' => 'rahasia123'])
            ->assertSessionHasErrors('email');

        $this->assertStringContainsString('Terlalu banyak', session('errors')->first('email'));
        $this->assertGuest();
    }
}
