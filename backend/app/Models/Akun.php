<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Akun extends Model
{
    protected $guarded = ['id'];

    /** Aset dan beban bertambah di debit; sisanya di kredit. */
    public function normalDebit(): bool
    {
        return in_array($this->tipe, ['aset', 'beban'], true);
    }
}
