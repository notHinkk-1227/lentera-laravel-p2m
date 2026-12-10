<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PageViewSubject;
use App\Repositories\PageViewRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Mencatat kunjungan halaman publik. Yang dihitung hanya kunjungan manusia yang wajar:
 * - bukan admin yang sedang login (pratinjau tidak menggembungkan angka),
 * - bukan bot, crawler, atau prefetch peramban,
 * - satu sesi hanya dihitung sekali per halaman dalam DEDUPE_SECONDS, jadi muat ulang tidak menambah.
 * Tidak ada IP atau identitas pengunjung yang disimpan.
 */
class PageViewService
{
    public const DEDUPE_SECONDS = 1800;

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
            $this->views->increment($subject, $id);
        } catch (Throwable $e) {
            report($e);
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
