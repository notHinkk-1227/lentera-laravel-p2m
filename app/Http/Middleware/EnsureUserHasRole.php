<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Repositories\UserRepository;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pemakaian di route: ->middleware(['auth', 'role:ADMIN']).
 *
 * 1. Akun dicek ke database di SETIAP request: akun yang dinonaktifkan langsung kehilangan akses,
 *    tidak menunggu sesinya habis.
 * 2. Peran yang tidak cocok dialihkan ke halaman utama perannya sendiri. Saat ini hanya ada
 *    peran ADMIN; middleware dipertahankan agar peran baru bisa ditambah tanpa mengubah route.
 */
class EnsureUserHasRole
{
    public function __construct(private readonly UserRepository $users) {}

    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user === null) {
            return redirect()->route('login');
        }

        if (! $this->users->isActive($user->id)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'Akun Anda tidak aktif.']);
        }

        if (! in_array($user->role->value, $roles, true)) {
            return redirect()->route($user->role->homeRoute())
                ->with('error', 'Anda tidak berhak membuka halaman itu.');
        }

        return $next($request);
    }
}
