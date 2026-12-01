<?php

namespace App\Services;

use App\Models\Cabang;
use App\Models\Sparepart;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Transfer stok antar cabang. Setiap langkah mengunci baris transfer dan berjalan dalam satu transaksi database;
 * stok dan jurnal tiap sisi dicatat sebagai cabang itu (Cabang::pakai).
 *
 * Sepemilik: diminta → disetujui → dikirim → diterima; nilainya modal pengirim, tanpa pembayaran.
 * Beda pemilik: diminta → menunggu_harga → disetujui → dikirim → diterima, lalu pengirim menandai tagihan lunas.
 */
class TransferService
{
    public function __construct(private StokService $stok, private JurnalService $jurnal)
    {
    }

    /** Aksi yang boleh dilakukan pengguna ini dari cabang aktifnya. */
    public function aksi(Transfer $t, User $u): array
    {
        $saya = Cabang::aktifId();
        $owner = $u->role === 'owner';
        if ($u->isPusat() || ! ($owner || $u->role === 'kasir')) {
            return [];
        }
        $a = [];
        if ($saya === $t->dari_cabang_id && $owner) {
            $a = match ($t->status) {
                'diminta' => ['setujui', 'tolak'],
                'menunggu_harga' => ['batal'],
                'disetujui' => ['kirim', 'batal'],
                'diterima' => $t->status_bayar === 'belum' ? ['bayar'] : [],
                default => [],
            };
        }
        if ($saya === $t->ke_cabang_id) {
            $a = match ($t->status) {
                'diminta' => ['batal'],
                'menunggu_harga' => $owner ? ['setuju-harga', 'tolak'] : [],
                'disetujui' => $owner ? ['batal'] : [],
                'dikirim' => ['terima'],
                default => [],
            };
        }

        return $a;
    }

    /** arah 'minta': cabang ini meminta dari cabang lain. arah 'kirim': owner cabang ini langsung mengirim. */
    public function buat(int $lawan, string $arah, array $items, ?string $catatan, User $user): Transfer
    {
        $saya = Cabang::aktifId();
        if ($lawan === $saya) {
            throw ValidationException::withMessages(['cabang_id' => 'Pilih cabang lain.']);
        }
        if (! Cabang::where('aktif', true)->whereKey($lawan)->exists()) {
            throw ValidationException::withMessages(['cabang_id' => 'Cabang tidak ditemukan atau nonaktif.']);
        }
        if ($arah === 'kirim' && $user->role !== 'owner') {
            abort(403, 'Hanya owner cabang yang mengirim barang.');
        }
        [$dari, $ke] = $arah === 'kirim' ? [$saya, $lawan] : [$lawan, $saya];
        $beda = Cabang::findOrFail($dari)->pemilik_id !== Cabang::findOrFail($ke)->pemilik_id;

        for ($i = 0; ; $i++) {
            try {
                return DB::transaction(function () use ($dari, $ke, $beda, $arah, $items, $catatan, $user) {
                    $prefix = Cabang::awalan('TF').now()->format('Ymd').'-';
                    $akhir = Transfer::where('nomor', 'like', $prefix.'%')->max('nomor');
                    // Kirim langsung: sepemilik siap dikirim, beda pemilik menunggu penerima menyetujui harga.
                    $status = $arah === 'minta' ? 'diminta' : ($beda ? 'menunggu_harga' : 'disetujui');
                    $t = Transfer::create([
                        'nomor' => $prefix.str_pad((string) ($akhir ? (int) substr($akhir, -3) + 1 : 1), 3, '0', STR_PAD_LEFT),
                        'dari_cabang_id' => $dari, 'ke_cabang_id' => $ke, 'beda_pemilik' => $beda, 'status' => $status,
                        'catatan' => $catatan, 'dibuat_user_id' => $user->id,
                    ] + ($arah === 'kirim' ? ['disetujui_user_id' => $user->id, 'disetujui_at' => now()] : []));
                    foreach ($items as $it) {
                        $qty = round((float) $it['qty'], 2);
                        $t->items()->create(['sparepart_id' => $it['sparepart_id'], 'qty_diminta' => $qty]
                            + ($arah === 'kirim' ? ['qty_dikirim' => $qty, 'harga' => $beda ? $this->harga($it, $dari) : null] : []));
                    }

                    return $t;
                });
            } catch (UniqueConstraintViolationException $e) {
                if ($i >= 4) {
                    throw $e;
                }
            }
        }
    }

    /** Pengirim menyetujui: jumlah boleh diubah (0 = barang itu tidak dikirim); beda pemilik sekalian memberi harga. */
    public function setujui(Transfer $t, array $items, User $user): Transfer
    {
        return $this->langkah($t, 'setujui', $user, function (Transfer $t) use ($items, $user) {
            $kirim = collect($items)->keyBy('id');
            foreach ($t->items as $row) {
                $it = $kirim[$row->id] ?? throw ValidationException::withMessages(['items' => 'Isi jumlah untuk semua barang.']);
                $row->update(['qty_dikirim' => round((float) $it['qty'], 2), 'harga' => $t->beda_pemilik ? $this->harga($it + ['sparepart_id' => $row->sparepart_id], $t->dari_cabang_id) : null]);
            }
            if ($t->items->sum('qty_dikirim') <= 0) {
                throw ValidationException::withMessages(['items' => 'Tidak ada barang yang dikirim. Pakai Tolak bila permintaan tidak dipenuhi.']);
            }
            $t->update(['status' => $t->beda_pemilik ? 'menunggu_harga' : 'disetujui', 'disetujui_user_id' => $user->id, 'disetujui_at' => now()]);
        });
    }

    public function setujuHarga(Transfer $t, User $user): Transfer
    {
        return $this->langkah($t, 'setuju-harga', $user, fn (Transfer $t) => $t->update(['status' => 'disetujui']));
    }

    public function tolak(Transfer $t, string $alasan, User $user): Transfer
    {
        return $this->langkah($t, 'tolak', $user, fn (Transfer $t) => $t->update(['status' => 'ditolak', 'alasan' => $alasan]));
    }

    public function batal(Transfer $t, string $alasan, User $user): Transfer
    {
        return $this->langkah($t, 'batal', $user, fn (Transfer $t) => $t->update(['status' => 'batal', 'alasan' => $alasan]));
    }

    /** Stok pengirim berkurang; nilainya menjadi persediaan dalam perjalanan sampai diterima. */
    public function kirim(Transfer $t, User $user): Transfer
    {
        return $this->langkah($t, 'kirim', $user, function (Transfer $t) use ($user) {
            Cabang::pakai($t->dari_cabang_id, function () use ($t, $user) {
                $nilai = 0;
                foreach ($t->items->where('qty_dikirim', '>', 0) as $row) {
                    $this->stok->ubah($row->sparepart_id, -$row->qty_dikirim, 'transfer_keluar', $user, ['transfer_id' => $t->id], "Kirim {$t->nomor}");
                    $row->update(['hpp' => Sparepart::withTrashed()->findOrFail($row->sparepart_id)->hpp]);
                    $nilai += (int) round($row->qty_dikirim * $row->hpp);
                }
                $this->jurnal->catat('transfer', $t->id, "Kirim barang {$t->nomor}", [['1202', $nilai, 0], ['1201', 0, $nilai]], $user);
            });
            $t->update(['status' => 'dikirim', 'dikirim_user_id' => $user->id, 'dikirim_at' => now()]);
        });
    }

    /**
     * @param  array  $items  [['id' => baris, 'qty' => jumlah diterima]]
     * @param  ?string  $selisih  'kembali' (barang pulang ke pengirim) atau 'hilang'; wajib bila diterima kurang dari dikirim
     */
    public function terima(Transfer $t, array $items, ?string $selisih, User $user): Transfer
    {
        return $this->langkah($t, 'terima', $user, function (Transfer $t) use ($items, $selisih, $user) {
            $datang = collect($items)->keyBy('id');
            $kurang = false;
            foreach ($t->items as $row) {
                $kirim = (float) $row->qty_dikirim;
                $it = $datang[$row->id] ?? ($kirim > 0 ? throw ValidationException::withMessages(['items' => 'Isi jumlah diterima untuk semua barang.']) : ['qty' => 0]);
                $qty = round((float) $it['qty'], 2);
                if ($qty > $kirim) {
                    throw ValidationException::withMessages(['items' => 'Jumlah diterima tidak boleh lebih dari yang dikirim.']);
                }
                $row->qty_diterima = $qty;
                $row->save();
                $kurang = $kurang || $qty < $kirim;
            }
            if ($kurang && ! $selisih) {
                throw ValidationException::withMessages(['selisih' => 'Jumlah yang diterima kurang. Pilih: kembali ke pengirim, atau hilang.']);
            }

            $terkirim = $t->items->where('qty_dikirim', '>', 0);
            $modalTerima = 0; // nilai menurut modal pengirim
            $tagihan = 0;
            foreach ($terkirim as $row) {
                $modal = (int) round($row->qty_diterima * $row->hpp);
                $biaya = $t->beda_pemilik ? (int) round($row->qty_diterima * $row->harga) : $modal;
                $modalTerima += $modal;
                $tagihan += $biaya;
                if ($row->qty_diterima <= 0) {
                    continue;
                }
                $usulan = Cabang::pakai($t->dari_cabang_id, fn () => Sparepart::withTrashed()->findOrFail($row->sparepart_id)->satuans()->get()->pluck('harga_jual', 'id'));
                Cabang::pakai($t->ke_cabang_id, function () use ($t, $row, $biaya, $usulan, $user) {
                    $this->stok->masuk($row->sparepart_id, $row->qty_diterima, $biaya, $user, ['transfer_id' => $t->id], "Terima {$t->nomor}", 'transfer_masuk');
                    $sp = Sparepart::withTrashed()->findOrFail($row->sparepart_id);
                    $sp->forceFill(['aktif' => true])->save();
                    // harga jual yang belum diisi di cabang ini diusulkan dari pengirim, bisa diubah owner
                    foreach ($sp->satuans()->get()->whereNull('harga_jual') as $satuan) {
                        if (isset($usulan[$satuan->id])) {
                            $satuan->forceFill(['harga_jual' => $usulan[$satuan->id]])->save();
                        }
                    }
                });
            }

            $modalHilang = $terkirim->sum(fn ($r) => (int) round($r->qty_dikirim * $r->hpp)) - $modalTerima;
            Cabang::pakai($t->dari_cabang_id, function () use ($t, $terkirim, $selisih, $modalTerima, $modalHilang, $tagihan, $user) {
                $this->jurnal->catat('transfer', $t->id, "Barang diterima {$t->nomor}", $t->beda_pemilik
                    ? [['1302', $tagihan, 0], ['4103', 0, $tagihan], ['5101', $modalTerima, 0], ['1202', 0, $modalTerima]]
                    : [['3301', $modalTerima, 0], ['1202', 0, $modalTerima]], $user);
                if ($selisih === 'kembali') {
                    foreach ($terkirim as $row) {
                        $sisa = round($row->qty_dikirim - $row->qty_diterima, 2);
                        if ($sisa > 0) {
                            $nilai = (int) round($row->qty_dikirim * $row->hpp) - (int) round($row->qty_diterima * $row->hpp);
                            $this->stok->masuk($row->sparepart_id, $sisa, $nilai, $user, ['transfer_id' => $t->id], "Kembali {$t->nomor}", 'kembali');
                        }
                    }
                }
                $this->jurnal->catat('transfer', $t->id, "Selisih {$t->nomor}",
                    [[$selisih === 'kembali' ? '1201' : '5301', max($modalHilang, 0), 0], ['1202', 0, max($modalHilang, 0)]], $user);
            });
            Cabang::pakai($t->ke_cabang_id, fn () => $this->jurnal->catat('transfer', $t->id, "Terima barang {$t->nomor}",
                [['1201', $tagihan, 0], [$t->beda_pemilik ? '2102' : '3301', 0, $tagihan]], $user));

            $t->update([
                'status' => 'diterima', 'diterima_user_id' => $user->id, 'diterima_at' => now(), 'selisih' => $kurang ? $selisih : null,
                'total' => $t->beda_pemilik ? $tagihan : 0,
                'status_bayar' => $t->beda_pemilik ? ($tagihan > 0 ? 'belum' : 'lunas') : null,
            ]);
        });
    }

    /** Pengirim (yang berpiutang) menandai tagihan sudah dibayar; kas kedua cabang dicatat. */
    public function bayar(Transfer $t, string $metode, User $user): Transfer
    {
        return $this->langkah($t, 'bayar', $user, function (Transfer $t) use ($metode, $user) {
            $kas = $metode === 'tunai' ? '1101' : '1102';
            Cabang::pakai($t->dari_cabang_id, fn () => $this->jurnal->catat('transfer', $t->id, "Pembayaran diterima {$t->nomor}", [[$kas, $t->total, 0], ['1302', 0, $t->total]], $user));
            Cabang::pakai($t->ke_cabang_id, fn () => $this->jurnal->catat('transfer', $t->id, "Bayar {$t->nomor}", [['2102', $t->total, 0], [$kas, 0, $t->total]], $user));
            $t->update(['status_bayar' => 'lunas', 'metode_bayar' => $metode, 'dibayar_at' => now()]);
        });
    }

    /** Harga transfer; kosong = modal pengirim. */
    private function harga(array $it, int $dari): int
    {
        return isset($it['harga'])
            ? (int) $it['harga']
            : Cabang::pakai($dari, fn () => (int) Sparepart::findOrFail($it['sparepart_id'])->hpp);
    }

    private function langkah(Transfer $t, string $aksi, User $user, callable $fn): Transfer
    {
        return DB::transaction(function () use ($t, $aksi, $user, $fn) {
            $t = Transfer::lockForUpdate()->findOrFail($t->id);
            if (! in_array($aksi, $this->aksi($t, $user), true)) {
                throw ValidationException::withMessages(['status' => 'Langkah ini tidak bisa dilakukan sekarang. Muat ulang halaman untuk melihat status terbaru.']);
            }
            $fn($t);

            return $t->refresh();
        });
    }
}
