<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Schema\Blueprint;

/**
 * Kolom audit wajib standar BTI DEV untuk SEMUA tabel:
 * created_date, created_by, updated_date, updated_by.
 *
 * created_by / updated_by menyimpan users.id (null = sistem, seeder, atau proses tanpa login).
 * Sengaja tanpa foreign key agar tidak membuat siklus dengan tabel users dan tidak memblokir
 * penghapusan akun; kolom audit adalah catatan, bukan relasi bisnis.
 */
final class AuditColumns
{
    public static function add(Blueprint $table): void
    {
        $table->dateTime('created_date')->useCurrent();
        $table->unsignedBigInteger('created_by')->nullable();
        $table->dateTime('updated_date')->useCurrent();
        $table->unsignedBigInteger('updated_by')->nullable();
    }
}
