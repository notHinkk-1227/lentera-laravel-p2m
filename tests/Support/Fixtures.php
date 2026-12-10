<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\AuthorType;
use App\Models\Author;
use App\Models\Faculty;
use App\Models\LecturerProfile;
use App\Models\StudyProgram;

/** Pembuat data uji yang dipakai bersama: dosen = Author bertipe DOSEN + LecturerProfile. */
final class Fixtures
{
    /** Prodi bawaan sebuah fakultas (dibuat bila belum ada), karena fakultas dosen dan karya mengikuti prodi. */
    public static function program(Faculty $faculty, ?string $name = null): StudyProgram
    {
        return StudyProgram::query()->firstOrCreate(
            ['name' => $name ?? 'Prodi '.$faculty->name],
            ['faculty_id' => $faculty->id],
        );
    }

    /**
     * @param  array<string, mixed>  $profile  kolom tambahan lecturer_profiles (mis. scopus_h_index)
     */
    public static function lecturer(string $name, string $slug, bool $public = true, ?Faculty $faculty = null, array $profile = []): Author
    {
        $author = Author::create(['name' => $name, 'type' => AuthorType::Dosen->value]);
        LecturerProfile::create($profile + [
            'author_id' => $author->id,
            'slug' => $slug,
            'is_public' => $public,
            'nidn' => substr(sha1($slug), 0, 10), // NIDN unik per dosen
            'study_program_id' => $faculty === null ? null : self::program($faculty)->id,
        ]);

        return $author->load('lecturerProfile');
    }
}
