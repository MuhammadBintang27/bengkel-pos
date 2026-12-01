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
        });
    }

    /** Cabang yang datanya sedang dibaca dan ditulis: yang dipaksa pakai(), cabang pengguna, atau cabang pertama. */
    public static function aktifId(): int
    {
        return static::$dipakai ?? auth()->user()?->cabang_id ?? (int) static::min('id');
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
