<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\KasService;
use Illuminate\Http\Request;

/** Rekap kas harian: uang masuk dari pelanggan per metode, uang keluar dari laci, dan selisih laci. */
class KasController extends Controller
{
    public function __invoke(Request $r, KasService $kas)
    {
        $d = $r->validate(['tanggal' => ['nullable', 'date', 'before_or_equal:today']]);
        // Kasir hanya melihat hari ini; owner boleh memilih tanggal.
        $tanggal = $r->user()->isOwner() ? ($d['tanggal'] ?? today()->format('Y-m-d')) : today()->format('Y-m-d');

        $rekap = $kas->rekap(fn ($q, $waktu, $kolomTanggal = null) => $q->whereDate($kolomTanggal ?? $waktu, $tanggal));

        return response()->json(['data' => ['tanggal' => $tanggal] + $rekap]);
    }
}
