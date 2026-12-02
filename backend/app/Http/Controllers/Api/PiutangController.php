<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Transaksi;

/** Bon pelanggan yang masih harus ditagih, dari yang paling lama. */
class PiutangController extends Controller
{
    public function index()
    {
        $rows = Transaksi::with(['pelanggan:id,nama,telepon', 'kendaraan:id,plat,merk,tipe'])->where('status', 'lunas')->where('sisa_bon', '>', 0)
            ->orderBy('lunas_at')->get(['id', 'nomor', 'jenis', 'pelanggan_id', 'kendaraan_id', 'total', 'bon', 'sisa_bon', 'lunas_at']);

        return response()->json(['data' => $rows, 'total' => (int) $rows->sum('sisa_bon')]);
    }
}
