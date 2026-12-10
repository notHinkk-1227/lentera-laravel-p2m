<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kode fakultas boleh kosong, tetapi indeks unik biasa di SQL Server hanya mengizinkan SATU nilai NULL, sehingga
 * fakultas kedua tanpa kode akan ditolak. Indeks diganti menjadi unik bila terisi (filtered index), sama seperti
 * sinta_id dan nidn. MySQL sudah mengizinkan banyak NULL pada indeks unik, jadi di sana tidak ada yang diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        if ($this->allowsManyNullsAlready()) {
            return;
        }

        Schema::table('faculties', function (Blueprint $table): void {
            $table->dropUnique('faculties_code_unique');
        });
        DB::statement('CREATE UNIQUE INDEX faculties_code_unique ON faculties (code) WHERE code IS NOT NULL');
    }

    public function down(): void
    {
        if ($this->allowsManyNullsAlready()) {
            return;
        }

        Schema::table('faculties', function (Blueprint $table): void {
            $table->dropUnique('faculties_code_unique');
        });
        Schema::table('faculties', function (Blueprint $table): void {
            $table->unique('code', 'faculties_code_unique');
        });
    }

    private function allowsManyNullsAlready(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }
};
