<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LisensiTest extends TestCase
{
    use RefreshDatabase;

    public function test_terkunci_hanya_menolak_transaksi_baru(): void
    {
        $this->login(User::create(['nama' => 'Owner', 'username' => 'owner', 'password' => 'rahasia1', 'role' => 'owner']));
        $id = $this->postJson('/api/transaksi', ['jenis' => 'servis', 'plat' => 'B1234XYZ'])->assertCreated()->json('data.id');

        config(['app.lisensi_terkunci' => true]);
        foreach (['/api/transaksi', '/api/penjualan', '/api/pembelian'] as $url) {
            $this->postJson($url, ['jenis' => 'servis', 'plat' => 'B9999ZZ'])->assertForbidden();
        }
        $this->getJson("/api/transaksi/$id")->assertOk();
        $this->postJson("/api/transaksi/$id/batal", ['alasan' => 'tidak jadi'])->assertOk();
        $this->assertDatabaseCount('transaksis', 1);
    }
}
