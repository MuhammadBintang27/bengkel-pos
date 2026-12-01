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

    /** Cabang tempat data baru dicatat: cabang pengguna, atau cabang pertama (proses tanpa pengguna). */
    public static function aktifId(): int
    {
        return auth()->user()?->cabang_id ?? static::min('id');
    }
}
