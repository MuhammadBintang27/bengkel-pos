<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Kendaraan;
use App\Models\Transaksi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Pengingat servis berkala: kendaraan yang servis terakhirnya di cabang ini sudah lama, dan pemiliknya punya nomor telepon. */
class PengingatController extends Controller
{
    public function index(Request $r)
    {
        $d = $r->validate(['hari' => ['nullable', 'integer', 'min:7', 'max:730']]);

        $terakhir = Transaksi::where('jenis', 'servis')->where('status', 'lunas')->whereNotNull('kendaraan_id')
            ->selectRaw('kendaraan_id, max(lunas_at) as terakhir')->groupBy('kendaraan_id');

        // shortcut: 200 yang paling lama dulu; cukup untuk dikirim dalam sehari, sisanya muncul setelah ditandai.
        $rows = DB::table('kendaraans as k')->joinSub($terakhir, 't', 't.kendaraan_id', '=', 'k.id')
            ->join('pelanggans as p', 'p.id', '=', 'k.pelanggan_id')
            ->whereNull('k.deleted_at')->whereNull('p.deleted_at')->whereNotNull('p.telepon')->where('p.telepon', '!=', '')
            ->where('t.terakhir', '<=', now()->subDays($d['hari'] ?? 60))
            // sudah diingatkan sesudah servis terakhir: tidak perlu lagi sampai servis berikutnya
            ->where(fn ($w) => $w->whereNull('k.diingatkan_at')->orWhereColumn('k.diingatkan_at', '<', 't.terakhir'))
            ->orderBy('t.terakhir')->limit(200)
            ->get(['k.id', 'k.plat', 'k.merk', 'k.tipe', 'p.nama', 'p.telepon', 't.terakhir']);

        return response()->json(['data' => $rows]);
    }

    public function tandai(int $id)
    {
        Kendaraan::findOrFail($id)->forceFill(['diingatkan_at' => now()])->save();

        return response()->json(['message' => 'Ditandai sudah diingatkan.']);
    }
}
