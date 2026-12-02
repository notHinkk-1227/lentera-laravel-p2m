<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\AuthorType;
use App\Enums\Region;
use App\Enums\WorkType;
use App\Http\Controllers\Controller;
use App\Models\Work;
use App\Repositories\FacultyRepository;
use App\Repositories\RoadmapRepository;
use App\Repositories\SdgRepository;
use App\Repositories\StudyProgramRepository;
use App\Repositories\WorkRepository;
use App\Services\WorkService;
use App\Support\WorkRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Input karya satuan oleh admin: daftar, tambah, ubah, hapus. Karya yang disimpan langsung terbit. */
class WorkController extends Controller
{
    public function __construct(
        private readonly WorkRepository $articleRepository,
        private readonly FacultyRepository $facultyRepository,
        private readonly StudyProgramRepository $programRepository,
        private readonly SdgRepository $sdgRepository,
        private readonly RoadmapRepository $roadmapRepository,
        private readonly WorkService $articleService,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:RESEARCH,PKM'],
            'faculty_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $articles = $this->articleRepository
            ->paginateForAdmin(null, $filters['q'] ?? null, 20, $filters)
            ->withQueryString();
        $faculties = $this->facultyRepository->getAll();

        return view('admin.articles.index', compact('articles', 'filters', 'faculties'));
    }

    public function create(): View
    {
        return view('admin.articles.form', $this->formData(null) + [
            'article' => null,
            'initial' => $this->initialValues(null),
            'action' => route('admin.articles.store'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $article = $this->articleService->create($request->user(), $this->validatedInput($request));

        return redirect()->route('admin.articles.index')
            ->with('success', 'Karya "'.$article->title.'" tersimpan dan sudah tampil di situs publik.');
    }

    public function edit(int $id): View
    {
        $article = $this->findOrFail($id);

        return view('admin.articles.form', $this->formData($article) + [
            'article' => $article,
            'initial' => $this->initialValues($article),
            'action' => route('admin.articles.update', $article->id),
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $article = $this->findOrFail($id);

        $this->articleService->update($article, $this->validatedInput($request));

        return redirect()->route('admin.articles.index')->with('success', 'Perubahan karya tersimpan.');
    }

    public function destroy(int $id): RedirectResponse
    {
        $article = $this->findOrFail($id);

        if (! $this->articleService->delete($article)) {
            return redirect()->route('admin.articles.index')
                ->with('error', 'Karya ini masih menjadi sumber riset bagi PkM lain, jadi tidak bisa dihapus.');
        }

        return redirect()->route('admin.articles.index')->with('success', 'Karya dihapus.');
    }

    private function findOrFail(int $id): Work
    {
        $article = $this->articleRepository->findById($id);
<<<<<<< HEAD
        // HKI dan buku tidak dikelola di sini; mereka hanya datang dari impor SINTA dan tampil di profil dosen.
=======

        // HKI dan buku tidak dikelola lewat form ini (masuk lewat impor dan hanya dihitung per dosen).
>>>>>>> c99af6e9db0da06727ab7edb3b881f599c8e753d
        abort_if($article === null || ! $article->type->hasDetailPage(), 404);

        return $article;
    }

    /**
     * Validasi, lalu kembalikan urutan baris penulis ke urutan kiriman asli.
     *
     * validate() menyusun ulang array bersarang mengikuti urutan aturan yang diperluas, sehingga
     * baris yang kolomnya berbeda bisa tertukar. Urutan penulis adalah data, jadi urutannya
     * diambil dari input mentah; isinya tetap dari data yang sudah divalidasi.
     *
     * @return array<string, mixed>
     */
    private function validatedInput(Request $request): array
    {
        $input = $request->validate(WorkRules::rules(), WorkRules::messages(), WorkRules::attributes());

        $ordered = [];
        foreach (array_keys((array) $request->input('authors', [])) as $key) {
            if (isset($input['authors'][$key])) {
                $ordered[$key] = $input['authors'][$key];
            }
        }
        $input['authors'] = $ordered;

        return $input;
    }

    /** @return array<string, mixed> */
    private function formData(?Work $article): array
    {
        $themeStreams = [];
        foreach ($this->roadmapRepository->getStreams() as $stream) {
            foreach ($stream->themes as $theme) {
                $themeStreams[$theme->id][] = $stream->id;
            }
        }

        return [
            'faculties' => $this->facultyRepository->getAll(),
            'programs' => $this->programRepository->getAll(),
            'sdgs' => $this->sdgRepository->getAll(),
            'researchTopics' => $this->roadmapRepository->getTopics(WorkType::Research),
            'pkmTopics' => $this->roadmapRepository->getTopics(WorkType::Pkm),
            'themes' => $this->roadmapRepository->getThemes(),
            'themeStreams' => $themeStreams,
            'focusAreas' => $this->roadmapRepository->getPkmFocusAreas(),
            'researchOptions' => $this->articleRepository->getPublishedResearchOptions($article?->id),
            'regions' => Region::cases(),
            'authorTypes' => AuthorType::cases(),
            'maxYear' => (int) date('Y') + 1,
        ];
    }

    /**
     * Nilai awal form: kosong untuk karya baru, atau isi karya untuk ubah.
     *
     * @return array<string, mixed>
     */
    private function initialValues(?Work $article): array
    {
        if ($article === null) {
            return [
                'title' => '', 'abstract' => '', 'year' => (int) date('Y'), 'type' => 'RESEARCH',
                'faculty_id' => null, 'study_program_id' => null, 'venue' => '', 'venue_classification' => '',
                'keywords' => [], 'sdg_numbers' => [], 'roadmap_topic_id' => null,
                'theme_ids' => [], 'pkm_focus_area_ids' => [], 'region' => '', 'partner' => '',
                'source_research_id' => null, 'detail' => '', 'download_url' => '', 'doi' => '', 'scopus_url' => '',
                'scholar_url' => '', 'sinta_url' => '',
                'authors' => [], 'corresponding' => 0,
            ];
        }

        $authors = [];
        $corresponding = 0;
        foreach ($article->authors->values() as $index => $author) {
            $authors[] = [
                'author_id' => $author->id,
                'name' => $author->name,
                'type' => $author->type->value,
                'type_label' => $author->type->label(),
                'affiliation' => (string) $author->affiliation,
            ];
            if ($author->pivot->corresponding) {
                $corresponding = $index;
            }
        }

        return [
            'title' => $article->title, 'abstract' => (string) $article->abstract, 'year' => $article->year,
            'type' => $article->type->value,
            'faculty_id' => $article->studyProgram?->faculty_id, 'study_program_id' => $article->study_program_id,
            'venue' => (string) $article->venue, 'venue_classification' => (string) $article->venue_classification,
            'keywords' => $article->keywords->pluck('keyword')->all(),
            'sdg_numbers' => $article->sdgs->pluck('number')->all(),
            'roadmap_topic_id' => $article->roadmap_topic_id,
            'theme_ids' => $article->themes->pluck('id')->all(),
            'pkm_focus_area_ids' => $article->pkmFocusAreas->pluck('id')->all(),
            'region' => $article->region?->value ?? '', 'partner' => (string) $article->partner,
            'source_research_id' => $article->source_work_id, 'detail' => (string) $article->detail,
            'download_url' => (string) $article->download_url, 'doi' => (string) $article->doi,
            'scopus_url' => (string) $article->scopus_url, 'scholar_url' => (string) $article->scholar_url,
            'sinta_url' => (string) $article->sinta_url,
            'authors' => $authors, 'corresponding' => $corresponding,
        ];
    }
}
