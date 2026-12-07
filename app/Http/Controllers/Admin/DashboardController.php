<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\WorkType;
use App\Http\Controllers\Controller;
use App\Repositories\AuthorRepository;
use App\Repositories\WorkRepository;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly WorkRepository $articles,
        private readonly AuthorRepository $authors,
    ) {}

    public function index(): View
    {
        $byType = $this->articles->countPublishedByType();

        return view('admin.dashboard', [
            'summary' => [
                'total' => $this->articles->countPublished(),
                'research' => $byType[WorkType::Research->value] ?? 0,
                'pkm' => $byType[WorkType::Pkm->value] ?? 0,
                'books_hki' => $this->articles->countBooksAndHki(),
            ],
            'lecturers' => $this->authors->lecturerOverview(),
            'recent' => $this->articles->latestPublished(8),
        ]);
    }
}
