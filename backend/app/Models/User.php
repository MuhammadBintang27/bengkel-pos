<?php

namespace App\Models;

use App\Models\Concerns\MilikCabang;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, MilikCabang;

    public const ROLES = ['owner', 'kasir', 'mekanik', 'pusat'];

    protected static function disaringCabang(): bool
    {
        return false;
    }

    protected $fillable = ['nama', 'username', 'password', 'role', 'mekanik_id', 'aktif', 'harus_ganti_password', 'cabang_id'];

    protected $hidden = ['password', 'remember_token'];

    protected $attributes = ['aktif' => true, 'harus_ganti_password' => false];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'aktif' => 'boolean', 'harus_ganti_password' => 'boolean'];
    }

    public function mekanik(): BelongsTo
    {
        return $this->belongsTo(Mekanik::class);
    }

    /** Boleh melihat semua yang dilihat owner. Perubahan oleh akun pusat ditahan middleware PilihCabang. */
    public function isOwner(): bool
    {
        return in_array($this->role, ['owner', 'pusat'], true);
    }

    public function isPusat(): bool
    {
        return $this->role === 'pusat';
    }

    /** Pengelola daftar cabang: akun pusat, atau owner cabang pertama. */
    public function isAdminJaringan(): bool
    {
        return $this->isPusat() || ($this->role === 'owner' && ($this->cabang_id === null || $this->cabang_id === Cabang::utamaId()));
    }
}
