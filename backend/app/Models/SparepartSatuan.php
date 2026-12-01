<?php

namespace App\Models;

use App\Models\Concerns\PerCabang;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SparepartSatuan extends Model
{
    use PerCabang;

    public static function perCabang(): array
    {
        return ['harga_cabangs', 'sparepart_satuan_id', ['harga_jual' => null]];
    }

    protected $fillable = ['sparepart_id', 'satuan_id', 'isi', 'harga_jual', 'barcode', 'aktif'];

    protected function casts(): array
    {
        return ['isi' => 'float', 'harga_jual' => 'integer', 'aktif' => 'boolean'];
    }

    public function satuan(): BelongsTo
    {
        return $this->belongsTo(Satuan::class);
    }

    public function sparepart(): BelongsTo
    {
        return $this->belongsTo(Sparepart::class);
    }
}
