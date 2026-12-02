<?php

namespace Tests\Feature;

use App\Models\Kendaraan;
use App\Models\Pelanggan;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PengingatTest extends TestCase
{
    use RefreshDatabase;

    private User $kasir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->kasir = User::create(['nama' => 'Kasir', 'username' => 'kasir', 'password' => 'rahasia1', 'role' => 'kasir']);
    }

    private function servis(string $plat, ?string $telepon, int $hariLalu): Kendaraan
    {
        $pel = Pelanggan::create(['nama' => "Pemilik $plat", 'telepon' => $telepon]);
        $k = Kendaraan::create(['plat' => $plat, 'pelanggan_id' => $pel->id]);
        Transaksi::create(['nomor' => "INV-$plat", 'jenis' => 'servis', 'kendaraan_id' => $k->id, 'user_id' => $this->kasir->id, 'status' => 'lunas', 'lunas_at' => now()->subDays($hariLalu)]);

        return $k;
    }

    public function test_hanya_yang_sudah_lama_dan_bisa_dihubungi_lalu_hilang_setelah_ditandai(): void
    {
        $lama = $this->servis('B1', '0812', 90);
        $this->servis('B2', '0813', 10);   // baru servis
        $this->servis('B3', null, 120);    // tanpa telepon

        $this->login($this->kasir)->getJson('/api/pengingat')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.plat', 'B1');
        $this->getJson('/api/pengingat?hari=7')->assertJsonCount(2, 'data');

        $this->postJson("/api/pengingat/{$lama->id}/tandai")->assertOk();
        $this->getJson('/api/pengingat')->assertJsonCount(0, 'data');

        // servis lagi lalu lama lagi: muncul kembali
        $this->travel(100)->days();
        Transaksi::create(['nomor' => 'INV-B1-2', 'jenis' => 'servis', 'kendaraan_id' => $lama->id, 'user_id' => $this->kasir->id, 'status' => 'lunas', 'lunas_at' => now()->subDays(70)]);
        $this->getJson('/api/pengingat')->assertJsonFragment(['plat' => 'B1']);
    }
}
