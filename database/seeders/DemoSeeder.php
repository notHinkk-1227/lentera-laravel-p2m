<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AuthorType;
use App\Enums\Role;
use App\Models\Author;
use App\Models\Faculty;
use App\Models\LecturerProfile;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Data contoh untuk development lokal. JANGAN dijalankan di staging/production:
 * semua akun memakai kata sandi yang sama dan tertulis di sini.
 * Fakultas dan prodi asli datang dari FacultySeeder (dipanggil di sini agar seeder ini bisa berdiri sendiri).
 */
class DemoSeeder extends Seeder
{
    private const DEV_PASSWORD = 'password123';

    /**
     * Dosen contoh: hanya menjadi PENULIS (data authors), bukan akun. Kolom email dipakai
     * DemoWorkSeeder untuk menautkan karya ke penulisnya.
     *
     * @var array<int, array{prefix:?string, name:string, suffix:?string, email:string, faculty:string}>
     */
    public const DOSEN = [
        ['prefix' => 'Dr.', 'name' => 'Andi Wijaya', 'suffix' => 'M.T.', 'email' => 'andi.wijaya@kampus.ac.id', 'faculty' => 'Teknik'],
        ['prefix' => 'Dr.', 'name' => 'Farah Amelia', 'suffix' => 'M.M.', 'email' => 'farah.amelia@kampus.ac.id', 'faculty' => 'Ekonomi dan Bisnis'],
        ['prefix' => null, 'name' => 'Bayu Prasetyo', 'suffix' => 'M.Si.', 'email' => 'bayu.prasetyo@kampus.ac.id', 'faculty' => 'Ilmu Sosial dan Ilmu Politik'],
        ['prefix' => 'Dr.', 'name' => 'Nadia Putri', 'suffix' => 'M.Pd.', 'email' => 'nadia.putri@kampus.ac.id', 'faculty' => 'Ilmu Budaya'],
        ['prefix' => 'Prof.', 'name' => 'Lestari', 'suffix' => null, 'email' => 'lestari@kampus.ac.id', 'faculty' => 'Sekolah Pascasarjana'],
    ];

    public function run(): void
    {
        $this->call(FacultySeeder::class);
        $faculties = Faculty::query()->get()->keyBy('name');

        User::updateOrCreate(['email' => 'rini.kartika@kampus.ac.id'], [
            'name' => 'Rini Kartika',
            'password' => self::DEV_PASSWORD, // di-hash otomatis oleh cast 'hashed'
            'role' => Role::Admin,
            'is_active' => true,
        ]);

        foreach (self::DOSEN as $dosen) {
            $slug = Str::slug($dosen['name']);
            $author = LecturerProfile::query()->where('slug', $slug)->first()?->author
                ?? Author::create(['name' => $dosen['name'], 'type' => AuthorType::Dosen, 'affiliation' => $dosen['faculty']]);
            LecturerProfile::updateOrCreate(['author_id' => $author->id], [
                'slug' => $slug,
                'study_program_id' => StudyProgram::query()->where('faculty_id', $faculties[$dosen['faculty']]->id)->orderBy('id')->value('id'),
                'title_prefix' => $dosen['prefix'],
                'title_suffix' => $dosen['suffix'],
                'is_public' => true,
            ]);
        }

        $this->command?->info('Seed demo selesai. Admin: rini.kartika@kampus.ac.id, kata sandi: '.self::DEV_PASSWORD);
    }
}
