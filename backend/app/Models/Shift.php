<?php

namespace App\Models;

use App\Models\Concerns\MilikCabang;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Shift extends Model
{
    use MilikCabang;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dibuka_at' => 'datetime', 'ditutup_at' => 'datetime', 'modal_awal' => 'integer', 'seharusnya' => 'integer', 'uang_fisik' => 'integer', 'rincian' => 'array'];
    }

    public static function terbuka(): ?self
    {
        return static::whereNull('ditutup_at')->first();
    }

    public function dibukaOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuka_user_id');
    }

    public function ditutupOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ditutup_user_id');
    }
}
