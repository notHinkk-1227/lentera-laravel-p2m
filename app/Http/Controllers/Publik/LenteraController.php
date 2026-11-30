<?php

declare(strict_types=1);

namespace App\Http\Controllers\Publik;

use App\Http\Controllers\Controller;
use App\Repositories\FacultyRepository;
use App\Repositories\WorkRepository;
use Illuminate\View\View;

/** Halaman utama katalog LENTERA: karya terbaru dan paling banyak diunduh. */
class LenteraController extends Controller
{
    public function __construct(
        private readonly WorkRepository $articleRepository,
        private readonly FacultyRepository $facultyRepository,
    ) {}

    public function index(): View
    {
        $latest = $this->articleRepository->latestPublished(10);
        $mostDownloaded = $this->articleRepository->mostDownloaded(10);
        $faculties = $this->facultyRepository->getAll();
        $publishedCount = $this->articleRepository->countPublished();

        return view('publik.lentera', compact('latest', 'mostDownloaded', 'faculties', 'publishedCount'));
    }
}
