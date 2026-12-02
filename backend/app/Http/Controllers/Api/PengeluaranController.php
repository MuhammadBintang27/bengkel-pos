<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ShiftTerbuka;
use App\Models\Pengeluaran;
use App\Services\JurnalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Pengeluaran operasional. Kasir mencatat yang diambil dari laci hari ini; owner boleh dari luar dan tanggal lain, dan membatalkan. */
class PengeluaranController extends Controller
{
    public function index(Request $r)
    {
        $d = $r->validate(['dari' => ['required', 'date'], 'sampai' => ['required', 'date', 'after_or_equal:dari']]);
        // shortcut: paling banyak 500 baris per rentang tanpa halaman; tambah paginasi bila ada bengkel yang mencatat lebih banyak.
        $rows = Pengeluaran::with(['user:id,nama', 'batalUser:id,nama'])->whereBetween('tanggal', [$d['dari'], $d['sampai']])
            ->orderByDesc('tanggal')->orderByDesc('id')->limit(500)->get();

        return response()->json(['data' => $rows, 'total' => (int) $rows->whereNull('batal_at')->sum('jumlah')]);
    }

    public function store(Request $r, JurnalService $jurnal)
    {
        $owner = $r->user()->isOwner();
        $d = $r->validate([
            'kategori' => ['required', 'string', 'max:40'],
            'keterangan' => ['nullable', 'string', 'max:200'],
            'jumlah' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'sumber' => ['required', Rule::in(['laci', 'luar'])],
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
        ], ['kategori.required' => 'Pilih atau tulis jenis pengeluarannya.', 'jumlah.required' => 'Isi jumlah uangnya.', 'jumlah.min' => 'Jumlah harus lebih dari nol.']);
        if (! $owner) {
            // kasir hanya mencatat uang yang diambil dari laci hari ini
            $d = ['tanggal' => today()->toDateString(), 'sumber' => 'laci'] + $d;
        }
        if ($d['sumber'] === 'laci') {
            ShiftTerbuka::pastikan(); // uang laci harus masuk hitungan shift yang sedang berjalan
        }

        $p = DB::transaction(function () use ($d, $r, $jurnal) {
            $p = Pengeluaran::create($d + ['user_id' => $r->user()->id]);
            $jurnal->pengeluaran($p, $r->user());

            return $p;
        });

        return response()->json(['data' => $p, 'message' => 'Pengeluaran tercatat.'], 201);
    }

    public function batal(Request $r, int $id, JurnalService $jurnal)
    {
        $d = $r->validate(['alasan' => ['required', 'string', 'min:3', 'max:255']], ['alasan.required' => 'Tulis alasan pembatalan.']);

        DB::transaction(function () use ($id, $d, $r, $jurnal) {
            $p = Pengeluaran::lockForUpdate()->findOrFail($id);
            if ($p->batal_at) {
                throw ValidationException::withMessages(['alasan' => 'Pengeluaran ini sudah dibatalkan.']);
            }
            $jurnal->balik('pengeluaran', $p->id, "Batal pengeluaran {$p->kategori}", $r->user());
            $p->update(['batal_at' => now(), 'batal_user_id' => $r->user()->id, 'batal_alasan' => $d['alasan']]);
        });

        return response()->json(['message' => 'Pengeluaran dibatalkan.']);
    }
}
