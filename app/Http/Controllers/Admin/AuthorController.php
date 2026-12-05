<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\AuthorType;
use App\Http\Controllers\Controller;
use App\Models\Author;
use App\Models\LecturerProfile;
use App\Repositories\AuthorRepository;
use App\Repositories\StudyProgramRepository;
use App\Services\ResearchMatchService;
use App\Services\ScholarIdImportService;
use App\Support\AuthorName;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Kelola data penulis (dosen, mahasiswa, eksternal). NIDN dan data pribadi lain tidak disentuh di sini. */
class AuthorController extends Controller
{
    public function __construct(
        private readonly AuthorRepository $authors,
        private readonly StudyProgramRepository $programs,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:DOSEN,MAHASISWA,EKSTERNAL'],
        ]);

        $authors = $this->authors->paginateForAdmin($filters['q'] ?? null, $filters)->withQueryString();

        return view('admin.authors.index', compact('authors', 'filters'));
    }

    public function create(): View
    {
        return view('admin.authors.form', $this->formData(null));
    }

    public function store(Request $request): RedirectResponse
    {
        $author = $this->authors->create($this->validated($request, null));
        Cache::forget(ResearchMatchService::CACHE_KEY);

        return redirect()->route('admin.authors.index')->with('success', 'Penulis "'.$author->name.'" ditambahkan.');
    }

    public function edit(int $id): View
    {
        $author = $this->authors->findById($id);
        abort_if($author === null, 404);

        return view('admin.authors.form', $this->formData($author));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $author = $this->authors->findById($id);
        abort_if($author === null, 404);

        $data = $this->validated($request, $id);
        if ($author->lecturerProfile !== null) {
            $data['is_public'] = $request->boolean('is_public');
        }

        $this->authors->update($author, $data);
        Cache::forget(ResearchMatchService::CACHE_KEY);

        return redirect()->route('admin.authors.index')->with('success', 'Data penulis diperbarui.');
    }

    public function destroy(int $id): RedirectResponse
    {
        abort_if($this->authors->findById($id) === null, 404);

        if ($this->authors->usageCount($id) > 0) {
            return redirect()->route('admin.authors.index')
                ->with('error', 'Penulis ini masih tercatat di karya, jadi tidak bisa dihapus.');
        }

        $this->authors->delete($id);

        return redirect()->route('admin.authors.index')->with('success', 'Penulis dihapus.');
    }

    /** @return array<string, mixed> */
    private function formData(?Author $author): array
    {
        return [
            'author' => $author,
            'studyPrograms' => $this->programs->getAll()->groupBy(fn ($program) => $program->faculty->name),
            'types' => AuthorType::cases(),
        ];
    }

    /**
     * Fakultas dosen tidak disimpan; ia mengikuti prodinya.
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?int $ignoreId): array
    {
        return $this->validateInput($request, $ignoreId);
    }

    /** @return array<string, mixed> */
    private function validateInput(Request $request, ?int $ignoreId): array
    {
        $scholarInput = trim((string) $request->input('scholar_id'));
        $scholarId = $scholarInput === '' ? null : ScholarIdImportService::extractId($scholarInput);

        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:150',
                // Dibandingkan sebagai nama tanpa gelar/tanda baca, sama seperti pencocokan saat impor.
                function (string $attribute, mixed $value, \Closure $fail) use ($request, $ignoreId): void {
                    $exists = Author::query()
                        ->where('name_key', AuthorName::normalize((string) $value))
                        ->where('type', (string) $request->input('type'))
                        ->when($ignoreId !== null, fn ($q) => $q->where('id', '<>', $ignoreId))
                        ->exists();
                    if ($exists) {
                        $fail('Penulis dengan nama dan tipe yang sama sudah ada.');
                    }
                },
            ],
            'type' => ['required', 'in:DOSEN,MAHASISWA,EKSTERNAL'],
            'affiliation' => ['nullable', 'string', 'max:190'],
            'study_program_id' => ['nullable', 'integer', 'exists:study_programs,id'],
            'title_prefix' => ['nullable', 'string', 'max:30'],
            'title_suffix' => ['nullable', 'string', 'max:100'],
            'sinta_id' => ['nullable', 'string', 'regex:/^\d{1,20}$/', Rule::unique('lecturer_profiles', 'sinta_id')->ignore($ignoreId, 'author_id')],
            'scopus_author_id' => ['nullable', 'string', 'regex:/^\d{1,50}$/', Rule::unique('lecturer_profiles', 'scopus_author_id')->ignore($ignoreId, 'author_id')],
            'scholar_id' => [
                'nullable', 'string', 'max:300',
                function (string $attribute, mixed $value, \Closure $fail) use ($scholarId, $ignoreId): void {
                    if ($scholarId === null) {
                        $fail('ID Google Scholar harus berupa ID profil 12 karakter atau URL profil yang memuat ?user=ID.');
                    } elseif (LecturerProfile::query()->where('scholar_id', $scholarId)->when($ignoreId !== null, fn ($q) => $q->where('author_id', '<>', $ignoreId))->exists()) {
                        $fail('ID Google Scholar ini sudah dipakai dosen lain.');
                    }
                },
            ],
            'academic_rank' => ['nullable', 'string', 'max:100'],
            'education' => ['nullable', 'string', 'max:30'],
        ], [
            'name.required' => 'Nama penulis wajib diisi.',
            'name.unique' => 'Penulis dengan nama dan tipe yang sama sudah ada.',
            'type.required' => 'Tipe penulis wajib dipilih.',
            'type.in' => 'Tipe penulis tidak valid.',
            'study_program_id.exists' => 'Program studi yang dipilih tidak ditemukan.',
            'sinta_id.regex' => 'ID SINTA harus berupa angka.',
            'sinta_id.unique' => 'ID SINTA ini sudah dipakai dosen lain.',
            'scopus_author_id.regex' => 'ID penulis Scopus harus berupa angka.',
            'scopus_author_id.unique' => 'ID penulis Scopus ini sudah dipakai dosen lain.',
        ]);

        // Yang disimpan hanya ID Scholar-nya; bila admin menempelkan URL profil, ID diambil dari URL itu.
        if (array_key_exists('scholar_id', $data) && $data['scholar_id'] !== null) {
            $data['scholar_id'] = $scholarId;
        }

        return $data;
    }
}
