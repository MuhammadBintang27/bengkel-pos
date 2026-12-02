<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReturItem extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['qty_dasar' => 'float', 'nilai' => 'integer', 'hpp' => 'integer'];
    }
}
