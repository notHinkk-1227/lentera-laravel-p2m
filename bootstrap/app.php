<?php

use App\Http\Middleware\EnsureUserHasRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureUserHasRole::class,
        ]);

        // Aplikasi berjalan di belakang reverse proxy yang mengakhiri HTTPS lalu meneruskan HTTP ke
        // container. Tanpa ini Laravel mengira request-nya http dan membuat URL http:// yang
        // diblokir browser (Mixed Content). Isi TRUSTED_PROXIES dengan IP proxy (pisahkan koma)
        // bila container bisa dijangkau dari luar proxy; bawaannya '*' (percayai semua).
        $trustedProxies = trim((string) (env('TRUSTED_PROXIES') ?: '*'));
        $middleware->trustProxies(
            at: $trustedProxies === '*' ? '*' : array_map('trim', explode(',', $trustedProxies)),
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
