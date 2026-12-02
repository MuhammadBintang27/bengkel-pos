<?php

namespace App\Http\Middleware;

use App\Models\Shift;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/** Transaksi baru dan pembayaran hanya bisa saat ada shift kasir yang terbuka di cabang ini. */
class ShiftTerbuka
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Shift::terbuka()) {
            throw ValidationException::withMessages(['shift' => 'Belum ada shift yang dibuka. Buka shift dulu di menu Transaksi → Shift Kasir.']);
        }

        return $next($request);
    }
}
