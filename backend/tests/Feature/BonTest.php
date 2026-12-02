<?php

namespace Tests\Feature;

use App\Models\Kendaraan;
use App\Models\Mekanik;
use App\Models\Pelanggan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BonTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $kasir;
    private Mekanik $budi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::create(['nama' => 'Owner', 'username' => 'owner', 'password' => 'rahasia1', 'role' => 'owner']);
        $this->kasir = User::create(['nama' => 'Kasir', 'username' => 'kasir', 'password' => 'rahasia1', 'role' => 'kasir']);
        $this->budi = Mekanik::create(['nama' => 'Budi', 'komisi_persen' => 40]);
    }

    /** Servis senilai 100.000; dengan atau tanpa pemilik yang tercatat. */
    private function servis(bool $berpemilik = true): int
    {
        $k = Kendaraan::create(['plat' => 'B'.random_int(1000, 9999).'X', 'pelanggan_id' => $berpemilik ? Pelanggan::create(['nama' => 'Hendra', 'telepon' => '0812'])->id : null]);
        $id = $this->login($this->kasir)->postJson('/api/transaksi', ['jenis' => 'servis', 'kendaraan_id' => $k->id])->assertCreated()->json('data.id');
        $this->postJson("/api/transaksi/$id/jasa", ['nama' => 'Turun mesin', 'harga' => 100000, 'mekanik_id' => $this->budi->id])->assertOk();

        return $id;
    }

    private function saldo(string $kode): int
    {
        return (int) DB::table('jurnal_baris')->join('akuns', 'akuns.id', '=', 'jurnal_baris.akun_id')->where('akuns.kode', $kode)->sum(DB::raw('debit - kredit'));
    }

    public function test_bayar_sebagian_lalu_dicicil_sampai_lunas(): void
    {
        $id = $this->servis();
        $this->postJson("/api/transaksi/$id/bayar", ['metode_bayar' => 'tunai', 'dibayar' => 30000, 'bon' => true])->assertOk()
            ->assertJsonPath('data.status', 'lunas')->assertJsonPath('data.bon', 70000)->assertJsonPath('data.sisa_bon', 70000)->assertJsonPath('data.kembalian', 0);

        $this->assertSame(30000, $this->saldo('1101'));
        $this->assertSame(70000, $this->saldo('1303'));
        $this->getJson('/api/laporan/kas')->assertJsonPath('data.total_masuk', 30000);
        $this->getJson('/api/piutang')->assertJsonPath('total', 70000)->assertJsonPath('data.0.pelanggan.nama', 'Hendra');

        $this->postJson("/api/transaksi/$id/pelunasan", ['jumlah' => 80000, 'metode' => 'qris'])->assertUnprocessable();
        $this->postJson("/api/transaksi/$id/pelunasan", ['jumlah' => 50000, 'metode' => 'qris'])->assertOk()->assertJsonPath('data.sisa_bon', 20000)
            ->assertJsonPath('data.pelunasans.0.jumlah', 50000);
        $this->assertSame(20000, $this->saldo('1303'));
        $this->assertSame(50000, $this->saldo('1102'));
        $this->getJson('/api/laporan/kas')->assertJsonPath('data.total_masuk', 80000);

        $this->postJson("/api/transaksi/$id/pelunasan", ['jumlah' => 20000, 'metode' => 'tunai'])->assertOk()->assertJsonPath('data.sisa_bon', 0);
        $this->getJson('/api/piutang')->assertJsonPath('total', 0)->assertJsonCount(0, 'data');
        $this->postJson("/api/transaksi/$id/pelunasan", ['jumlah' => 1, 'metode' => 'tunai'])->assertUnprocessable();

        // laporan: omzet tetap penuh, cara bayar memisahkan bagian bon
        $hari = today()->format('Y-m-d');
        $res = $this->login($this->owner)->getJson("/api/laporan?dari=$hari&sampai=$hari")->assertJsonPath('data.ringkas.omzet', 100000);
        $this->assertEqualsCanonicalizing([['metode' => 'tunai', 'jumlah' => 1, 'total' => 30000], ['metode' => 'bon', 'jumlah' => 1, 'total' => 70000]], $res->json('data.metode'));
    }

    public function test_bon_butuh_pelanggan_dan_harus_kurang_dari_total(): void
    {
        $tanpa = $this->servis(false);
        $this->postJson("/api/transaksi/$tanpa/bayar", ['metode_bayar' => 'tunai', 'dibayar' => 0, 'bon' => true])->assertUnprocessable()->assertJsonValidationErrors('dibayar');

        $id = $this->servis();
        $this->postJson("/api/transaksi/$id/bayar", ['metode_bayar' => 'tunai', 'dibayar' => 100000, 'bon' => true])->assertUnprocessable();
        $this->postJson("/api/transaksi/$id/bayar", ['metode_bayar' => 'tunai', 'dibayar' => 0, 'bon' => true])->assertOk()->assertJsonPath('data.sisa_bon', 100000);
        $this->getJson('/api/laporan/kas')->assertJsonPath('data.total_masuk', 0);
    }

    public function test_batal_hanya_sebelum_bon_dicicil(): void
    {
        $a = $this->servis();
        $this->postJson("/api/transaksi/$a/bayar", ['metode_bayar' => 'tunai', 'dibayar' => 0, 'bon' => true])->assertOk();
        $this->login($this->owner)->postJson("/api/transaksi/$a/batal", ['alasan' => 'salah input'])->assertOk()->assertJsonPath('data.sisa_bon', 0);
        $this->assertSame(0, $this->saldo('1303'));

        $b = $this->servis();
        $this->postJson("/api/transaksi/$b/bayar", ['metode_bayar' => 'tunai', 'dibayar' => 0, 'bon' => true])->assertOk();
        $this->postJson("/api/transaksi/$b/pelunasan", ['jumlah' => 10000, 'metode' => 'tunai'])->assertOk();
        $this->login($this->owner)->postJson("/api/transaksi/$b/batal", ['alasan' => 'salah input'])->assertUnprocessable();
    }
}
