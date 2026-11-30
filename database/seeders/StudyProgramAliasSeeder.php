<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\StudyProgram;
use App\Models\StudyProgramAlias;
use Illuminate\Database\Seeder;

/**
 * Penulisan nama prodi dari SINTA dan ekspor lain => nama prodi di data master. Aman diulang.
 * Nama baru cukup ditambahkan di sini (atau langsung ke tabel study_program_aliases), tanpa mengubah kode impor.
 */
class StudyProgramAliasSeeder extends Seeder
{
    /** @var array<string, array<int, string>> nama prodi master => penulisan lain */
    public const ALIASES = [
        'Manajemen S1' => ['S1 Manajemen'],
        'Manajemen D3' => ['D3 Manajemen'],
        'Akuntansi S1' => ['S1 Akuntansi'],
        'Akuntansi D3' => ['D3 Akuntansi'],
        'Perdagangan Internasional' => ['S1 Perdagangan Internasional'],
        'Teknik Informatika' => ['S1 Teknik Informatika'],
        'Sistem Informasi' => ['S1 Sistem Informasi'],
        'Teknik Industri' => ['S1 Teknik Industri'],
        'Teknik Sipil' => ['S1 Teknik Sipil'],
        'Teknik Mesin' => ['S1 Teknik Mesin'],
        'Teknik Elektro' => ['S1 Teknik Elektro'],
        'Bahasa Inggris' => ['S1 Bahasa Inggris'],
        'Bahasa Jepang S1' => ['S1 Bahasa Jepang'],
        'Bahasa Jepang D3' => ['D3 Bahasa Jepang'],
        'Desain Grafis' => ['D4 Desain Grafis'],
        'Desain Multimedia' => ['D3 Multimedia', 'D3 Multi Media'],
        'Perpustakaan dan Sains Informasi' => ['S1 Perpustakaan dan Sains Informasi'],
        'Produksi Film dan Televisi' => ['D4 Produksi Film dan Televisi'],
        'Hukum Bisnis S1' => ['S1 Hukum Bisnis'],
        'Magister Manajemen' => ['S2 Manajemen'],
        'Magister Akuntansi' => ['S2 Akuntansi'],
        'Doktor Ilmu Manajemen' => ['S3 Manajemen'],
        'Pendidikan Profesi Akuntansi' => ['Profesi Akuntansi', 'Profesi Profesi Akuntan'],
    ];

    public function run(): void
    {
        foreach (self::ALIASES as $program => $aliases) {
            $id = StudyProgram::query()->where('name', $program)->value('id');
            if ($id === null) {
                continue; // prodi master belum ada; jalankan FacultySeeder lebih dulu
            }
            foreach ($aliases as $alias) {
                StudyProgramAlias::updateOrCreate(
                    ['alias_key' => StudyProgramAlias::keyOf($alias)],
                    ['study_program_id' => $id, 'alias' => $alias],
                );
            }
        }
    }
}
