<?php

namespace App\Models;

use App\Models\Concerns\PerCabang;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Sparepart extends Model
{
    use PerCabang, SoftDeletes;

    public static function perCabang(): array
    {
        return ['sparepart_cabangs', 'sparepart_id', ['stok' => 0, 'stok_min' => 0, 'hpp' => 0, 'rak_id' => null, 'aktif' => true]];
    }

    protected $fillable = ['kode', 'part_number', 'nama', 'kategori_id', 'merk', 'kompatibel', 'rak_id',
        'satuan_dasar_id', 'stok_min', 'aktif', 'cabang_pembuat_id'];

    protected static function booted(): void
    {
        static::creating(fn (Sparepart $s) => $s->cabang_pembuat_id ??= Cabang::aktifId());
    }

    protected function casts(): array
    {
        return ['stok' => 'float', 'stok_min' => 'float', 'hpp' => 'integer', 'aktif' => 'boolean'];
    }

    public function kategori(): BelongsTo
    {
        return $this->belongsTo(KategoriSparepart::class);
    }

    public function rak(): BelongsTo
    {
        return $this->belongsTo(Rak::class);
    }

    public function satuanDasar(): BelongsTo
    {
        return $this->belongsTo(Satuan::class);
    }

    public function satuans(): HasMany
    {
        return $this->hasMany(SparepartSatuan::class);
    }
}
