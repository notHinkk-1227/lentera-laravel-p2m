<?php

declare(strict_types=1);

namespace App\Enums;

enum Role: string
{
    case Admin = 'ADMIN';

    /** Nama route halaman utama tiap peran. */
    public function homeRoute(): string
    {
        return match ($this) {
            self::Admin => 'admin.dashboard',
        };
    }
}
