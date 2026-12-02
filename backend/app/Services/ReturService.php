<?php

namespace App\Services;

use App\Http\Middleware\ShiftTerbuka;
use App\Models\Cabang;
use App\Models\Pembelian;
use App\Models\Retur;
use App\Models\ReturItem;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Retur barang. Jumlah dalam satuan dasar, tidak boleh melebihi yang dibeli/diterima dikurangi retur sebelumnya.
 * Nilai per baris mengikuti harga di nota/faktur aslinya (sudah termasuk diskon baris).
 */
class ReturService
{
    public function __construct(private StokService $stok, private JurnalService $jurnal)
    {
    }

    /** Baris yang bisa diretur dari sebuah transaksi lunas, dengan sisa jumlahnya. */
    public function barisPelanggan(Transaksi $t): Collection
    {
        $sudah = $this->sudah('transaksi_sparepart_id', $t->spareparts->pluck('id'));

        return $t->spareparts->map(fn ($s) => [
            'id' => $s->id, 'sparepart_id' => $s->sparepart_id, 'nama' => $s->nama, 'satuan' => $s->sparepart?->satuanDasar?->nama, 'qty_dasar' => (float) $s->qty_dasar,
            'sisa' => round($s->qty_dasar - ($sudah[$s->id] ?? 0), 2), 'nilai_per' => $s->qty_dasar > 0 ? $s->subtotal / $s->qty_dasar : 0,
        ])->values();
    }

    /** Baris yang bisa diretur dari sebuah penerimaan barang, dengan sisa jumlahnya. */
    public function barisSupplier(Pembelian $p): Collection
    {
        $sudah = $this->sudah('pembelian_item_id', $p->items->pluck('id'));

        return $p->items->map(fn ($i) => [
            'id' => $i->id, 'sparepart_id' => $i->sparepart_id, 'nama' => $i->sparepart?->nama, 'satuan' => $i->sparepart?->satuanDasar?->nama, 'qty_dasar' => (float) $i->qty_dasar,
            'sisa' => round($i->qty_dasar - ($sudah[$i->id] ?? 0), 2), 'nilai_per' => $i->qty_dasar > 0 ? $i->subtotal / $i->qty_dasar : 0,
        ])->values();
    }

    /** Pelanggan mengembalikan barang: stok kembali, uangnya memotong sisa bon dulu, sisanya dikembalikan dari laci atau luar. */
    public function pelanggan(Transaksi $t, array $items, string $alasan, ?string $sumber, User $user): Retur
    {
        return DB::transaction(function () use ($t, $items, $alasan, $sumber, $user) {
            $t = Transaksi::lockForUpdate()->with('spareparts.sparepart.satuanDasar')->findOrFail($t->id);
            if ($t->status !== 'lunas') {
                throw ValidationException::withMessages(['items' => 'Hanya transaksi yang sudah ditutup yang bisa diretur.']);
            }
            $baris = $this->pilih($this->barisPelanggan($t), $items);
            $total = (int) $baris->sum('nilai');
            $potong = min((int) $t->sisa_bon, $total);
            $tunai = $total - $potong;
            $this->pastikanSumber($tunai, $sumber);

            $r = $this->buat('pelanggan', ['transaksi_id' => $t->id, 'alasan' => $alasan, 'total' => $total, 'potong' => $potong, 'tunai' => $tunai, 'sumber' => $tunai ? $sumber : null], $user);
            $hpp = 0;
            foreach ($baris as $b) {
                $row = $t->spareparts->firstWhere('id', $b['id']);
                $nilaiHpp = (int) round($b['qty'] * $row->hpp);
                $hpp += $nilaiHpp;
                $r->items()->create(['sparepart_id' => $row->sparepart_id, 'transaksi_sparepart_id' => $row->id, 'nama' => $row->nama, 'satuan' => $row->sparepart?->satuanDasar?->nama,
                    'qty_dasar' => $b['qty'], 'nilai' => $b['nilai'], 'hpp' => $nilaiHpp]);
                $this->stok->ubah($row->sparepart_id, $b['qty'], 'retur_masuk', $user, ['retur_id' => $r->id], "Retur {$t->nomor}");
            }
            $r->update(['hpp' => $hpp]);
            if ($potong) {
                $t->update(['sisa_bon' => $t->sisa_bon - $potong]);
            }
            $this->jurnal->returPelanggan($r, $user);

            return $r;
        });
    }

    /** Barang dikembalikan ke supplier: stok keluar, utang tempo berkurang atau uangnya kembali ke laci/luar. */
    public function supplier(Pembelian $p, array $items, string $alasan, ?string $sumber, User $user): Retur
    {
        return DB::transaction(function () use ($p, $items, $alasan, $sumber, $user) {
            $p = Pembelian::lockForUpdate()->with('items.sparepart.satuanDasar')->findOrFail($p->id);
            if ($p->status !== 'diterima') {
                throw ValidationException::withMessages(['items' => 'Hanya penerimaan barang yang sudah diterima yang bisa diretur.']);
            }
            $baris = $this->pilih($this->barisSupplier($p), $items);
            $total = (int) $baris->sum('nilai');
            $tempo = $p->status_bayar === 'tempo';
            $potong = $tempo ? $total : 0;
            $tunai = $tempo ? 0 : $total;
            $this->pastikanSumber($tunai, $sumber);

            $r = $this->buat('supplier', ['pembelian_id' => $p->id, 'alasan' => $alasan, 'total' => $total, 'potong' => $potong, 'tunai' => $tunai, 'sumber' => $tunai ? $sumber : null], $user);
            foreach ($baris as $b) {
                $row = $p->items->firstWhere('id', $b['id']);
                $r->items()->create(['sparepart_id' => $row->sparepart_id, 'pembelian_item_id' => $row->id, 'nama' => $row->sparepart?->nama ?? '-', 'satuan' => $row->sparepart?->satuanDasar?->nama,
                    'qty_dasar' => $b['qty'], 'nilai' => $b['nilai']]);
                // stok kurang (sudah terjual) membatalkan seluruh retur
                $this->stok->ubah($row->sparepart_id, -$b['qty'], 'retur_keluar', $user, ['retur_id' => $r->id], "Retur ke supplier {$p->nomor}");
            }
            if ($potong) {
                $p->update(['total' => $p->total - $potong]); // tagihan tempo yang nanti dibayar ikut berkurang
            }
            $this->jurnal->returSupplier($r, $user);

            return $r;
        });
    }

    /** @return Collection<int, array{id: int, qty: float, nilai: int}> */
    private function pilih(Collection $tersedia, array $items): Collection
    {
        $hasil = collect();
        foreach ($items as $item) {
            $qty = round((float) $item['qty_dasar'], 2);
            if ($qty <= 0) {
                continue;
            }
            $b = $tersedia->firstWhere('id', (int) $item['id']);
            if (! $b) {
                throw ValidationException::withMessages(['items' => 'Ada barang yang bukan bagian dari nota ini.']);
            }
            if ($qty > $b['sisa'] + 0.0001) {
                throw ValidationException::withMessages(['items' => "Retur {$b['nama']} paling banyak ".rtrim(rtrim(number_format($b['sisa'], 2, ',', ''), '0'), ',').'.']);
            }
            $hasil->push(['id' => $b['id'], 'qty' => $qty, 'nilai' => (int) round($qty * $b['nilai_per'])]);
        }
        if ($hasil->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'Isi jumlah barang yang diretur.']);
        }

        return $hasil;
    }

    private function pastikanSumber(int $tunai, ?string $sumber): void
    {
        if ($tunai > 0 && ! in_array($sumber, ['laci', 'luar'], true)) {
            throw ValidationException::withMessages(['sumber' => 'Pilih uangnya lewat laci kasir atau luar laci.']);
        }
        if ($tunai > 0 && $sumber === 'laci') {
            ShiftTerbuka::pastikan(); // uang laci harus masuk hitungan shift yang berjalan
        }
    }

    private function buat(string $jenis, array $data, User $user): Retur
    {
        $prefix = Cabang::awalan('RTR').now()->format('Ymd').'-';
        $terakhir = Retur::where('nomor', 'like', $prefix.'%')->max('nomor');
        $urut = $terakhir ? ((int) substr($terakhir, -3)) + 1 : 1;

        return Retur::create($data + ['nomor' => $prefix.str_pad($urut, 3, '0', STR_PAD_LEFT), 'jenis' => $jenis, 'user_id' => $user->id]);
    }

    private function sudah(string $kolom, Collection $ids): Collection
    {
        return ReturItem::whereIn($kolom, $ids)->selectRaw("$kolom as k, sum(qty_dasar) as q")->groupBy($kolom)->pluck('q', 'k')->map(fn ($q) => (float) $q);
    }
}
