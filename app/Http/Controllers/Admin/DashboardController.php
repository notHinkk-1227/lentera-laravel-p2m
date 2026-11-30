<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\WorkType;
use App\Http\Controllers\Controller;
use App\Repositories\WorkRepository;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private readonly WorkRepository $articles) {}

    public function index(): View
    {
        $byType = $this->articles->countPublishedByType();

        return view('admin.dashboard', [
            'summary' => [
                'total' => $this->articles->countPublished(),
                'research' => $byType[WorkType::Research->value] ?? 0,
                'pkm' => $byType[WorkType::Pkm->value] ?? 0,
            ],
            'recent' => $this->articles->latestPublished(5),
        ]);
    }
}
