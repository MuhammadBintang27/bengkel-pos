<?php

namespace App\Http\Middleware;

use App\Models\Cabang;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pengguna cabang selalu bekerja di cabangnya. Akun pusat hanya melihat: memilih cabang sepemilik lewat header X-Cabang,
 * dan satu-satunya yang boleh diubahnya adalah daftar cabang dan passwordnya sendiri.
 */
class PilihCabang
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user?->isPusat()) {
            return $next($request);
        }

        abort_unless($request->isMethodSafe() || $request->is('api/logout', 'api/ganti-password', 'api/cabang', 'api/cabang/*'),
            403, 'Akun pusat hanya bisa melihat. Perubahan data dilakukan oleh pengguna cabang.');

        $id = (int) $request->header('X-Cabang') ?: Cabang::utamaId();
        abort_unless(Cabang::sepemilik()->contains($id), 403, 'Cabang itu milik pihak lain.');

        return Cabang::pakai($id, fn () => $next($request));
    }
}
