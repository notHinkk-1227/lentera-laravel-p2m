<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\AuthorType;
use App\Http\Controllers\Controller;
use App\Models\Author;
use App\Models\LecturerProfile;
use App\Repositories\AuthorRepository;
use App\Repositories\StudyProgramRepository;
use App\Services\LecturerPhotoService;
use App\Services\ResearchMatchService;
use App\Services\ScholarIdImportService;
use App\Support\AuthorName;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/** Kelola data penulis (dosen, mahasiswa, eksternal). NIDN dan data pribadi lain tidak disentuh di sini. */
class AuthorController extends Controller
{
    /** Angka statistik dosen yang bisa diisi manual; kolomnya tidak boleh null, jadi kosong berarti 0. */
    private const COUNT_FIELDS = [
        'scopus_docs', 'scopus_citations', 'scopus_h_index', 'gs_docs', 'gs_citations', 'gs_h_index',
        'wos_docs', 'wos_citations', 'wos_h_index', 'garuda_docs',
    ];

    public function __construct(
        private readonly AuthorRepository $authors,
        private readonly StudyProgramRepository $programs,
        private readonly LecturerPhotoService $photos,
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
        $data = $this->validated($request, null);
        if (($data['type'] ?? null) === 'DOSEN') {
            $data = $this->withPhoto($request, $data, null);
        }
        $author = $this->authors->create($data);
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
            $data = $this->withPhoto($request, $data, $author->lecturerProfile->photo_url);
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
        $data = $this->validateInput($request, $ignoreId);
        unset($data['photo']);
        foreach (self::COUNT_FIELDS as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = (int) ($data[$field] ?? 0);
            }
        }

        return $data;
    }

    /**
     * Foto unggahan dipotong persegi dengan wajah di tengah lalu menggantikan foto lama (file lama dihapus bila
     * hasil unggahan sebelumnya); kotak "hapus foto" mengosongkannya sehingga avatar kembali ke inisial.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException bila file berekstensi gambar tetapi isinya tidak bisa dibaca
     */
    private function withPhoto(Request $request, array $data, ?string $current): array
    {
        if ($request->hasFile('photo')) {
            try {
                $data['photo_url'] = $this->photos->store($request->file('photo'));
            } catch (InvalidArgumentException) {
                throw ValidationException::withMessages(['photo' => 'Foto rusak atau tidak bisa dibaca. Coba simpan ulang sebagai JPG.']);
            }
            $this->photos->delete($current);
        } elseif ($request->boolean('remove_photo')) {
            $data['photo_url'] = null;
            $this->photos->delete($current);
        }

        return $data;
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
            'bio' => ['nullable', 'string', 'max:2000'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'sinta_score_overall' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'sinta_score_3yr' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            ...array_fill_keys(self::COUNT_FIELDS, ['nullable', 'integer', 'min:0', 'max:100000000']),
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
            'photo.mimes' => 'Foto harus berformat JPG, PNG, atau WEBP.',
            'photo.max' => 'Ukuran foto maksimal 2 MB.',
            'photo.file' => 'Foto tidak valid.',
            '*.integer' => 'Isian harus berupa bilangan bulat.',
            '*.numeric' => 'Isian harus berupa angka.',
            '*.min' => 'Isian tidak boleh negatif.',
        ]);

        // Yang disimpan hanya ID Scholar-nya; bila admin menempelkan URL profil, ID diambil dari URL itu.
        if (array_key_exists('scholar_id', $data) && $data['scholar_id'] !== null) {
            $data['scholar_id'] = $scholarId;
        }

        return $data;
    }
}
