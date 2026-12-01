<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransaksiJasa extends Model
{
    protected $guarded = ['id'];

    protected $appends = ['subtotal'];

    protected function casts(): array
    {
        return ['harga' => 'integer', 'diskon' => 'integer', 'komisi' => 'integer'];
    }

    public function getSubtotalAttribute(): int
    {
        return $this->harga - $this->diskon;
    }

    /** Mekanik yang mengerjakan; kolom komisi di baris ini = jumlah komisi mereka. */
    public function mekaniks(): HasMany
    {
        return $this->hasMany(TransaksiJasaMekanik::class)->orderBy('id');
    }
}
