<?php

namespace App\Models;

use App\Models\Concerns\MilikCabang;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pembayaran bon yang dicicil atau dilunasi setelah transaksi ditutup. */
class Pelunasan extends Model
{
    use MilikCabang;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['jumlah' => 'integer'];
    }

    public function transaksi(): BelongsTo
    {
        return $this->belongsTo(Transaksi::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
