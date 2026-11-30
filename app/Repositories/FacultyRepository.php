<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Faculty;
use Illuminate\Database\Eloquent\Collection;

class FacultyRepository
{
    public function getAll(): Collection
    {
        return Faculty::query()->orderBy('name')->get();
    }

    /** Untuk halaman kelola fakultas: jumlah prodi, penulis, dan karya per fakultas. */
    public function getAllWithCounts(): Collection
    {
        return Faculty::query()->withCount(['studyPrograms', 'lecturers', 'works'])->orderBy('name')->get();
    }

    public function findById(int $id): ?Faculty
    {
        return Faculty::query()->find($id);
    }

    /** Tidak peka huruf besar/kecil, apa pun collation database-nya. */
    public function findByName(string $name): ?Faculty
    {
        return Faculty::query()->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))])->first();
    }

    public function create(string $name, ?string $code = null): Faculty
    {
        return Faculty::create(['name' => trim($name), 'code' => $code === null || trim($code) === '' ? null : trim($code)]);
    }

    public function update(Faculty $faculty, string $name, ?string $code): Faculty
    {
        $faculty->update(['name' => trim($name), 'code' => $code === null || trim($code) === '' ? null : trim($code)]);

        return $faculty;
    }

    /** Jumlah prodi, penulis, dan karya yang masih memakai fakultas ini; fakultas yang dipakai tidak boleh dihapus. */
    public function usageCount(int $id): int
    {
        $faculty = Faculty::query()->withCount(['studyPrograms', 'lecturers', 'works'])->find($id);

        return $faculty === null ? 0 : $faculty->study_programs_count + $faculty->lecturers_count + $faculty->works_count;
    }

    public function delete(int $id): void
    {
        Faculty::query()->whereKey($id)->delete();
    }
}
