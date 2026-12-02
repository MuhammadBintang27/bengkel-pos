<?php

namespace App\Http\Middleware;

use App\Models\Shift;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/** Transaksi baru, pembayaran, dan uang keluar dari laci hanya bisa saat ada shift kasir yang terbuka di cabang ini. */
class ShiftTerbuka
{
    public function handle(Request $request, Closure $next): Response
    {
        self::pastikan();

        return $next($request);
    }

    public static function pastikan(): void
    {
        if (! Shift::terbuka()) {
            throw ValidationException::withMessages(['shift' => 'Belum ada shift yang dibuka. Buka shift dulu di menu Shift Kasir.']);
        }
    }
}
