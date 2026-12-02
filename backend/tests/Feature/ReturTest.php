<?php

namespace Tests\Feature;

use App\Models\KategoriSparepart;
use App\Models\Kendaraan;
use App\Models\Pelanggan;
use App\Models\Satuan;
use App\Models\Sparepart;
use App\Models\SparepartSatuan;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReturTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Sparepart $busi;
    private int $pcs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::create(['nama' => 'Owner', 'username' => 'owner', 'password' => 'rahasia1', 'role' => 'owner']);
        $this->pcs = Satuan::create(['nama' => 'pcs'])->id;
        $this->busi = new Sparepart;
        $this->busi->forceFill(['kode' => 'BSI', 'nama' => 'Busi', 'kategori_id' => KategoriSparepart::create(['nama' => 'Umum'])->id,
            'satuan_dasar_id' => $this->pcs, 'stok' => 10, 'hpp' => 15000, 'aktif' => true])->save();
        SparepartSatuan::create(['sparepart_id' => $this->busi->id, 'satuan_id' => $this->pcs, 'isi' => 1, 'harga_jual' => 20000]);
    }

    private function saldo(string $kode): int
    {
        return (int) DB::table('jurnal_baris')->join('akuns', 'akuns.id', '=', 'jurnal_baris.akun_id')->where('akuns.kode', $kode)->sum(DB::raw('debit - kredit'));
    }

    /** Penjualan 3 busi (60.000); bila $bon, 0 dibayar dulu. */
    private function jual(bool $bon = false): array
    {
        $k = Kendaraan::create(['plat' => 'B1X', 'pelanggan_id' => Pelanggan::create(['nama' => 'Hendra'])->id]);
        $id = $this->login($this->owner)->postJson('/api/transaksi', ['jenis' => 'servis', 'kendaraan_id' => $k->id])->json('data.id');
        $baris = $this->postJson("/api/transaksi/$id/sparepart", ['sparepart_id' => $this->busi->id, 'satuan_id' => $this->pcs, 'qty' => 3])->json('data.spareparts.0.id');
        $this->postJson("/api/transaksi/$id/bayar", $bon ? ['metode_bayar' => 'tunai', 'dibayar' => 0, 'bon' => true] : ['metode_bayar' => 'tunai', 'dibayar' => 60000])->assertOk();

        return [$id, $baris];
    }

    public function test_retur_pelanggan_mengembalikan_stok_uang_dan_laba(): void
    {
        [$id, $baris] = $this->jual();
        $retur = fn (float $qty) => $this->postJson('/api/retur', ['jenis' => 'pelanggan', 'sumber_id' => $id, 'items' => [['id' => $baris, 'qty_dasar' => $qty]], 'alasan' => 'cacat', 'sumber' => 'laci']);

        $retur(4)->assertUnprocessable(); // lebih dari yang dibeli
        $retur(2)->assertCreated()->assertJsonPath('data.total', 40000)->assertJsonPath('data.tunai', 40000)->assertJsonPath('data.hpp', 30000);
        $retur(2)->assertUnprocessable(); // sisa tinggal 1
        $this->getJson("/api/retur/sumber/pelanggan/$id")->assertJsonPath('data.baris.0.sisa', 1);

        $this->assertEquals(9, $this->busi->fresh()->stok); // 10 − 3 + 2
        $this->assertSame(20000, $this->saldo('1101')); // 60.000 masuk − 40.000 kembali
        $this->assertSame(-20000, $this->saldo('4102'));
        $this->getJson('/api/laporan/kas')->assertJsonPath('data.total_keluar', 40000);
        $hari = today()->format('Y-m-d');
        $this->getJson("/api/laporan?dari=$hari&sampai=$hari")->assertJsonPath('data.ringkas.retur', 40000)->assertJsonPath('data.ringkas.laba_kotor', 5000); // 60.000 − 45.000 − 40.000 + 30.000

        $this->postJson("/api/transaksi/$id/batal", ['alasan' => 'salah'])->assertUnprocessable();
    }

    public function test_retur_pelanggan_memotong_bon_dulu(): void
    {
        [$id, $baris] = $this->jual(bon: true);
        $this->postJson('/api/retur', ['jenis' => 'pelanggan', 'sumber_id' => $id, 'items' => [['id' => $baris, 'qty_dasar' => 1]], 'alasan' => 'cacat'])
            ->assertCreated()->assertJsonPath('data.potong', 20000)->assertJsonPath('data.tunai', 0);
        $this->getJson("/api/transaksi/$id")->assertJsonPath('data.sisa_bon', 40000);
        $this->assertSame(40000, $this->saldo('1303'));
    }

    public function test_retur_ke_supplier_tempo_memotong_utang_lunas_uang_kembali(): void
    {
        $this->login($this->owner);
        $sup = Supplier::create(['nama' => 'Toko A'])->id;
        $terima = fn (string $bayar) => $this->postJson('/api/pembelian', ['supplier_id' => $sup, 'tanggal_faktur' => today()->format('Y-m-d'),
            'items' => [['sparepart_id' => $this->busi->id, 'satuan_id' => $this->pcs, 'qty' => 5, 'harga' => 12000]],
            'terima' => $bayar === 'tempo' ? ['status_bayar' => 'tempo', 'jatuh_tempo' => today()->addDays(30)->format('Y-m-d')] : ['status_bayar' => 'lunas', 'metode_bayar' => 'transfer', 'sumber' => 'luar']])
            ->assertCreated()->json('data');

        $tempo = $terima('tempo');
        $item = $tempo['items'][0]['id'];
        $this->postJson('/api/retur', ['jenis' => 'supplier', 'sumber_id' => $tempo['id'], 'items' => [['id' => $item, 'qty_dasar' => 2]], 'alasan' => 'rusak'])
            ->assertCreated()->assertJsonPath('data.potong', 24000);
        $this->assertSame(36000, \App\Models\Pembelian::find($tempo['id'])->total);
        $this->assertEquals(13, $this->busi->fresh()->stok); // 10 + 5 − 2
        $this->postJson("/api/pembelian/{$tempo['id']}/batal", ['alasan' => 'salah'])->assertUnprocessable();

        $lunas = $terima('lunas');
        $this->postJson('/api/retur', ['jenis' => 'supplier', 'sumber_id' => $lunas['id'], 'items' => [['id' => $lunas['items'][0]['id'], 'qty_dasar' => 1]], 'alasan' => 'rusak'])->assertUnprocessable(); // uangnya ke mana?
        $this->postJson('/api/retur', ['jenis' => 'supplier', 'sumber_id' => $lunas['id'], 'items' => [['id' => $lunas['items'][0]['id'], 'qty_dasar' => 1]], 'alasan' => 'rusak', 'sumber' => 'laci'])
            ->assertCreated()->assertJsonPath('data.tunai', 12000);
        $this->getJson('/api/laporan/kas')->assertJsonPath('data.total_keluar', -12000);
        $this->assertSame(-36000, $this->saldo('2101')); // utang tempo 60.000 − retur 24.000
        $this->assertSame(84000, $this->saldo('1201')); // 2 × 60.000 masuk − 24.000 − 12.000 diretur
        $this->assertSame(12000, $this->saldo('1101'));
    }
}
