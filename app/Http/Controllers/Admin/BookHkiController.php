<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Work;
use App\Repositories\WorkRepository;
use App\Services\BookHkiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Kelola buku dan HKI: tambah, ubah, dan hapus satu per satu. Untuk banyak sekaligus, pakai impor massal. */
class BookHkiController extends Controller
{
    public function __construct(
        private readonly WorkRepository $works,
        private readonly BookHkiService $service,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'kind' => ['nullable', 'in:BUKU,HKI'],
        ]);

        $items = $this->works->paginateBooksAndHkiForAdmin($filters)->withQueryString();

        return view('admin.book-hki.index', compact('items', 'filters'));
    }

    public function create(): View
    {
        return view('admin.book-hki.form', ['work' => null, 'lecturerNames' => '']);
    }

    public function store(Request $request): RedirectResponse
    {
        [$data, $authorIds] = $this->validated($request);

        $work = $this->service->create($request->user(), $data, $authorIds);

        return redirect()->route('admin.book-hki.index')->with('success', $work->type->label().' "'.$work->title.'" ditambahkan.');
    }

    public function edit(int $id): View
    {
        $work = $this->findOrFail($id);

        return view('admin.book-hki.form', ['work' => $work, 'lecturerNames' => $work->authors->pluck('name')->implode("\n")]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $work = $this->findOrFail($id);
        [$data, $authorIds] = $this->validated($request);

        $this->service->update($work, $data, $authorIds);

        return redirect()->route('admin.book-hki.index')->with('success', 'Data diperbarui.');
    }

    public function destroy(int $id): RedirectResponse
    {
        $this->service->delete($this->findOrFail($id));

        return redirect()->route('admin.book-hki.index')->with('success', 'Data dihapus.');
    }

    private function findOrFail(int $id): Work
    {
        $work = $this->works->findBookOrHkiById($id);
        abort_if($work === null, 404);

        return $work;
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<int, int>} data karya dan id dosen penulis
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'type' => ['required', 'in:BUKU,HKI'],
            'title' => ['required', 'string', 'min:5', 'max:500'],
            'year' => ['required', 'integer', 'between:1990,'.((int) date('Y') + 1)],
            'detail' => ['nullable', 'string', 'max:2000'],
            'authors_text' => ['nullable', 'string', 'max:2000'],
            'lecturers' => ['nullable', 'string', 'max:3000'],
        ], [
            'type.required' => 'Jenis wajib dipilih.',
            'type.in' => 'Jenis harus Buku atau HKI.',
            'title.required' => 'Judul wajib diisi.',
            'title.min' => 'Judul minimal :min karakter.',
            'title.max' => 'Judul maksimal :max karakter.',
            'year.required' => 'Tahun wajib diisi.',
            'year.integer' => 'Tahun tidak valid.',
            'year.between' => 'Tahun harus di antara :min dan :max.',
        ]);

        $lecturers = $this->service->resolveLecturers($data['lecturers'] ?? null);
        $errors = $lecturers['errors'];
        if ($errors === [] && $lecturers['ids'] === [] && blank($data['authors_text'] ?? null)) {
            $errors[] = 'Isi minimal satu dosen penulis atau daftar penulis asli.';
        }
        if ($errors !== []) {
            abort(redirect()->back()->withInput()->withErrors(['lecturers' => $errors]));
        }

        return [$data, $lecturers['ids']];
    }
}
