<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Akun yang dinonaktifkan owner langsung keluar di permintaan berikutnya. */
class AkunAktif
{
    public function handle(Request $request, Closure $next): Response
    {
        $u = $request->user();
        if ($u && (! $u->aktif || ($u->cabang_id && $u->cabang?->aktif === false))) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            abort(401, 'Akun Anda dinonaktifkan.');
        }

        return $next($request);
    }
}
