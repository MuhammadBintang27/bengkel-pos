<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransaksiJasaMekanik extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['porsi' => 'float', 'komisi_persen' => 'float', 'komisi' => 'integer'];
    }

    public function mekanik(): BelongsTo
    {
        return $this->belongsTo(Mekanik::class)->withTrashed();
    }
}
