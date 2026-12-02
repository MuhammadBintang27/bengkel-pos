<?php

namespace App\Console\Commands;

use App\Models\Jurnal;
use App\Models\Pembelian;
use App\Models\Pencairan;
use App\Models\SaldoMutasi;
use App\Models\StokMutasi;
use App\Models\Transaksi;
use App\Services\JurnalService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Membangun jurnal dari data yang sudah ada sebelum buku besar dipasang. Aman dijalankan berulang:
 * sumber yang sudah punya jurnal dilewati. Nilai persediaan historis memakai HPP sekarang (HPP lama tidak tersimpan),
 * jadi cek "persediaan buku besar vs stok × HPP" di laporan neraca bisa selisih; selisihnya dibereskan dengan jurnal manual.
 * Saldo awal kas dan modal TIDAK dibuat di sini: isi lewat jurnal manual.
 */
class BangunJurnal extends Command
{
    protected $signature = 'akuntansi:bangun';

    protected $description = 'Bangun jurnal buku besar dari data transaksi, pembelian, kasbon, pencairan, dan stok yang sudah ada';

    public function handle(JurnalService $j): int
    {
        $ada = fn (string $tipe, int $id) => Jurnal::where('sumber_tipe', $tipe)->where('sumber_id', $id)->exists();
        $jalan = [];
        $gagal = 0;
        $kerja = function (string $nama, $id, string $tipe, callable $fn) use ($ada, &$jalan, &$gagal) {
            if ($ada($tipe, $id)) {
                return;
            }
            try {
                DB::transaction($fn);
                $jalan[$nama] = ($jalan[$nama] ?? 0) + 1;
            } catch (Throwable $e) {
                $gagal++;
                $this->warn("$nama #$id dilewati: {$e->getMessage()}");
            }
        };

        // jurnal dicatat di cabang asal datanya
        foreach (\App\Models\Cabang::pluck('id') as $cabang) {
            \App\Models\Cabang::pakai($cabang, function () use ($j, $kerja) {
        foreach (StokMutasi::with('sparepart:id,hpp')->whereIn('jenis', ['awal', 'penyesuaian'])->orderBy('id')->get() as $m) {
            $nilai = (int) round($m->qty * ($m->sparepart?->hpp ?? 0));
            $kerja('stok', $m->id, 'stok', fn () => $m->jenis === 'awal'
                ? $j->stokAwal($m->id, $nilai, null, $m->created_at)
                : $j->selisihPersediaan($m->id, $nilai, 'Penyesuaian stok', null, $m->created_at));
        }
        foreach (Transaksi::where('status', 'lunas')->orderBy('lunas_at')->get() as $t) {
            $kerja('penjualan', $t->id, 'transaksi', fn () => $j->penjualan($t, null));
        }
        foreach (\App\Models\Pelunasan::with('transaksi')->orderBy('id')->get() as $p) {
            $kerja('pelunasan', $p->id, 'pelunasan', fn () => $j->pelunasan($p, $p->transaksi, null));
        }
        foreach (Pembelian::where('status', 'diterima')->orderBy('diterima_at')->get() as $p) {
            $kerja('pembelian', $p->id, 'pembelian', function () use ($j, $p) {
                $j->terimaBarang($p, null);
                if ($p->status_bayar === 'lunas') {
                    $j->bayarSupplier($p, null);
                }
            });
        }
        foreach (SaldoMutasi::where('jenis', 'kasbon')->orderBy('id')->get() as $k) {
            $kerja('kasbon', $k->id, 'kasbon', fn () => $j->kasbon($k, null));
        }
        foreach (\App\Models\Retur::orderBy('id')->get() as $r) {
            $kerja('retur', $r->id, 'retur', fn () => $r->jenis === 'pelanggan' ? $j->returPelanggan($r, null) : $j->returSupplier($r, null));
        }
        foreach (\App\Models\Pengeluaran::whereNull('batal_at')->orderBy('id')->get() as $p) {
            $kerja('pengeluaran', $p->id, 'pengeluaran', fn () => $j->pengeluaran($p, null));
        }
        foreach (Pencairan::whereNull('batal_at')->orderBy('id')->get() as $c) {
            $kerja('pencairan', $c->id, 'pencairan', fn () => $j->pencairan($c, null));
        }
            });
        }

        foreach ($jalan as $nama => $n) {
            $this->info("$nama: $n jurnal dibuat");
        }
        $this->line($jalan ? 'Selesai.' : 'Tidak ada yang perlu dibuat.');
        $gagal && $this->error("$gagal sumber gagal dan dilewati (lihat peringatan di atas).");

        return $gagal ? self::FAILURE : self::SUCCESS;
    }
}
