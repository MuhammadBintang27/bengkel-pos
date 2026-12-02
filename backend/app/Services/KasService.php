<?php

namespace App\Services;

use App\Models\Cabang;
use App\Models\Jurnal;
use App\Models\Pembelian;
use App\Models\Pelunasan;
use App\Models\Pencairan;
use App\Models\Pengeluaran;
use App\Models\Retur;
use App\Models\SaldoMutasi;
use App\Models\Shift;
use App\Models\Transaksi;
use App\Models\Transfer;
use Closure;
use DateTimeInterface;

/** Uang masuk dari pelanggan per metode dan uang keluar dari laci, untuk rekap harian dan shift kasir. */
class KasService
{
    /** $di($query, $kolomWaktu, $kolomTanggal = null) membatasi tiap sumber data ke periode yang dihitung. */
    public function rekap(Closure $di): array
    {
        // bagian bon belum menjadi uang; uangnya masuk saat bon dibayar (pelunasan)
        $masuk = Transaksi::where('status', 'lunas')->whereColumn('total', '>', 'bon')->tap(fn ($q) => $di($q, 'lunas_at'))
            ->selectRaw('metode_bayar as metode, count(*) as jumlah, sum(total - bon) as total')->groupBy('metode_bayar')->get()
            ->map(fn ($m) => ['metode' => $m->metode, 'jumlah' => (int) $m->jumlah, 'total' => (int) $m->total])->toBase();
        $tambah = function (string $metode, int $jumlah, int $total) use (&$masuk) {
            $ada = $masuk->firstWhere('metode', $metode) ?? ['metode' => $metode, 'jumlah' => 0, 'total' => 0];
            $masuk = $masuk->reject(fn ($m) => $m['metode'] === $metode)
                ->push(['metode' => $metode, 'jumlah' => $ada['jumlah'] + $jumlah, 'total' => $ada['total'] + $total]);
        };

        // Tagihan transfer beda pemilik yang dibayar pada periode itu: masuk di pengirim, keluar dari laci penerima bila tunai.
        $transfer = fn (string $sisi) => Transfer::where($sisi, Cabang::aktifId())->where('status_bayar', 'lunas')->where('total', '>', 0)->tap(fn ($q) => $di($q, 'dibayar_at'))->get();
        foreach ($transfer('dari_cabang_id')->groupBy('metode_bayar') as $metode => $rows) {
            $tambah($metode, $rows->count(), (int) $rows->sum('total'));
        }
        foreach (Pelunasan::query()->tap(fn ($q) => $di($q, 'created_at'))->get()->groupBy('metode') as $metode => $rows) {
            $tambah($metode, $rows->count(), (int) $rows->sum('jumlah'));
        }
        $masuk = $masuk->values();

        $keluar = collect()
            ->merge(SaldoMutasi::with('mekanik:id,nama')->where('jenis', 'kasbon')->where('sumber', 'laci')->tap(fn ($q) => $di($q, 'created_at', 'tanggal'))->get()
                ->map(fn ($k) => ['jenis' => 'kasbon', 'keterangan' => "Kasbon {$k->mekanik?->nama}", 'jumlah' => -$k->jumlah]))
            ->merge(Pencairan::with('mekanik:id,nama')->where('sumber', 'laci')->whereNull('batal_at')->tap(fn ($q) => $di($q, 'created_at'))->get()
                ->map(fn ($c) => ['jenis' => 'pencairan', 'keterangan' => "Pencairan {$c->nomor} ({$c->mekanik?->nama})", 'jumlah' => $c->dibayar]))
            ->merge(Pembelian::with('supplier:id,nama')->where('status', 'diterima')->where('status_bayar', 'lunas')->where('sumber', 'laci')->tap(fn ($q) => $di($q, 'dibayar_at'))->get()
                ->map(fn ($p) => ['jenis' => 'supplier', 'keterangan' => "Bayar supplier {$p->supplier?->nama} ({$p->nomor})", 'jumlah' => $p->total]))
            ->merge(Pengeluaran::where('sumber', 'laci')->whereNull('batal_at')->tap(fn ($q) => $di($q, 'created_at', 'tanggal'))->get()
                ->map(fn ($p) => ['jenis' => 'pengeluaran', 'keterangan' => $p->kategori.($p->keterangan ? ": {$p->keterangan}" : ''), 'jumlah' => $p->jumlah]))
            // retur pelanggan mengeluarkan uang dari laci; uang kembali dari supplier justru menambah laci (keluar negatif)
            ->merge(Retur::where('sumber', 'laci')->where('tunai', '>', 0)->tap(fn ($q) => $di($q, 'created_at'))->get()
                ->map(fn ($r) => $r->jenis === 'pelanggan'
                    ? ['jenis' => 'retur', 'keterangan' => "Uang retur {$r->nomor}", 'jumlah' => $r->tunai]
                    : ['jenis' => 'retur', 'keterangan' => "Uang kembali dari supplier ({$r->nomor})", 'jumlah' => -$r->tunai]))
            // Prive dari laci (pemilik mengambil uang) juga mengurangi isi laci.
            ->merge(Jurnal::where('sumber_tipe', 'prive')->whereNull('balik_dari')->tap(fn ($q) => $di($q, 'created_at', 'tanggal'))
                ->whereHas('baris', fn ($b) => $b->where('kredit', '>', 0)->whereHas('akun', fn ($a) => $a->where('kode', '1101')))->with('baris.akun')->get()
                ->map(fn ($j) => ['jenis' => 'prive', 'keterangan' => $j->keterangan, 'jumlah' => (int) $j->baris->firstWhere('akun.kode', '1101')->kredit]))
            ->merge($transfer('ke_cabang_id')->where('metode_bayar', 'tunai')->toBase()
                ->map(fn ($t) => ['jenis' => 'supplier', 'keterangan' => "Bayar transfer {$t->nomor}", 'jumlah' => $t->total]))
            ->values();

        $tunai = (int) $masuk->where('metode', 'tunai')->sum('total');
        $totalKeluar = (int) $keluar->sum('jumlah');

        return [
            'masuk' => $masuk, 'total_masuk' => (int) $masuk->sum('total'), 'keluar' => $keluar, 'total_keluar' => $totalKeluar,
            // Selisih laci = tunai masuk dikurangi uang keluar dari laci (tanpa saldo awal).
            'tunai_masuk' => $tunai, 'selisih_laci' => $tunai - $totalKeluar,
        ];
    }

    /** Kas selama satu shift, ditambah uang yang seharusnya ada di laci. */
    public function shift(Shift $s, DateTimeInterface $sampai): array
    {
        // shortcut: dibatasi menurut waktu, jadi uang yang dikembalikan karena membatalkan transaksi dari shift
        // sebelumnya tidak terhitung (muncul sebagai selisih kurang); catat pengembalian sebagai uang keluar bila sering terjadi.
        $kas = $this->rekap(fn ($q, $waktu) => $q->whereBetween($waktu, [$s->dibuka_at, $sampai]));

        return $kas + ['seharusnya' => $s->modal_awal + $kas['selisih_laci']];
    }
}
