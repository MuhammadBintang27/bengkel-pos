<?php

namespace App\Models\Concerns;

use App\Models\Cabang;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Data milik satu cabang: cabang_id diisi otomatis saat dibuat, dan hanya data cabang aktif yang terbaca. */
trait MilikCabang
{
    /** User menimpa ini: login harus bisa menemukan akun dari cabang mana pun. */
    protected static function disaringCabang(): bool
    {
        return true;
    }

    public static function bootMilikCabang(): void
    {
        if (static::disaringCabang()) {
            static::addGlobalScope('cabang', fn ($q) => $q->where($q->getModel()->qualifyColumn('cabang_id'), Cabang::aktifId()));
        }
        static::creating(function ($model) {
            $model->cabang_id ??= Cabang::aktifId();
        });
    }

    public function cabang(): BelongsTo
    {
        return $this->belongsTo(Cabang::class);
    }
}
