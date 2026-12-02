<?php

namespace Tests\Feature;

use App\Models\Cabang;
use App\Models\Mekanik;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CabangFondasiTest extends TestCase
{
    use RefreshDatabase;

    private const TABEL = ['users', 'mekaniks', 'transaksis', 'stok_mutasis', 'saldo_mutasis', 'jurnals'];

    private function transaksiLunas(): void
    {
        $this->login(User::create(['nama' => 'Owner', 'username' => 'owner', 'password' => 'rahasia1', 'role' => 'owner']));
        $m = Mekanik::create(['nama' => 'Andi', 'komisi_persen' => 40]);
        $id = $this->postJson('/api/transaksi', ['jenis' => 'servis', 'plat' => 'B1234XYZ'])->assertCreated()->json('data.id');
        $this->postJson("/api/transaksi/$id/jasa", ['nama' => 'Servis', 'harga' => 50000, 'mekanik_id' => $m->id])->assertOk();
        $this->postJson("/api/transaksi/$id/bayar", ['metode_bayar' => 'tunai', 'dibayar' => 50000])->assertOk();
    }

    public function test_instalasi_punya_satu_cabang_dan_data_baru_masuk_ke_sana(): void
    {
        $this->assertSame(['PST'], Cabang::pluck('kode')->all());
        $this->transaksiLunas();

        foreach (['users', 'mekaniks', 'transaksis', 'saldo_mutasis', 'jurnals'] as $t) {
            $this->assertGreaterThan(0, DB::table($t)->count(), $t);
            $this->assertSame(0, DB::table($t)->whereNull('cabang_id')->count(), $t);
        }
    }

    public function test_data_mengikuti_cabang_pengguna(): void
    {
        $b = Cabang::create(['kode' => 'BKS', 'nama' => 'Bekasi', 'pemilik_id' => Cabang::first()->pemilik_id]);
        $this->login(User::create(['nama' => 'Kasir', 'username' => 'kasir', 'password' => 'rahasia1', 'role' => 'kasir', 'cabang_id' => $b->id]));
        $this->postJson('/api/transaksi', ['jenis' => 'servis', 'plat' => 'B1234XYZ'])->assertCreated();

        $this->assertSame($b->id, (int) DB::table('transaksis')->value('cabang_id'));
    }

    public function test_migrasi_data_lama_tidak_menghilangkan_apa_pun(): void
    {
        $this->transaksiLunas();
        $hitung = fn () => array_map(fn ($t) => DB::table($t)->count(), [...self::TABEL, 'transaksi_jasas', 'transaksi_jasa_mekaniks', 'jurnal_baris']);
        $awal = $hitung();
        $migrasi = require database_path('migrations/2026_12_01_110000_buat_cabang.php');

        // migrasi sesudahnya bergantung pada tabel cabang: dibatalkan dulu, dari yang terbaru
        $lanjutan = array_map(fn ($f) => require database_path("migrations/$f.php"), [
            '2026_12_01_120000_stok_dan_harga_per_cabang', '2026_12_01_130000_harga_jasa_per_cabang', '2026_12_01_140000_buat_transfer', '2026_12_02_100000_buat_shift', '2026_12_03_100000_buat_pengeluaran', '2026_12_03_110000_kendaraan_diingatkan', '2026_12_03_120000_buat_bon', '2026_12_03_130000_buat_retur',
        ]);

        foreach (array_reverse($lanjutan) as $m) {
            $m->down();
        }
        $migrasi->down();
        $this->assertSame($awal, $hitung());
        $migrasi->up();
        foreach ($lanjutan as $m) {
            $m->up();
        }

        $this->assertSame($awal, $hitung());
        $this->assertSame(0, DB::table('transaksis')->whereNull('cabang_id')->count());
    }
}
