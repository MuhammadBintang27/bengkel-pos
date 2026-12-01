<?php

namespace App\Models\Concerns;

use App\Models\Cabang;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Data milik satu cabang: cabang_id diisi otomatis saat dibuat. */
trait MilikCabang
{
    public static function bootMilikCabang(): void
    {
        static::creating(function ($model) {
            $model->cabang_id ??= Cabang::aktifId();
        });
    }

    public function cabang(): BelongsTo
    {
        return $this->belongsTo(Cabang::class);
    }
}
