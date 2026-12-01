<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cabang;
use App\Models\Jurnal;
use App\Models\Pembelian;
use App\Models\Pencairan;
use App\Models\SaldoMutasi;
use App\Models\Transaksi;
use App\Models\Transfer;
use Illuminate\Http\Request;

/** Rekap kas harian: uang masuk dari pelanggan per metode, uang keluar dari laci, dan selisih laci. */
class KasController extends Controller
{
    public function __invoke(Request $r)
    {
        $d = $r->validate(['tanggal' => ['nullable', 'date', 'before_or_equal:today']]);
        // Kasir hanya melihat hari ini; owner boleh memilih tanggal.
        $tanggal = $r->user()->isOwner() ? ($d['tanggal'] ?? today()->format('Y-m-d')) : today()->format('Y-m-d');

        $masuk = Transaksi::where('status', 'lunas')->whereDate('lunas_at', $tanggal)
            ->selectRaw('metode_bayar as metode, count(*) as jumlah, sum(total) as total')->groupBy('metode_bayar')->get()
            ->map(fn ($m) => ['metode' => $m->metode, 'jumlah' => (int) $m->jumlah, 'total' => (int) $m->total])->toBase();

        // Tagihan transfer beda pemilik yang dibayar hari itu: masuk di pengirim, keluar dari laci penerima bila tunai.
        $transfer = fn (string $sisi) => Transfer::where($sisi, Cabang::aktifId())->where('status_bayar', 'lunas')->where('total', '>', 0)->whereDate('dibayar_at', $tanggal)->get();
        foreach ($transfer('dari_cabang_id')->groupBy('metode_bayar') as $metode => $rows) {
            $ada = $masuk->firstWhere('metode', $metode) ?? ['metode' => $metode, 'jumlah' => 0, 'total' => 0];
            $masuk = $masuk->reject(fn ($m) => $m['metode'] === $metode)
                ->push(['metode' => $metode, 'jumlah' => $ada['jumlah'] + $rows->count(), 'total' => $ada['total'] + (int) $rows->sum('total')]);
        }
        $masuk = $masuk->values();

        $keluar = collect()
            ->merge(SaldoMutasi::with('mekanik:id,nama')->where('jenis', 'kasbon')->where('sumber', 'laci')->whereDate('tanggal', $tanggal)->get()
                ->map(fn ($k) => ['jenis' => 'kasbon', 'keterangan' => "Kasbon {$k->mekanik?->nama}", 'jumlah' => -$k->jumlah]))
            ->merge(Pencairan::with('mekanik:id,nama')->where('sumber', 'laci')->whereNull('batal_at')->whereDate('created_at', $tanggal)->get()
                ->map(fn ($c) => ['jenis' => 'pencairan', 'keterangan' => "Pencairan {$c->nomor} ({$c->mekanik?->nama})", 'jumlah' => $c->dibayar]))
            ->merge(Pembelian::with('supplier:id,nama')->where('status', 'diterima')->where('status_bayar', 'lunas')->where('sumber', 'laci')->whereDate('dibayar_at', $tanggal)->get()
                ->map(fn ($p) => ['jenis' => 'supplier', 'keterangan' => "Bayar supplier {$p->supplier?->nama} ({$p->nomor})", 'jumlah' => $p->total]))
            // Prive dari laci (pemilik mengambil uang) juga mengurangi isi laci.
            ->merge(Jurnal::where('sumber_tipe', 'prive')->whereNull('balik_dari')->whereDate('tanggal', $tanggal)
                ->whereHas('baris', fn ($b) => $b->where('kredit', '>', 0)->whereHas('akun', fn ($a) => $a->where('kode', '1101')))->with('baris.akun')->get()
                ->map(fn ($j) => ['jenis' => 'prive', 'keterangan' => $j->keterangan, 'jumlah' => (int) $j->baris->firstWhere('akun.kode', '1101')->kredit]))
            ->merge($transfer('ke_cabang_id')->where('metode_bayar', 'tunai')->toBase()
                ->map(fn ($t) => ['jenis' => 'supplier', 'keterangan' => "Bayar transfer {$t->nomor}", 'jumlah' => $t->total]))
            ->values();

        $tunai = (int) $masuk->where('metode', 'tunai')->sum('total');
        $totalKeluar = (int) $keluar->sum('jumlah');

        return response()->json(['data' => [
            'tanggal' => $tanggal, 'masuk' => $masuk, 'total_masuk' => (int) $masuk->sum('total'),
            'keluar' => $keluar, 'total_keluar' => $totalKeluar,
            // Selisih laci = tunai masuk dikurangi uang keluar dari laci (tanpa saldo awal).
            'tunai_masuk' => $tunai, 'selisih_laci' => $tunai - $totalKeluar,
        ]]);
    }
}
