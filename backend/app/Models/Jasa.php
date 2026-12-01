<?php

namespace App\Models;

use App\Models\Concerns\PerCabang;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Jasa extends Model
{
    use PerCabang, SoftDeletes;

    /** Harga standar bisa berbeda per cabang; cabang baru memulai dari harga yang sama. */
    public static function perCabang(): array
    {
        return ['jasa_cabangs', 'jasa_id', ['harga_standar' => 0]];
    }

    protected static function salinAntarCabang(): array
    {
        return ['harga_standar'];
    }


    protected $fillable = ['nama', 'kategori_id', 'harga_standar'];

    protected function casts(): array
    {
        return ['harga_standar' => 'integer'];
    }

    public function kategori(): BelongsTo
    {
        return $this->belongsTo(KategoriJasa::class);
    }
}
