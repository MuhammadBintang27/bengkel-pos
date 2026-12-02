<?php

namespace Tests;

use App\Models\Cabang;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    /** Transaksi butuh shift terbuka, jadi login() membukanya; tes shift sendiri mematikan ini. */
    protected bool $bukaShift = true;

    protected function setUp(): void
    {
        parent::setUp();
        // Sanctum hanya memakai session (SPA cookie) untuk request dari domain stateful, seperti browser sungguhan.
        $this->withHeader('Referer', 'http://localhost');
    }

    /**
     * Masuk sebagai pengguna tertentu; boleh dipanggil berulang untuk berganti peran di tengah tes.
     * actingAs() biasa menyimpan pengguna pertama di guard Sanctum, jadi pergantian kedua gagal (401).
     */
    protected function login(User $user): static
    {
        Sanctum::actingAs($user);
        $cabang = $user->cabang_id ?? Cabang::utamaId();
        if ($this->bukaShift && $cabang && Schema::hasTable('shifts') && ! DB::table('shifts')->where('buka_cabang_id', $cabang)->exists()) {
            DB::table('shifts')->insert(['cabang_id' => $cabang, 'buka_cabang_id' => $cabang, 'dibuka_user_id' => $user->id, 'dibuka_at' => now(), 'modal_awal' => 0]);
        }

        return $this;
    }
}
