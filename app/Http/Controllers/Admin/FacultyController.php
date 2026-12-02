<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Repositories\FacultyRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FacultyController extends Controller
{
    public function __construct(private readonly FacultyRepository $faculties) {}

    public function index(): View
    {
        return view('admin.faculties.index', ['faculties' => $this->faculties->getAllWithCounts()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules(), $this->messages());

        $faculty = $this->faculties->create($data['name'], $data['code'] ?? null);

        return redirect()->route('admin.faculties.index')->with('success', 'Fakultas "'.$faculty->name.'" ditambahkan.');
    }

    public function edit(int $id): View
    {
        $faculty = $this->faculties->findById($id);
        abort_if($faculty === null, 404);

        return view('admin.faculties.edit', compact('faculty'));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $faculty = $this->faculties->findById($id);
        abort_if($faculty === null, 404);

        $data = $request->validate($this->rules($id), $this->messages());
        $this->faculties->update($faculty, $data['name'], $data['code'] ?? null);

        return redirect()->route('admin.faculties.index')->with('success', 'Fakultas diperbarui.');
    }

    public function destroy(int $id): RedirectResponse
    {
        abort_if($this->faculties->findById($id) === null, 404);

        if ($this->faculties->usageCount($id) > 0) {
            return redirect()->route('admin.faculties.index')
                ->with('error', 'Fakultas ini masih punya prodi, penulis, atau karya, jadi tidak bisa dihapus.');
        }

        $this->faculties->delete($id);

        return redirect()->route('admin.faculties.index')->with('success', 'Fakultas dihapus.');
    }

    /** @return array<string, array<int, mixed>> */
    private function rules(?int $ignoreId = null): array
    {
        return [
            'name' => ['required', 'string', 'max:150', Rule::unique('faculties', 'name')->ignore($ignoreId)],
            'code' => ['nullable', 'string', 'max:30', Rule::unique('faculties', 'code')->ignore($ignoreId)],
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'name.required' => 'Nama fakultas wajib diisi.',
            'name.unique' => 'Nama fakultas sudah ada.',
            'code.unique' => 'Singkatan sudah dipakai fakultas lain.',
        ];
    }
}
