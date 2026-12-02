<?php

namespace Tests\Feature;

use App\Models\KategoriSparepart;
use App\Models\Satuan;
use App\Models\Sparepart;
use App\Models\StokMutasi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StokOpnameTest extends TestCase
{
    use RefreshDatabase;

    private function barang(string $kode, float $stok, int $hpp): Sparepart
    {
        $s = new Sparepart;
        $s->forceFill(['kode' => $kode, 'nama' => "Barang $kode", 'kategori_id' => KategoriSparepart::firstOrCreate(['nama' => 'Umum'])->id,
            'satuan_dasar_id' => Satuan::firstOrCreate(['nama' => 'pcs'])->id, 'stok' => $stok, 'hpp' => $hpp, 'aktif' => true])->save();

        return $s;
    }

    public function test_banyak_barang_sekaligus_yang_sama_dilewati(): void
    {
        $a = $this->barang('A', 10, 1000);
        $b = $this->barang('B', 5, 2000);
        $owner = User::create(['nama' => 'Owner', 'username' => 'owner', 'password' => 'rahasia1', 'role' => 'owner']);

        $this->login($owner)->postJson('/api/stok/opname', ['keterangan' => 'Akhir bulan', 'items' => [
            ['sparepart_id' => $a->id, 'stok_baru' => 8],
            ['sparepart_id' => $b->id, 'stok_baru' => 5],
        ]])->assertOk()->assertJsonPath('data.diubah', 1)->assertJsonPath('data.sama', 1)->assertJsonPath('data.nilai_selisih', -2000);

        $this->assertEquals(8, $a->fresh()->stok);
        $this->assertSame('Stok opname: Akhir bulan', StokMutasi::where('sparepart_id', $a->id)->value('keterangan'));
        $this->assertSame(0, StokMutasi::where('sparepart_id', $b->id)->count());
    }

    public function test_boleh_sambil_berjualan(): void
    {
        $a = $this->barang('A', 10, 1000);
        $b = $this->barang('B', 10, 1000);
        $owner = User::create(['nama' => 'Owner', 'username' => 'owner', 'password' => 'rahasia1', 'role' => 'owner']);
        $jam = now()->toIso8601String();

        // dihitung: A ada 10 (sesuai), B ada 9 (hilang 1); lalu masing-masing terjual 2 sebelum disimpan
        $this->travel(5)->minutes();
        foreach ([$a, $b] as $x) {
            app(\App\Services\StokService::class)->ubah($x->id, -2, 'keluar', $owner);
        }
        $this->login($owner)->postJson('/api/stok/opname', ['keterangan' => 'Opname sambil buka', 'items' => [
            ['sparepart_id' => $a->id, 'stok_baru' => 10, 'dihitung_at' => $jam],
            ['sparepart_id' => $b->id, 'stok_baru' => 9, 'dihitung_at' => $jam],
        ]])->assertOk()->assertJsonPath('data.diubah', 1);

        $this->assertEquals(8, $a->fresh()->stok); // penjualan tidak ikut "dikoreksi"
        $this->assertEquals(7, $b->fresh()->stok); // hanya selisih hitung yang disesuaikan
    }

    public function test_hanya_owner(): void
    {
        $a = $this->barang('A', 10, 1000);
        $kasir = User::create(['nama' => 'Kasir', 'username' => 'kasir', 'password' => 'rahasia1', 'role' => 'kasir']);

        $this->login($kasir)->postJson('/api/stok/opname', ['keterangan' => 'x opname', 'items' => [['sparepart_id' => $a->id, 'stok_baru' => 1]]])->assertForbidden();
    }
}
