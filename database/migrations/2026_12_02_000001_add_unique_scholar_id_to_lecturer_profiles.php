<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Satu profil Google Scholar hanya boleh dimiliki satu dosen. Impor sudah memeriksanya, migrasi ini menjaganya
 * juga di level database (unik bila terisi; banyak dosen boleh belum punya ID Scholar).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('CREATE UNIQUE INDEX lecturer_profiles_scholar_id_unique ON lecturer_profiles (scholar_id)');

            return;
        }

        DB::statement('CREATE UNIQUE INDEX lecturer_profiles_scholar_id_unique ON lecturer_profiles (scholar_id) WHERE scholar_id IS NOT NULL');
    }

    public function down(): void
    {
        $table = DB::getDriverName() === 'sqlsrv' ? 'lecturer_profiles.lecturer_profiles_scholar_id_unique' : 'lecturer_profiles_scholar_id_unique';
        DB::statement(DB::getDriverName() === 'sqlsrv'
            ? 'DROP INDEX lecturer_profiles_scholar_id_unique ON lecturer_profiles'
            : "DROP INDEX {$table}");
    }
};
