<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Akun admin utama dibuat otomatis saat deploy dari .env, tanpa pernah menimpa akun yang sudah ada. */
class EnsureInitialAdminTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'p2m@widyatama.ac.id';

    private const PASSWORD = 'sandi-awal-yang-panjang';

    private function configureAdmin(?string $email = self::EMAIL, ?string $password = self::PASSWORD): void
    {
        config(['auth.initial_admin' => ['name' => 'Admin P2M', 'email' => $email, 'password' => $password]]);
    }

    public function test_akun_admin_dibuat_dari_env_dan_bisa_dipakai_login(): void
    {
        $this->configureAdmin();

        $this->artisan('lentera:admin-utama')->assertSuccessful();

        $admin = User::query()->where('email', self::EMAIL)->firstOrFail();
        $this->assertSame(Role::Admin, $admin->role);
        $this->assertTrue($admin->is_active);
        $this->post(route('login.attempt'), ['email' => self::EMAIL, 'password' => self::PASSWORD])->assertRedirect(route('admin.dashboard'));
    }

    public function test_akun_yang_sudah_ada_tidak_diubah_saat_deploy_berikutnya(): void
    {
        User::create(['name' => 'Admin Lama', 'email' => self::EMAIL, 'password' => 'sandi-yang-sudah-diganti', 'role' => Role::Admin]);
        $this->configureAdmin();

        $this->artisan('lentera:admin-utama')->assertSuccessful();

        $admin = User::query()->where('email', self::EMAIL)->sole();
        $this->assertSame('Admin Lama', $admin->name);
        $this->assertTrue(Hash::check('sandi-yang-sudah-diganti', $admin->password));
    }

    public function test_tanpa_admin_email_tidak_membuat_akun(): void
    {
        $this->configureAdmin(email: null);

        $this->artisan('lentera:admin-utama')->assertSuccessful();

        $this->assertSame(0, User::query()->count());
    }

    public function test_kata_sandi_kosong_pendek_atau_email_tidak_valid_ditolak(): void
    {
        foreach ([[self::EMAIL, null], [self::EMAIL, 'pendek'], ['bukan-email', self::PASSWORD]] as [$email, $password]) {
            $this->configureAdmin($email, $password);

            $this->artisan('lentera:admin-utama')->assertFailed();
        }

        $this->assertSame(0, User::query()->count());
    }
}
