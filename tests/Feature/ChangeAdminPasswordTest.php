<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

class ChangeAdminPasswordTest extends TestCase
{
    use RefreshDatabase;

    private const OLD_PASSWORD = 'sandi-lama-123';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Admin', 'email' => 'admin@kampus.ac.id', 'password' => self::OLD_PASSWORD, 'role' => Role::Admin,
        ]);
    }

    private function change(string $password, ?string $confirmation = null): PendingCommand
    {
        return $this->artisan('lentera:ganti-password', ['email' => 'admin@kampus.ac.id'])
            ->expectsQuestion('Kata sandi baru', $password)
            ->expectsQuestion('Ulangi kata sandi baru', $confirmation ?? $password);
    }

    public function test_kata_sandi_baru_bisa_dipakai_login_dan_yang_lama_tidak(): void
    {
        $this->change('sandi-baru-yang-panjang')->assertSuccessful();

        $this->post(route('login.attempt'), ['email' => 'admin@kampus.ac.id', 'password' => self::OLD_PASSWORD])->assertSessionHasErrors('email');
        $this->post(route('login.attempt'), ['email' => 'admin@kampus.ac.id', 'password' => 'sandi-baru-yang-panjang'])->assertRedirect(route('admin.dashboard'));
    }

    public function test_kata_sandi_pendek_ditolak(): void
    {
        $this->change('pendek')->assertFailed();

        $this->assertTrue(Hash::check(self::OLD_PASSWORD, $this->admin->fresh()->password));
    }

    public function test_konfirmasi_yang_berbeda_ditolak(): void
    {
        $this->change('sandi-baru-yang-panjang', 'sandi-lain-yang-panjang')->assertFailed();

        $this->assertTrue(Hash::check(self::OLD_PASSWORD, $this->admin->fresh()->password));
    }

    public function test_akun_yang_tidak_ada_ditolak(): void
    {
        $this->artisan('lentera:ganti-password', ['email' => 'tidak-ada@kampus.ac.id'])->assertFailed();
    }
}
