<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pemilik extends Model
{
    protected $fillable = ['nama'];

    public function cabangs(): HasMany
    {
        return $this->hasMany(Cabang::class);
    }
}
