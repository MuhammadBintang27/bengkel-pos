<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransferItem extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['qty_diminta' => 'float', 'qty_dikirim' => 'float', 'qty_diterima' => 'float', 'hpp' => 'integer', 'harga' => 'integer'];
    }

    public function sparepart(): BelongsTo
    {
        return $this->belongsTo(Sparepart::class)->withTrashed();
    }
}
