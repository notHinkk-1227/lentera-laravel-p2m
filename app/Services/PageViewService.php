<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PageViewSubject;
use App\Repositories\PageViewRepository;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Mencatat kunjungan halaman publik. Yang dihitung hanya kunjungan manusia yang wajar:
 * - bukan admin yang sedang login (pratinjau tidak menggembungkan angka),
 * - bukan bot, crawler, atau prefetch peramban,
 * - satu sesi hanya dihitung sekali per halaman dalam DEDUPE_SECONDS, jadi muat ulang tidak menambah.
 * Kunjungan situs (PageViewSubject::Site) dihitung sekali per sesi per DEDUPE_SECONDS, berapa pun
 * halaman yang dibuka; jendelanya dimulai dari kunjungan pertama, bukan dari kunjungan terakhir.
 * Tidak ada IP atau identitas pengunjung yang disimpan.
 */
class PageViewService
{
    public const DEDUPE_SECONDS = 1800;

    /**
     * Batas hari dan bulan statistik situs memakai waktu Indonesia (aplikasi berjalan di UTC, jadi
     * tanpa ini "hari ini" baru berganti pukul 07.00 WIB). Statistik karya dan dosen tetap UTC.
     */
    public const SITE_TIMEZONE = 'Asia/Jakarta';

    private const SESSION_KEY = 'page_views';

    private const BOT_PATTERN = '/bot|crawl|spider|slurp|preview|monitor|curl|wget|python|httpclient|headless|facebookexternalhit/i';

    public function __construct(private readonly PageViewRepository $views) {}

    /** Gagal mencatat tidak boleh merusak halaman: kesalahan dilaporkan, pengunjung tetap dilayani. */
    public function record(PageViewSubject $subject, int $id, Request $request): void
    {
        if (! $this->shouldCount($request) || ! $this->firstInWindow($subject, $id, $request)) {
            return;
        }

        try {
            $this->views->increment($subject, $id, $subject === PageViewSubject::Site ? now(self::SITE_TIMEZONE) : null);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function recordSiteVisit(Request $request): void
    {
        $this->record(PageViewSubject::Site, PageViewSubject::SITE_ID, $request);
    }

    /**
     * Ringkasan kunjungan situs untuk beranda: hari ini, bulan berjalan, total, dan tanggal mulai
     * pencatatan (null bila belum ada kunjungan). Gagal membaca tidak membuat beranda error.
     *
     * @return array{today: int, month: int, total: int, since: CarbonInterface|null}
     */
    public function siteSummary(): array
    {
        try {
            return $this->views->siteSummary(now(self::SITE_TIMEZONE));
        } catch (Throwable $e) {
            report($e);

            return ['today' => 0, 'month' => 0, 'total' => 0, 'since' => null];
        }
    }

    private function shouldCount(Request $request): bool
    {
        if (! $request->isMethod('GET') || Auth::check()) {
            return false;
        }

        $purpose = strtolower((string) ($request->header('Purpose') ?? $request->header('Sec-Purpose') ?? ''));
        if (str_contains($purpose, 'prefetch') || str_contains($purpose, 'prerender')) {
            return false;
        }

        $agent = (string) $request->userAgent();

        return $agent !== '' && preg_match(self::BOT_PATTERN, $agent) !== 1;
    }

    private function firstInWindow(PageViewSubject $subject, int $id, Request $request): bool
    {
        if (! $request->hasSession()) {
            return true;
        }

        $session = $request->session();
        $now = time();
        $viewed = array_filter(
            (array) $session->get(self::SESSION_KEY, []),
            fn ($at): bool => is_int($at) && $now - $at < self::DEDUPE_SECONDS,
        );
        $key = $subject->value.':'.$id;

        $isNew = ! isset($viewed[$key]);
        $viewed[$key] = $isNew ? $now : $viewed[$key];
        $session->put(self::SESSION_KEY, $viewed);

        return $isNew;
    }
}
