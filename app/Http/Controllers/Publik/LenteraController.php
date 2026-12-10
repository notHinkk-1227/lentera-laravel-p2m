<?php

declare(strict_types=1);

namespace App\Http\Controllers\Publik;

use App\Http\Controllers\Controller;
use App\Repositories\FacultyRepository;
use App\Repositories\RoadmapRepository;
use App\Repositories\SdgRepository;
use App\Repositories\StudyProgramRepository;
use App\Repositories\WorkRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Halaman LENTERA (Layanan Eksplorasi Penelitian, Teknologi & Pengabdian): ringkasan seluruh data,
 * pencarian dan filter, serta daftar lengkap karya penelitian dan PkM berupa kartu yang bisa
 * diurutkan dan dipaginasi. Pencarian karya hanya ada di sini; pencarian dosen ada di MAESTRO.
 */
class LenteraController extends Controller
{
    public const PER_PAGE_OPTIONS = [12, 24, 48, 96];

    public function __construct(
        private readonly WorkRepository $workRepository,
        private readonly FacultyRepository $facultyRepository,
        private readonly StudyProgramRepository $studyProgramRepository,
        private readonly SdgRepository $sdgRepository,
        private readonly RoadmapRepository $roadmapRepository,
    ) {}

    public function index(Request $request): View
    {
        // Filter yang tidak valid diabaikan (bukan dialihkan), supaya tautan lama tetap terbuka.
        $validator = Validator::make($request->query(), [
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:RESEARCH,PKM'],
            'faculty_id' => ['nullable', 'integer', 'min:1'],
            'study_program_id' => ['nullable', 'integer', 'min:1'],
            'year' => ['nullable', 'integer', 'between:1900,2100'],
            'sdg' => ['nullable', 'integer', 'between:1,17'],
            'roadmap_topic_id' => ['nullable', 'integer', 'min:1'],
            'sort' => ['nullable', Rule::in(WorkRepository::SORTS)],
            'per_page' => ['nullable', 'integer', Rule::in(self::PER_PAGE_OPTIONS)],
        ]);

        $filters = array_filter($validator->valid(), fn ($value): bool => filled($value));
        $perPage = (int) ($filters['per_page'] ?? self::PER_PAGE_OPTIONS[0]);

        $works = $this->workRepository
            ->findPublished(array_merge($filters, ['query' => $filters['q'] ?? null]), $perPage)
            ->withQueryString();

        return view('publik.lentera', [
            'works' => $works,
            'filters' => $filters,
            'invalidFilters' => $validator->errors()->isNotEmpty(),
            'overview' => $this->workRepository->catalogOverview(),
            'faculties' => $this->facultyRepository->getAll(),
            'studyPrograms' => $this->studyProgramRepository->getAll()->groupBy(fn ($program) => $program->faculty->name),
            'years' => $this->workRepository->getPublishedYears(),
            'sdgs' => $this->sdgRepository->getAll(),
            'topics' => $this->roadmapRepository->getTopics(),
            'perPageOptions' => self::PER_PAGE_OPTIONS,
        ]);
    }
}
