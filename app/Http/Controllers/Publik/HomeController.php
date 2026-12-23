<?php

declare(strict_types=1);

namespace App\Http\Controllers\Publik;

use App\Enums\WorkType;
use App\Http\Controllers\Controller;
use App\Repositories\MaestroRepository;
use App\Repositories\SdgRepository;
use App\Repositories\WorkRepository;
use App\Services\PageViewService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** Beranda: pintu masuk ke LENTERA (karya) dan MAESTRO (dosen), masing-masing dengan pencarian sendiri. */
class HomeController extends Controller
{
    /** Rentang hari untuk "paling sering dikunjungi" di beranda. */
    public const POPULAR_DAYS = 30;

    private const POPULAR_WORKS = 6;

    private const TOP_LECTURERS = 5;

    public function __construct(
        private readonly WorkRepository $articles,
        private readonly MaestroRepository $maestro,
        private readonly SdgRepository $sdgs,
        private readonly PageViewService $pageViews,
    ) {}

    public function index(Request $request): View
    {
        // Dicatat sebelum angkanya dibaca, supaya pengunjung pertama melihat 1, bukan 0.
        $this->pageViews->recordSiteVisit($request);

        $articlesByType = $this->articles->countPublishedByType();
        $allByType = $this->articles->countAllPublishedByType();

        return view('publik.home', [
            'stats' => [
                'articles' => $this->articles->countPublished(),
                'research' => $articlesByType[WorkType::Research->value] ?? 0,
                'pkm' => $articlesByType[WorkType::Pkm->value] ?? 0,
                'lecturers' => $this->maestro->countPublic(),
                'works' => array_sum($allByType),
                'hki' => $allByType[WorkType::Hki->value] ?? 0,
                'books' => $allByType[WorkType::Buku->value] ?? 0,
            ],
            'sdgs' => $this->sdgs->getAllWithPublishedCounts(),
            'popularDays' => self::POPULAR_DAYS,
            'popular' => $this->popularWorks(),
            'topLecturers' => $this->topLecturers(),
            'siteVisits' => $this->pageViews->siteSummary(),
        ]);
    }

    /**
     * Karya dan klasifikasi fakultas per tab (semua, penelitian, PkM). Bila belum ada kunjungan pada
     * periode itu, daftar karya diganti karya terbaru dan ditandai (fallback) supaya beranda tidak kosong.
     *
     * @return array<string, array{label:string, works:Collection, fallback:bool, faculties:Collection}>
     */
    private function popularWorks(): array
    {
        $since = now()->subDays(self::POPULAR_DAYS)->startOfDay();
        $tabs = ['semua' => [__('Semua'), null], 'penelitian' => [WorkType::Research->label(), WorkType::Research], 'pkm' => [WorkType::Pkm->label(), WorkType::Pkm]];

        $result = [];
        foreach ($tabs as $key => [$label, $type]) {
            $items = $this->articles->mostViewed($type, $since, self::POPULAR_WORKS);
            $fallback = $items->isEmpty();

            $result[$key] = [
                'label' => $label,
                'type' => $type?->value,
                'works' => $fallback ? $this->articles->latestPublished(self::POPULAR_WORKS, $type) : $items,
                'fallback' => $fallback,
                'faculties' => $this->articles->classificationByFaculty($type, $since),
            ];
        }

        return $result;
    }

    /** @return array<string, array{label:string, lecturers:Collection}> */
    private function topLecturers(): array
    {
        $since = now()->subDays(self::POPULAR_DAYS)->startOfDay();

        return [
            'hindex' => ['label' => 'H-Index', 'lecturers' => $this->maestro->top('hindex', self::TOP_LECTURERS)],
            'citations' => ['label' => __('Sitasi'), 'lecturers' => $this->maestro->top('citations', self::TOP_LECTURERS)],
            'views' => ['label' => __('Paling dilihat'), 'lecturers' => $this->maestro->top('views', self::TOP_LECTURERS, $since)],
        ];
    }
}
