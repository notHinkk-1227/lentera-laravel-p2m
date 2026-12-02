<?php

declare(strict_types=1);

namespace App\Http\Controllers\Publik;

use App\Enums\WorkType;
use App\Http\Controllers\Controller;
use App\Repositories\MaestroRepository;
use App\Repositories\SdgRepository;
use App\Repositories\WorkRepository;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** Beranda: pintu masuk ke katalog LENTERA, dosen MAESTRO, dan pencarian. */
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
    ) {}

    public function index(): View
    {
        $articlesByType = $this->articles->countPublishedByType();
        $allByType = $this->articles->countAllPublishedByType();

        return view('publik.home', [
            'stats' => [
                'articles' => $this->articles->countPublished(),
                'research' => $articlesByType[WorkType::Research->value] ?? 0,
                'pkm' => $articlesByType[WorkType::Pkm->value] ?? 0,
                'lecturers' => $this->maestro->countPublic(),
<<<<<<< HEAD
                'works' => array_sum($allByType),
                'hki' => $allByType[WorkType::Hki->value] ?? 0,
                'books' => $allByType[WorkType::Buku->value] ?? 0,
=======
                'hki' => $articlesByType[WorkType::Hki->value] ?? 0,
                'books' => $articlesByType[WorkType::Buku->value] ?? 0,
>>>>>>> c99af6e9db0da06727ab7edb3b881f599c8e753d
            ],
            'sdgs' => $this->sdgs->getAllWithPublishedCounts(),
            'popularDays' => self::POPULAR_DAYS,
            'popular' => $this->popularWorks(),
            'topLecturers' => $this->topLecturers(),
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
        $tabs = ['semua' => ['Semua', null], 'penelitian' => ['Penelitian', WorkType::Research], 'pkm' => ['PkM', WorkType::Pkm]];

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
            'citations' => ['label' => 'Sitasi', 'lecturers' => $this->maestro->top('citations', self::TOP_LECTURERS)],
            'views' => ['label' => 'Paling dilihat', 'lecturers' => $this->maestro->top('views', self::TOP_LECTURERS, $since)],
        ];
    }
}
