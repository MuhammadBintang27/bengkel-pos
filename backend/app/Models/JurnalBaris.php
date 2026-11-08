<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JurnalBaris extends Model
{
    protected $table = 'jurnal_baris';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['debit' => 'integer', 'kredit' => 'integer'];
    }

    public function akun(): BelongsTo
    {
        return $this->belongsTo(Akun::class);
    }
}
