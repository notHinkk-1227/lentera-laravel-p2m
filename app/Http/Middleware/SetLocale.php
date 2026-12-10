<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bahasa situs publik (Indonesia atau Inggris) menurut pilihan pengunjung yang tersimpan di sesi.
 * Hanya dipasang di route publik, jadi panel admin tetap berbahasa Indonesia.
 */
class SetLocale
{
    public const SESSION_KEY = 'locale';

    /** Bahasa yang tersedia; yang pertama adalah bawaan. */
    public const SUPPORTED = ['id', 'en'];

    public function handle(Request $request, Closure $next): Response
    {
        $locale = (string) $request->session()->get(self::SESSION_KEY, '');

        App::setLocale(in_array($locale, self::SUPPORTED, true) ? $locale : (string) config('app.locale'));

        return $next($request);
    }
}
