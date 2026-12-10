<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Data referensi: aman untuk semua lingkungan.
        $this->call([
            FacultySeeder::class,
            StudyProgramAliasSeeder::class,
            SdgSeeder::class,
            RoadmapSeeder::class,
        ]);

        // Akun dan data contoh dengan kata sandi yang diketahui umum: HANYA lokal/testing.
        if (app()->environment('local', 'testing')) {
            $this->call([DemoSeeder::class, DemoWorkSeeder::class]);
        }
    }
}
