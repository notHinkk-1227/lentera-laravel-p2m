<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\StudyProgram;
use Illuminate\Database\Eloquent\Collection;

class StudyProgramRepository
{
    /** Semua prodi beserta fakultasnya, diurutkan menurut fakultas lalu nama prodi. */
    public function getAll(): Collection
    {
        return StudyProgram::query()->with('faculty')
            ->join('faculties', 'faculties.id', '=', 'study_programs.faculty_id')
            ->orderBy('faculties.name')->orderBy('study_programs.name')
            ->select('study_programs.*')->get();
    }

    /** Untuk halaman kelola prodi: tiap prodi dengan jumlah karya dan dosennya. */
    public function getAllWithCounts(): Collection
    {
        // select() harus sebelum withCount(), karena select() membuang kolom hitungan yang sudah ditambahkan.
        return StudyProgram::query()->select('study_programs.*')->with('faculty')->withCount(['works', 'lecturers'])
            ->join('faculties', 'faculties.id', '=', 'study_programs.faculty_id')
            ->orderBy('faculties.name')->orderBy('study_programs.name')
            ->get();
    }

    public function getByFaculty(int $facultyId): Collection
    {
        return StudyProgram::query()->where('faculty_id', $facultyId)->orderBy('name')->get();
    }

    public function findById(int $id): ?StudyProgram
    {
        return StudyProgram::query()->with('faculty')->find($id);
    }

    /** Tidak peka huruf besar/kecil, apa pun collation database-nya. */
    public function findByName(string $name): ?StudyProgram
    {
        return StudyProgram::query()->with('faculty')
            ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))])->first();
    }

    public function create(int $facultyId, string $name): StudyProgram
    {
        return StudyProgram::create(['faculty_id' => $facultyId, 'name' => trim($name)]);
    }

    public function update(StudyProgram $program, int $facultyId, string $name): StudyProgram
    {
        $program->update(['faculty_id' => $facultyId, 'name' => trim($name)]);

        return $program;
    }

    /** Jumlah karya dan dosen yang masih memakai prodi ini; prodi yang dipakai tidak boleh dihapus. */
    public function usageCount(int $id): int
    {
        $program = StudyProgram::query()->withCount(['works', 'lecturers'])->find($id);

        return $program === null ? 0 : $program->works_count + $program->lecturers_count;
    }

    public function delete(int $id): void
    {
        StudyProgram::query()->whereKey($id)->delete();
    }
}
