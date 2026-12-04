<?php

declare(strict_types=1);

namespace App\Http\Controllers\Publik;

use App\Enums\PageViewSubject;
use App\Http\Controllers\Controller;
use App\Models\Work;
use App\Repositories\MaestroRepository;
use App\Repositories\SdgRepository;
use App\Repositories\StudyProgramRepository;
use App\Repositories\WorkRepository;
use App\Services\PageViewService;
use App\Services\ResearchMatchService;
use App\Support\WorkSdgEstimator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Direktori dan profil dosen. Hanya dosen publik yang bisa dibuka. */
class MaestroController extends Controller
{
    public function __construct(
        private readonly MaestroRepository $maestro,
        private readonly WorkRepository $works,
        private readonly StudyProgramRepository $programs,
        private readonly SdgRepository $sdgs,
        private readonly ResearchMatchService $researchMatch,
        private readonly PageViewService $pageViews,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'study_program_id' => ['nullable', 'integer', 'min:1'],
            'sort' => ['nullable', 'in:hindex,citations,score,works,name'],
        ]);
        $sort = $filters['sort'] ?? 'hindex';

        $lecturers = $this->maestro
            ->paginatePublic($filters['q'] ?? null, null, MaestroRepository::PAGE_SIZE, isset($filters['study_program_id']) ? (int) $filters['study_program_id'] : null, $sort)
            ->withQueryString();
        $studyPrograms = $this->programs->getAll()->groupBy(fn ($program) => $program->faculty->name);

        $publicationStats = $this->maestro->publicationStats();

        return view('publik.maestro.index', compact('lecturers', 'filters', 'sort', 'studyPrograms', 'publicationStats'));
    }

    /** Riset Match: dosen yang cocok diajak berkolaborasi dengan dosen ini. */
    public function match(Request $request, string $slug): JsonResponse
    {
        $filters = $request->validate([
            'topics' => ['nullable', 'array', 'max:50'],
            'topics.*' => ['string', 'max:40'],
            'q' => ['nullable', 'string', 'max:100'],
            'kind' => ['nullable', 'in:PKM,RESEARCH'],
            'prodi' => ['nullable', 'string', 'max:150'],
            'new_only' => ['nullable', 'boolean'],
        ]);

        $result = $this->researchMatch->search($slug, $filters);
        abort_if($result === null, 404);

        return response()->json($result);
    }

    /** Halaman Riset Match untuk umum: pilih topik atau kata kunci, lalu lihat dosen yang cocok. */
    public function matchPage(): View
    {
        return view('publik.riset-match');
    }

    /** Pencarian Riset Match untuk umum (JSON), tanpa memilih dosen. */
    public function matchSearch(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'topics' => ['nullable', 'array', 'max:50'],
            'topics.*' => ['string', 'max:40'],
            'q' => ['nullable', 'string', 'max:100'],
            'kind' => ['nullable', 'in:PKM,RESEARCH'],
            'prodi' => ['nullable', 'string', 'max:150'],
        ]);

        return response()->json($this->researchMatch->search(null, $filters));
    }

    public function show(Request $request, string $slug): View
    {
        $lecturer = $this->maestro->findPublicBySlug($slug);
        abort_if($lecturer === null, 404);

        $this->pageViews->record(PageViewSubject::Author, $lecturer->id, $request);

        $works = $this->works->findByAuthor($lecturer->id);

        // Daftar karya di profil memuat penelitian, PkM, HKI, dan buku. Hanya penelitian dan PkM yang
        // punya halaman detail; SDG dan jaringan kolaborasi tetap dihitung dari karya katalog.
        $listing = $works->concat($this->works->findRecordsByAuthor($lecturer->id))
            ->sort(fn (Work $a, Work $b): int => [$b->year, $a->type->value, $a->title] <=> [$a->year, $b->type->value, $b->title])
            ->values();

        return view('publik.maestro.show', [
            'lecturer' => $lecturer,
            'works' => $works,
            'listing' => $listing,
            'stats' => $this->works->statsByAuthor($lecturer->id),
            'years' => WorkRepository::statYears(),
            'collaborators' => $this->works->topCollaborators($lecturer->id),
            'network' => $this->works->networkFor($lecturer),
            'sdgCounts' => WorkSdgEstimator::estimate($works),
            'sdgNames' => $this->sdgs->getAll()->pluck('name', 'number')->all(),
        ]);
    }
}
