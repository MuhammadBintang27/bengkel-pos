<?php

namespace App\Models;

use App\Models\Concerns\MilikCabang;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Retur extends Model
{
    use MilikCabang;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['total' => 'integer', 'hpp' => 'integer', 'potong' => 'integer', 'tunai' => 'integer'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReturItem::class)->orderBy('id');
    }

    public function transaksi(): BelongsTo
    {
        return $this->belongsTo(Transaksi::class);
    }

    public function pembelian(): BelongsTo
    {
        return $this->belongsTo(Pembelian::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
