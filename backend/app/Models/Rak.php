<?php

namespace App\Models;

use App\Models\Concerns\MilikCabang;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Rak extends Model
{
    use MilikCabang;

    protected $fillable = ['nama', 'keterangan'];

    public function spareparts(): HasMany
    {
        return $this->hasMany(Sparepart::class);
    }
}
