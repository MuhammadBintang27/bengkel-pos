<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Cabang extends Model
{
    protected $fillable = ['kode', 'nama', 'alamat', 'telepon', 'pemilik_id', 'jenis', 'aktif'];

    protected function casts(): array
    {
        return ['aktif' => 'boolean'];
    }

    public function pemilik(): BelongsTo
    {
        return $this->belongsTo(Pemilik::class);
    }

    private static ?int $dipakai = null;

    protected static function booted(): void
    {
        // setiap barang punya baris di setiap cabang
        static::created(function (Cabang $c) {
            Sparepart::siapkanCabang($c->id);
            SparepartSatuan::siapkanCabang($c->id);
            Jasa::siapkanCabang($c->id);
        });
    }

    /** Cabang yang datanya sedang dibaca dan ditulis: yang dipaksa pakai(), cabang pengguna, atau cabang pertama. */
    public static function aktifId(): int
    {
        return static::$dipakai ?? auth()->user()?->cabang_id ?? static::utamaId();
    }

    /** Cabang pertama: milik pemilik utama, tempat data dicatat bila tidak ada pilihan lain. */
    public static function utamaId(): int
    {
        return (int) static::min('id');
    }

    /** Id cabang yang pemiliknya sama dengan pemilik cabang tertentu (bawaan: cabang pertama). */
    public static function sepemilik(?int $cabangId = null): \Illuminate\Support\Collection
    {
        $pemilik = static::whereKey($cabangId ?? static::utamaId())->value('pemilik_id');

        return static::where('pemilik_id', $pemilik)->orderBy('id')->pluck('id');
    }

    /** Awalan nomor dokumen. Dengan lebih dari satu cabang, nomor memuat kode cabang supaya tidak bentrok. */
    public static function awalan(string $jenis): string
    {
        return static::count() > 1 ? $jenis.'-'.static::whereKey(static::aktifId())->value('kode').'-' : $jenis.'-';
    }

    /** Menjalankan sesuatu sebagai cabang tertentu (transfer, laporan pusat). */
    public static function pakai(int $id, callable $fn): mixed
    {
        $sebelum = static::$dipakai;
        static::$dipakai = $id;
        try {
            return $fn();
        } finally {
            static::$dipakai = $sebelum;
        }
    }
}
