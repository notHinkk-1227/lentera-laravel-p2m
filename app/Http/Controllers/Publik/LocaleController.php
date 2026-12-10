<?php

declare(strict_types=1);

namespace App\Http\Controllers\Publik;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Mengganti bahasa situs publik lalu kembali ke halaman sebelumnya. */
class LocaleController extends Controller
{
    public function __invoke(Request $request, string $locale): RedirectResponse
    {
        $request->session()->put(SetLocale::SESSION_KEY, $locale);

        return redirect()->to($this->previousPageOnThisSite($request));
    }

    /** Halaman asal hanya dipakai bila berada di situs ini, supaya tautan ini tidak bisa mengalihkan ke situs lain. */
    private function previousPageOnThisSite(Request $request): string
    {
        $previous = url()->previous();
        $previousHost = parse_url($previous, PHP_URL_HOST);

        return is_string($previousHost) && strcasecmp($previousHost, $request->getHost()) === 0
            ? $previous
            : route('home');
    }
}
