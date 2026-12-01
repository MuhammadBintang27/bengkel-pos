<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Aplikasi desktop tanpa lisensi sah (masa coba habis): membuat transaksi baru ditolak, selebihnya tetap bisa. */
class Lisensi
{
    public function handle(Request $request, Closure $next)
    {
        abort_if(config('app.lisensi_terkunci'), 403, 'Masa coba habis. Aktifkan lisensi lewat ikon aplikasi di pojok kanan bawah > Lisensi.');

        return $next($request);
    }
}
