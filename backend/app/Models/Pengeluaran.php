<?php

namespace App\Models;

use App\Models\Concerns\MilikCabang;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pengeluaran extends Model
{
    use MilikCabang;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tanggal' => 'date:Y-m-d', 'jumlah' => 'integer', 'batal_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function batalUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'batal_user_id');
    }
}
