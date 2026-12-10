<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Repositories\FacultyRepository;
use App\Repositories\StudyProgramRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StudyProgramController extends Controller
{
    public function __construct(
        private readonly StudyProgramRepository $programs,
        private readonly FacultyRepository $faculties,
    ) {}

    public function index(): View
    {
        return view('admin.programs.index', [
            'programs' => $this->programs->getAllWithCounts()->groupBy(fn ($p) => $p->faculty->name),
            'faculties' => $this->faculties->getAll(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules(), $this->messages());

        $program = $this->programs->create((int) $data['faculty_id'], $data['name']);

        return redirect()->route('admin.programs.index')->with('success', 'Prodi "'.$program->name.'" ditambahkan.');
    }

    public function edit(int $id): View
    {
        $program = $this->programs->findById($id);
        abort_if($program === null, 404);

        return view('admin.programs.edit', ['program' => $program, 'faculties' => $this->faculties->getAll()]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $program = $this->programs->findById($id);
        abort_if($program === null, 404);

        $data = $request->validate($this->rules($id), $this->messages());

        // Karya dan dosen menyimpan fakultasnya sendiri, jadi prodi yang pindah akan membuat keduanya tidak sesuai.
        if ((int) $data['faculty_id'] !== $program->faculty_id && $this->programs->usageCount($id) > 0) {
            throw ValidationException::withMessages([
                'faculty_id' => 'Prodi ini masih dipakai karya atau dosen, jadi tidak bisa dipindah ke fakultas lain.',
            ]);
        }

        $this->programs->update($program, (int) $data['faculty_id'], $data['name']);

        return redirect()->route('admin.programs.index')->with('success', 'Prodi diperbarui.');
    }

    public function destroy(int $id): RedirectResponse
    {
        abort_if($this->programs->findById($id) === null, 404);

        if ($this->programs->usageCount($id) > 0) {
            return redirect()->route('admin.programs.index')
                ->with('error', 'Prodi ini masih dipakai karya atau dosen, jadi tidak bisa dihapus.');
        }

        $this->programs->delete($id);

        return redirect()->route('admin.programs.index')->with('success', 'Prodi dihapus.');
    }

    /** @return array<string, array<int, mixed>> */
    private function rules(?int $ignoreId = null): array
    {
        return [
            'faculty_id' => ['required', 'integer', 'exists:faculties,id'],
            'name' => ['required', 'string', 'max:150', Rule::unique('study_programs', 'name')->ignore($ignoreId)],
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'faculty_id.required' => 'Fakultas wajib dipilih.',
            'faculty_id.exists' => 'Fakultas yang dipilih tidak ditemukan.',
            'name.required' => 'Nama prodi wajib diisi.',
            'name.unique' => 'Nama prodi sudah ada.',
        ];
    }
}
