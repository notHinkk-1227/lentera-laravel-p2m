<?php

declare(strict_types=1);

namespace App\Http\Controllers\Publik;

use App\Enums\PageViewSubject;
use App\Http\Controllers\Controller;
use App\Repositories\WorkRepository;
use App\Services\PageViewService;
use App\Services\SimilarWorkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WorkController extends Controller
{
    public function __construct(
        private readonly WorkRepository $articleRepository,
        private readonly SimilarWorkService $similarService,
        private readonly PageViewService $pageViews,
    ) {}

    /** Hanya karya PUBLISHED yang bisa dibuka; selain itu 404 (FR-PUB-06). */
    public function show(Request $request, int $id): View
    {
        $article = $this->articleRepository->findPublishedById($id);
        abort_if($article === null, 404);

        $this->pageViews->record(PageViewSubject::Work, $article->id, $request);

        $similar = $this->similarService->rank($article, $this->articleRepository->findSimilarCandidates($article));

        return view('publik.article', compact('article', 'similar'));
    }

    /** Hitung unduhan lalu redirect ke tautan karya (LENTERA tidak menyimpan PDF). */
    public function download(int $id): RedirectResponse
    {
        $article = $this->articleRepository->findDownloadInfo($id);
        abort_if($article === null || ! $this->isHttpUrl($article->download_url), 404);

        $this->articleRepository->incrementDownloadCount($id);

        return redirect()->away($article->download_url);
    }

    /** Hanya http(s); skema lain (javascript:, data:, file:) ditolak. */
    private function isHttpUrl(?string $url): bool
    {
        if ($url === null || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        return in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
    }
}
