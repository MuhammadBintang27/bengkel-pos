<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Pembelian;
use App\Models\Retur;
use App\Models\Transaksi;
use App\Services\ReturService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Retur dari pelanggan dan ke supplier (owner). */
class ReturController extends Controller
{
    public function __construct(private ReturService $svc)
    {
    }

    public function index()
    {
        // shortcut: 100 retur terakhir tanpa halaman; tambah paginasi bila retur sering.
        return response()->json(['data' => Retur::with(['user:id,nama', 'transaksi:id,nomor', 'pembelian:id,nomor,supplier_id', 'pembelian.supplier:id,nama', 'items'])
            ->orderByDesc('id')->limit(100)->get()]);
    }

    /** Baris yang bisa diretur, plus keterangan ke mana uangnya (memotong bon/utang atau dikembalikan). */
    public function sumber(string $jenis, int $id)
    {
        if ($jenis === 'pelanggan') {
            $t = Transaksi::with('spareparts.sparepart.satuanDasar')->where('status', 'lunas')->findOrFail($id);

            return response()->json(['data' => ['nomor' => $t->nomor, 'sisa_bon' => $t->sisa_bon, 'baris' => $this->svc->barisPelanggan($t)]]);
        }
        $p = Pembelian::with('items.sparepart.satuanDasar')->where('status', 'diterima')->findOrFail($id);

        return response()->json(['data' => ['nomor' => $p->nomor, 'tempo' => $p->status_bayar === 'tempo', 'baris' => $this->svc->barisSupplier($p)]]);
    }

    public function store(Request $r)
    {
        $d = $r->validate([
            'jenis' => ['required', Rule::in(['pelanggan', 'supplier'])],
            'sumber_id' => ['required', 'integer'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.id' => ['required', 'integer', 'distinct'],
            'items.*.qty_dasar' => ['required', 'numeric', 'min:0', 'max:999999'],
            'alasan' => ['required', 'string', 'min:3', 'max:255'],
            'sumber' => ['nullable', Rule::in(['laci', 'luar'])],
        ], ['alasan.required' => 'Tulis alasan retur (mis. barang cacat, salah ukuran).']);

        $ret = $d['jenis'] === 'pelanggan'
            ? $this->svc->pelanggan(Transaksi::findOrFail($d['sumber_id']), $d['items'], $d['alasan'], $d['sumber'] ?? null, $r->user())
            : $this->svc->supplier(Pembelian::findOrFail($d['sumber_id']), $d['items'], $d['alasan'], $d['sumber'] ?? null, $r->user());

        return response()->json(['data' => $ret->load('items'), 'message' => "Retur {$ret->nomor} tercatat."], 201);
    }
}
