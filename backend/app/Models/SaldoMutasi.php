<?php

namespace App\Models;

use App\Models\Concerns\MilikCabang;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaldoMutasi extends Model
{
    use MilikCabang;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['jumlah' => 'integer', 'tanggal' => 'date:Y-m-d'];
    }

    public function mekanik(): BelongsTo
    {
        return $this->belongsTo(Mekanik::class)->withTrashed();
    }

    public function transaksi(): BelongsTo
    {
        return $this->belongsTo(Transaksi::class);
    }
}
