<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\PageViewService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mencatat kunjungan situs untuk halaman publik utama. Dicatat setelah halaman selesai dibuat, supaya
 * hanya respons 200 yang dihitung (bukan 404 atau pengalihan). Beranda mencatat sendiri di controller
 * sebelum membaca angkanya, sehingga middleware ini tidak dipasang di sana.
 */
class RecordSiteVisit
{
    public function __construct(private readonly PageViewService $pageViews) {}

    /** @param  Closure(Request): (Response)  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response->getStatusCode() === Response::HTTP_OK) {
            $this->pageViews->recordSiteVisit($request);
        }

        return $response;
    }
}
