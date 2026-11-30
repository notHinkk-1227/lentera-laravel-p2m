<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Faculty;
use App\Models\StudyProgram;
use Illuminate\Database\Seeder;

/**
 * Fakultas dan program studi kampus (data referensi asli, aman untuk semua lingkungan).
 * Aman diulang: memakai updateOrCreate menurut nama. Nama mengikuti data karya 2025
 * (mis. "Ekonomi dan Bisnis", "Sekolah Pascasarjana"); ubah lewat data master bila perlu.
 */
class FacultySeeder extends Seeder
{
    /** @var array<string, array{code:string, programs:array<int, string>}> */
    public const DATA = [
        'Ekonomi dan Bisnis' => ['code' => 'FEB', 'programs' => [
            'Manajemen S1', 'Manajemen D3', 'Akuntansi S1', 'Akuntansi D3', 'Perdagangan Internasional',
            'Creative Business Management', 'Digital Accounting',
        ]],
        'Teknik' => ['code' => 'FT', 'programs' => [
            'Teknik Informatika', 'Sistem Informasi', 'Teknik Industri', 'Teknik Sipil', 'Teknik Mesin', 'Teknik Elektro',
        ]],
        'Ilmu Budaya' => ['code' => 'FIB', 'programs' => ['Bahasa Inggris', 'Bahasa Jepang S1', 'Bahasa Jepang D3']],
        'Desain Komunikasi Visual' => ['code' => 'FDKV', 'programs' => ['Desain Grafis', 'Desain Multimedia']],
        'Ilmu Sosial dan Ilmu Politik' => ['code' => 'FISIP', 'programs' => [
            'Perpustakaan dan Sains Informasi', 'Produksi Film dan Televisi', 'Hukum Bisnis S1',
        ]],
        'Sekolah Pascasarjana' => ['code' => 'Pascasarjana', 'programs' => [
            'Magister Manajemen', 'Magister Akuntansi', 'Doktor Ilmu Manajemen', 'Pendidikan Profesi Akuntansi',
        ]],
    ];

    public function run(): void
    {
        foreach (self::DATA as $name => $data) {
            $faculty = Faculty::updateOrCreate(['name' => $name], ['code' => $data['code']]);

            foreach ($data['programs'] as $program) {
                StudyProgram::updateOrCreate(['name' => $program], ['faculty_id' => $faculty->id]);
            }
        }
    }
}
