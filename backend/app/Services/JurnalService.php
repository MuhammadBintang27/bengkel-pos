<?php

namespace App\Services;

use App\Models\Akun;
use App\Models\Jurnal;
use App\Models\Pembelian;
use App\Models\Pelunasan;
use App\Models\Pencairan;
use App\Models\Pengeluaran;
use App\Models\Retur;
use App\Models\SaldoMutasi;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Buku besar double-entry. Satu-satunya pintu tulis jurnal: tiap jurnal wajib seimbang (debit = kredit), kalau tidak
 * dilempar LogicException sehingga transaksi bisnis yang memanggilnya ikut dibatalkan (tidak ada uang/stok yang "bocor").
 * Jurnal tidak pernah diubah atau dihapus; kesalahan dikoreksi dengan jurnal pembalik (balik()).
 *
 * Akun: 1101 Kas Laci, 1102 Bank/QRIS, 1201 Persediaan, 1301 Piutang Kasbon, 2101 Utang Usaha, 2201 Utang Komisi,
 * 3101 Modal, 4101 Pendapatan Jasa, 4102 Pendapatan Sparepart, 5101 HPP, 5201 Beban Komisi, 5301 Selisih Persediaan,
 * 5401 Beban Operasional, 1303 Piutang Pelanggan (bon).
 */
class JurnalService
{
    /** @param  array<int, array{0: string, 1: int, 2: int}>  $baris  [kode akun, debit, kredit]; baris bernilai 0 dibuang. Null bila semua nol. */
    public function catat(string $sumberTipe, ?int $sumberId, string $keterangan, array $baris, ?User $user = null, $tanggal = null): ?Jurnal
    {
        $baris = array_values(array_filter($baris, fn ($b) => $b[1] > 0 || $b[2] > 0));
        if (! $baris) {
            return null;
        }
        if (array_sum(array_column($baris, 1)) !== array_sum(array_column($baris, 2))) {
            throw new LogicException("Jurnal tidak seimbang: $keterangan");
        }

        $akun = Akun::whereIn('kode', array_unique(array_column($baris, 0)))->pluck('id', 'kode');
        $j = Jurnal::create([
            'tanggal' => $tanggal ? Carbon::parse($tanggal)->toDateString() : today()->toDateString(),
            'keterangan' => $keterangan, 'sumber_tipe' => $sumberTipe, 'sumber_id' => $sumberId, 'user_id' => $user?->id,
        ]);
        foreach ($baris as [$kode, $debit, $kredit]) {
            if (! isset($akun[$kode])) {
                throw new LogicException("Akun $kode tidak ada.");
            }
            $j->baris()->create(['akun_id' => $akun[$kode], 'debit' => $debit, 'kredit' => $kredit]);
        }

        return $j;
    }

    /** Batalkan semua jurnal sebuah sumber yang belum dibalik, dengan jurnal pembalik (debit/kredit ditukar). */
    public function balik(string $sumberTipe, int $sumberId, string $keterangan, ?User $user = null): void
    {
        $sudah = Jurnal::whereNotNull('balik_dari')->pluck('balik_dari');
        $asal = Jurnal::with('baris.akun')->where('sumber_tipe', $sumberTipe)->where('sumber_id', $sumberId)
            ->whereNull('balik_dari')->whereNotIn('id', $sudah)->get();

        foreach ($asal as $j) {
            $b = Jurnal::create(['tanggal' => today()->toDateString(), 'keterangan' => $keterangan, 'sumber_tipe' => $sumberTipe, 'sumber_id' => $sumberId, 'balik_dari' => $j->id, 'user_id' => $user?->id]);
            foreach ($j->baris as $x) {
                $b->baris()->create(['akun_id' => $x->akun_id, 'debit' => $x->kredit, 'kredit' => $x->debit]);
            }
        }
    }

    private function kas(?string $sumberAtauMetode, bool $metode = false): string
    {
        return ($metode ? $sumberAtauMetode === 'tunai' : $sumberAtauMetode === 'laci') ? '1101' : '1102';
    }

    // ---------------------------------------------------------------- peristiwa bisnis

    /** Transaksi ditutup: pendapatan, HPP (persediaan keluar), dan komisi mekanik (utang komisi). Bagian bon menjadi piutang. */
    public function penjualan(Transaksi $t, ?User $user): ?Jurnal
    {
        return $this->catat('transaksi', $t->id, "Penjualan {$t->nomor}", [
            [$this->kas($t->metode_bayar, true), (int) $t->total - (int) $t->bon, 0],
            ['1303', (int) $t->bon, 0],
            ['4101', 0, (int) $t->total_jasa],
            ['4102', 0, (int) $t->total_sparepart],
            ['5101', (int) $t->total_hpp, 0], ['1201', 0, (int) $t->total_hpp],
            ['5201', (int) $t->total_komisi, 0], ['2201', 0, (int) $t->total_komisi],
        ], $user, $t->lunas_at);
    }

    /** Pembayaran bon: piutang pelanggan berkurang, kas bertambah. */
    public function pelunasan(Pelunasan $p, Transaksi $t, ?User $user): ?Jurnal
    {
        return $this->catat('pelunasan', $p->id, "Pelunasan bon {$t->nomor}", [[$this->kas($p->metode, true), $p->jumlah, 0], ['1303', 0, $p->jumlah]], $user, $p->created_at);
    }

    /** Retur dari pelanggan: pendapatan sparepart berkurang, uang kembali atau bon terpotong, barang kembali ke persediaan. */
    public function returPelanggan(Retur $r, ?User $user): ?Jurnal
    {
        return $this->catat('retur', $r->id, "Retur {$r->nomor}", [
            ['4102', $r->total, 0], [$this->kas($r->sumber), 0, $r->tunai], ['1303', 0, $r->potong],
            ['1201', $r->hpp, 0], ['5101', 0, $r->hpp],
        ], $user, $r->created_at);
    }

    /** Retur ke supplier: persediaan berkurang senilai harga beli; utang tempo terpotong atau uangnya kembali. */
    public function returSupplier(Retur $r, ?User $user): ?Jurnal
    {
        return $this->catat('retur', $r->id, "Retur ke supplier {$r->nomor}", [
            ['2101', $r->potong, 0], [$this->kas($r->sumber), $r->tunai, 0], ['1201', 0, $r->total],
        ], $user, $r->created_at);
    }

    /** Barang diterima dari supplier: persediaan bertambah, utang usaha bertambah. */
    public function terimaBarang(Pembelian $p, ?User $user): ?Jurnal
    {
        return $this->catat('pembelian', $p->id, "Terima barang {$p->nomor}", [['1201', (int) $p->total, 0], ['2101', 0, (int) $p->total]], $user, $p->diterima_at);
    }

    /** Pembayaran ke supplier: utang berkurang, kas/bank berkurang. */
    public function bayarSupplier(Pembelian $p, ?User $user): ?Jurnal
    {
        return $this->catat('pembelian', $p->id, "Bayar supplier {$p->nomor}", [['2101', (int) $p->total, 0], [$this->kas($p->sumber), 0, (int) $p->total]], $user, $p->dibayar_at);
    }

    /** Kasbon mekanik: piutang bertambah, kas berkurang. */
    public function kasbon(SaldoMutasi $m, ?User $user): ?Jurnal
    {
        $n = -(int) $m->jumlah;

        return $this->catat('kasbon', $m->id, 'Kasbon mekanik', [['1301', $n, 0], [$this->kas($m->sumber), 0, $n]], $user, $m->tanggal);
    }

    /** Pencairan komisi: utang komisi lunas; dibayar tunai/transfer, sisanya memotong piutang kasbon. */
    public function pencairan(Pencairan $c, ?User $user): ?Jurnal
    {
        return $this->catat('pencairan', $c->id, "Pencairan {$c->nomor}", [
            ['2201', (int) $c->total_komisi - (int) $c->total_koreksi, 0],
            [$this->kas($c->sumber), 0, (int) $c->dibayar],
            ['1301', 0, (int) $c->total_kasbon],
        ], $user, $c->created_at);
    }

    /** Stok awal master: persediaan bertambah, lawannya modal pemilik. */
    public function stokAwal(int $mutasiId, int $nilai, ?User $user, $tanggal = null): ?Jurnal
    {
        return $this->catat('stok', $mutasiId, 'Stok awal', [['1201', $nilai, 0], ['3101', 0, $nilai]], $user, $tanggal);
    }

    /** Selisih nilai persediaan (hitung fisik atau koreksi HPP): positif menambah persediaan, negatif jadi beban selisih. */
    public function selisihPersediaan(int $mutasiId, int $nilai, string $keterangan, ?User $user, $tanggal = null): ?Jurnal
    {
        return $this->catat('stok', $mutasiId, $keterangan, [
            ['1201', max($nilai, 0), max(-$nilai, 0)],
            ['5301', max(-$nilai, 0), max($nilai, 0)],
        ], $user, $tanggal);
    }

    /** Pengeluaran operasional: beban bertambah, kas (laci atau luar) berkurang. */
    public function pengeluaran(Pengeluaran $p, ?User $user): ?Jurnal
    {
        return $this->catat('pengeluaran', $p->id, "Pengeluaran {$p->kategori}", [['5401', $p->jumlah, 0], [$this->kas($p->sumber), 0, $p->jumlah]], $user, $p->tanggal);
    }

    /** Prive: pemilik mengambil uang untuk keperluan pribadi. Mengurangi ekuitas dan kas (laci atau luar). */
    public function prive(int $jumlah, string $sumber, string $keterangan, User $user, $tanggal = null): ?Jurnal
    {
        return $this->catat('prive', null, $keterangan, [['3201', $jumlah, 0], [$this->kas($sumber), 0, $jumlah]], $user, $tanggal);
    }

    /**
     * Saldo awal saat mulai memakai sistem: kas, bank, piutang kasbon dan utang supplier yang sudah ada.
     * Selisihnya otomatis masuk Modal Pemilik (aset − utang), jadi pemilik tidak perlu menghitung jurnalnya.
     */
    public function saldoAwal(array $d, User $user): Jurnal
    {
        if (Jurnal::where('sumber_tipe', 'saldo_awal')->exists()) {
            throw ValidationException::withMessages(['kas_laci' => 'Saldo awal sudah pernah dicatat. Koreksi lewat jurnal manual.']);
        }
        $aset = (int) $d['kas_laci'] + (int) $d['bank'] + (int) $d['piutang_kasbon'];
        $utang = (int) $d['utang_usaha'];
        $modal = $aset - $utang; // negatif bila utang lebih besar dari aset

        $j = $this->catat('saldo_awal', null, 'Saldo awal', [
            ['1101', (int) $d['kas_laci'], 0], ['1102', (int) $d['bank'], 0], ['1301', (int) $d['piutang_kasbon'], 0],
            ['2101', 0, $utang], ['3101', max(-$modal, 0), max($modal, 0)],
        ], $user, $d['tanggal']);
        if (! $j) {
            throw ValidationException::withMessages(['kas_laci' => 'Isi minimal satu saldo yang bukan nol.']);
        }

        return $j;
    }

    /** Jurnal manual owner (mis. saldo awal kas). Semua baris divalidasi seimbang. */
    public function manual(string $tanggal, string $keterangan, array $baris, User $user): Jurnal
    {
        $baris = array_map(fn ($b) => [$b['kode'], (int) ($b['debit'] ?? 0), (int) ($b['kredit'] ?? 0)], $baris);
        if (array_sum(array_column($baris, 1)) !== array_sum(array_column($baris, 2)) || array_sum(array_column($baris, 1)) === 0) {
            throw ValidationException::withMessages(['baris' => 'Total debit harus sama dengan total kredit dan tidak nol.']);
        }
        foreach ($baris as $i => $b) {
            if ($b[1] > 0 && $b[2] > 0) {
                throw ValidationException::withMessages(["baris.$i" => 'Satu baris hanya boleh debit atau kredit, tidak keduanya.']);
            }
        }

        return $this->catat('manual', null, $keterangan, $baris, $user, $tanggal);
    }
}
