<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Milik dua cabang, jadi tidak disaring otomatis: pakai scope terlihat(). */
class Transfer extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['beda_pemilik' => 'boolean', 'total' => 'integer', 'dibayar_at' => 'datetime', 'disetujui_at' => 'datetime', 'dikirim_at' => 'datetime', 'diterima_at' => 'datetime'];
    }

    public function scopeTerlihat($q, int $cabangId)
    {
        return $q->where(fn ($w) => $w->where('dari_cabang_id', $cabangId)->orWhere('ke_cabang_id', $cabangId));
    }

    public function dari(): BelongsTo
    {
        return $this->belongsTo(Cabang::class, 'dari_cabang_id');
    }

    public function ke(): BelongsTo
    {
        return $this->belongsTo(Cabang::class, 'ke_cabang_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(TransferItem::class)->orderBy('id');
    }
}
