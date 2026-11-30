<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Repositories\UserRepository;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

#[Signature('lentera:ganti-password {email : Email akun admin}')]
#[Description('Ganti kata sandi akun admin (LENTERA tidak punya reset kata sandi lewat email)')]
class ChangeAdminPassword extends Command
{
    public function handle(UserRepository $users): int
    {
        $user = $users->findByEmail((string) $this->argument('email'));
        if ($user === null) {
            $this->error('Akun tidak ditemukan.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Kata sandi baru');
        if ($password !== (string) $this->secret('Ulangi kata sandi baru')) {
            $this->error('Kedua kata sandi tidak sama. Tidak ada yang diubah.');

            return self::FAILURE;
        }

        $validator = Validator::make(['password' => $password], ['password' => ['required', Password::min(12)]], [
            'password.required' => 'Kata sandi wajib diisi.',
            'password.min' => 'Kata sandi minimal :min karakter.',
        ]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first('password'));

            return self::FAILURE;
        }

        $users->updatePassword($user, $password);
        $this->info('Kata sandi diganti.');

        return self::SUCCESS;
    }
}
