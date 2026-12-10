<?php

declare(strict_types=1);

use App\Support\AuditColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengganti migration users bawaan Laravel (hapus 0001_01_01_000000_create_users_table.php).
 * Hanya akun admin (pengelola data). Pengunjung publik tidak punya akun. Tanpa pendaftaran mandiri
 * dan tanpa reset kata sandi lewat email, jadi password_reset_tokens dan sessions bawaan tidak
 * dibuat (SESSION_DRIVER=file).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('email', 190)->unique();
            $table->string('password');
            $table->enum('role', ['ADMIN'])->default('ADMIN');
            $table->boolean('is_active')->default(true);
            AuditColumns::add($table);

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
