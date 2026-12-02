<?php

declare(strict_types=1);

namespace App\Http\Controllers\Publik;

use App\Http\Controllers\Controller;
use App\Repositories\FacultyRepository;
use App\Repositories\MaestroRepository;
use App\Repositories\RoadmapRepository;
use App\Repositories\SdgRepository;
use App\Repositories\StudyProgramRepository;
use App\Repositories\WorkRepository;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SearchController extends Controller
{
    public function __construct(
        private readonly WorkRepository $articleRepository,
        private readonly FacultyRepository $facultyRepository,
        private readonly StudyProgramRepository $studyProgramRepository,
        private readonly SdgRepository $sdgRepository,
        private readonly RoadmapRepository $roadmapRepository,
        private readonly MaestroRepository $maestroRepository,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'faculty_id' => ['nullable', 'integer', 'min:1'],
            'study_program_id' => ['nullable', 'integer', 'min:1'],
            'year' => ['nullable', 'integer', 'between:1900,2100'],
            'type' => ['nullable', 'in:RESEARCH,PKM'],
            'sdg' => ['nullable', 'integer', 'between:1,17'],
            'roadmap_topic_id' => ['nullable', 'integer', 'min:1'],
            'sort' => ['nullable', 'in:latest,downloads,oldest'],
        ]);

        $articles = $this->articleRepository
            ->findPublished(array_merge($filters, ['query' => $filters['q'] ?? null]))
            ->withQueryString();

        $faculties = $this->facultyRepository->getAll();
        $studyPrograms = $this->studyProgramRepository->getAll()->groupBy(fn ($p) => $p->faculty->name);
        $sdgs = $this->sdgRepository->getAll();
        $topics = $this->roadmapRepository->getTopics();
        $years = $this->articleRepository->getPublishedYears();
        $lecturers = filled($filters['q'] ?? null) ? $this->maestroRepository->searchPublic((string) $filters['q']) : null;

        return view('publik.search', compact('articles', 'filters', 'faculties', 'studyPrograms', 'sdgs', 'topics', 'years', 'lecturers'));
    }
}
