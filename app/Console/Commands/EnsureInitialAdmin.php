<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use App\Repositories\UserRepository;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Membuat akun admin utama dari ADMIN_NAME, ADMIN_EMAIL, dan ADMIN_PASSWORD di .env, supaya deploy tidak perlu
 * membuat akun lewat tinker. Aman dijalankan setiap container start: akun yang emailnya sudah terdaftar tidak
 * diubah sama sekali (kata sandi yang diganti admin setelah login tetap berlaku).
 */
#[Signature('lentera:admin-utama')]
#[Description('Buat akun admin utama dari ADMIN_EMAIL dan ADMIN_PASSWORD di .env bila belum ada')]
class EnsureInitialAdmin extends Command
{
    public function handle(UserRepository $users): int
    {
        $email = trim((string) config('auth.initial_admin.email'));
        if ($email === '') {
            $this->line('ADMIN_EMAIL kosong; akun admin utama tidak dibuat otomatis.');

            return self::SUCCESS;
        }

        if ($users->findByEmail($email) !== null) {
            $this->line("Akun admin utama {$email} sudah ada; tidak diubah.");

            return self::SUCCESS;
        }

        $input = [
            'name' => trim((string) config('auth.initial_admin.name')),
            'email' => $email,
            'password' => (string) config('auth.initial_admin.password'),
        ];
        $validator = Validator::make($input, [
            'name' => ['required', 'max:150'],
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', Password::min(12)],
        ], [
            'name.required' => 'ADMIN_NAME wajib diisi.',
            'email.email' => 'ADMIN_EMAIL bukan alamat email yang valid.',
            'password.required' => 'ADMIN_PASSWORD wajib diisi untuk membuat akun admin utama.',
            'password.min' => 'ADMIN_PASSWORD minimal :min karakter.',
        ]);
        if ($validator->fails()) {
            $this->error('Akun admin utama tidak dibuat: '.$validator->errors()->first());

            return self::FAILURE;
        }

        User::create([...$input, 'role' => Role::Admin, 'is_active' => true]);
        $this->info("Akun admin utama {$email} dibuat. Ganti kata sandinya setelah login pertama, lalu hapus ADMIN_PASSWORD dari .env.");

        return self::SUCCESS;
    }
}
