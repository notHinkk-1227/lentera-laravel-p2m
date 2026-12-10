<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\User;

class UserRepository
{
    public function findByEmail(string $email): ?User
    {
        return User::query()->where('email', $email)->first();
    }

    public function updatePassword(User $user, string $password): void
    {
        $user->update(['password' => $password]); // di-hash otomatis oleh cast 'hashed'
    }

    /** Dicek di setiap request: akun yang dinonaktifkan langsung kehilangan akses. */
    public function isActive(int $id): bool
    {
        return User::query()->whereKey($id)->where('is_active', true)->exists();
    }
}
