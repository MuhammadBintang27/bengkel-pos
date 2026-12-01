<?php

namespace Tests\Feature;

use App\Models\Cabang;
use App\Models\KategoriSparepart;
use App\Models\Satuan;
use App\Models\Sparepart;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StokPerCabangTest extends TestCase
{
    use RefreshDatabase;

    private Cabang $a;

    private Cabang $b;

    private User $ownerA;

    private User $ownerB;

    private int $id;

    private array $isian;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = Cabang::first();
        $this->ownerA = User::create(['nama' => 'A', 'username' => 'a', 'password' => 'rahasia1', 'role' => 'owner', 'cabang_id' => $this->a->id]);
        $pcs = Satuan::create(['nama' => 'pcs']);
        $this->isian = [
            'kode' => 'BSI', 'nama' => 'Busi', 'kategori_id' => KategoriSparepart::create(['nama' => 'Busi'])->id, 'satuan_dasar_id' => $pcs->id,
            'stok_min' => 2, 'stok_awal' => 10, 'hpp' => 15000, 'satuans' => [['satuan_id' => $pcs->id, 'isi' => 1, 'harga_jual' => 22000]],
        ];
        $this->id = $this->login($this->ownerA)->postJson('/api/sparepart', $this->isian)->assertCreated()->json('data.id');
        $this->b = Cabang::create(['kode' => 'BKS', 'nama' => 'Bekasi', 'pemilik_id' => $this->a->pemilik_id]);
        $this->ownerB = User::create(['nama' => 'B', 'username' => 'b', 'password' => 'rahasia1', 'role' => 'owner', 'cabang_id' => $this->b->id]);
    }

    private function jual(User $u, int $harga = 22000)
    {
        return $this->login($u)->postJson('/api/penjualan', [
            'items' => [['sparepart_id' => $this->id, 'satuan_id' => $this->isian['satuan_dasar_id'], 'qty' => 1]],
            'metode_bayar' => 'tunai', 'dibayar' => 100000, 'total' => $harga,
        ]);
    }

    private function ubah(User $u, array $d)
    {
        $isi = array_diff_key($d + $this->isian, ['stok_awal' => 1, 'hpp' => 1]);

        return $this->login($u)->putJson("/api/sparepart/{$this->id}", $isi);
    }

    public function test_cabang_baru_melihat_barang_tanpa_stok_dan_harga(): void
    {
        $this->login($this->ownerB)->getJson("/api/sparepart/{$this->id}")->assertOk()
            ->assertJsonPath('data.stok', 0)->assertJsonPath('data.hpp', 0)->assertJsonPath('data.satuans.0.harga_jual', null);
        // belum dijual di sini, tetapi tampil karena cabang lain punya stoknya
        $r = $this->getJson('/api/cari/sparepart?q=busi')->assertJsonCount(1, 'data')->assertJsonCount(0, 'data.0.satuans')
            ->assertJsonPath('data.0.cabang_lain.0.cabang_id', $this->a->id)->assertJsonPath('data.0.cabang_lain.0.stok', 10);
        $this->assertArrayNotHasKey('hpp', $r->json('data.0.cabang_lain.0'));
        $this->getJson('/api/cari/sparepart?page=1')->assertJsonPath('total', 1);
        $this->getJson('/api/cari/sparepart?q=busi&beli=1')->assertJsonCount(1, 'data')->assertJsonCount(1, 'data.0.satuans'); // tetap bisa diterima dari supplier
        $this->jual($this->ownerB)->assertStatus(422);
    }

    public function test_petunjuk_cabang_lain_hanya_untuk_yang_habis_di_sini(): void
    {
        $this->login($this->ownerA)->getJson('/api/cari/sparepart?q=busi')->assertJsonCount(0, 'data.0.cabang_lain'); // stok sendiri ada
        DB::table('sparepart_cabangs')->update(['stok' => 0]);
        $this->login($this->ownerB)->getJson('/api/cari/sparepart?q=busi')->assertJsonCount(0, 'data'); // tidak ada di mana pun
        $this->login($this->ownerA)->getJson('/api/cari/sparepart?q=busi')->assertJsonCount(1, 'data')->assertJsonCount(0, 'data.0.cabang_lain');
    }

    public function test_harga_stok_minimum_dan_penjualan_terpisah(): void
    {
        $this->ubah($this->ownerB, ['stok_min' => 7, 'satuans' => [['satuan_id' => $this->isian['satuan_dasar_id'], 'isi' => 1, 'harga_jual' => 30000]]])->assertOk();
        $this->jual($this->ownerB, 30000)->assertStatus(422); // harga ada, stok cabang B kosong
        $this->jual($this->ownerA)->assertCreated();

        $this->login($this->ownerA)->getJson("/api/sparepart/{$this->id}")
            ->assertJsonPath('data.stok', 9)->assertJsonPath('data.stok_min', 2)->assertJsonPath('data.satuans.0.harga_jual', 22000);
        $this->login($this->ownerB)->getJson("/api/sparepart/{$this->id}")
            ->assertJsonPath('data.stok', 0)->assertJsonPath('data.stok_min', 7)->assertJsonPath('data.satuans.0.harga_jual', 30000);
        $this->login($this->ownerA)->getJson('/api/stok')->assertJsonPath('data.0.stok', 9);
    }

    public function test_cabang_lain_tidak_bisa_mengubah_daftar_bersama(): void
    {
        $this->ubah($this->ownerB, ['nama' => 'Busi lain'])->assertStatus(422)->assertJsonValidationErrors('nama');
        $this->ubah($this->ownerB, ['satuans' => [['satuan_id' => $this->isian['satuan_dasar_id'], 'isi' => 1, 'harga_jual' => 1, 'barcode' => '999']]])->assertStatus(422);
        $this->ubah($this->ownerA, ['nama' => 'Busi NGK'])->assertOk();
    }

    public function test_hapus_dengan_banyak_cabang_hanya_menonaktifkan_di_cabang_itu(): void
    {
        $this->login($this->ownerB)->deleteJson("/api/sparepart/{$this->id}")->assertOk();

        $this->assertFalse(Cabang::pakai($this->b->id, fn () => Sparepart::find($this->id)->aktif));
        $this->assertTrue(Cabang::pakai($this->a->id, fn () => Sparepart::find($this->id)->aktif));
    }

    public function test_nama_rak_boleh_sama_di_cabang_berbeda(): void
    {
        foreach ([$this->ownerA, $this->ownerB] as $u) {
            $this->login($u)->postJson('/api/master/rak', ['nama' => 'A1'])->assertCreated();
            $this->postJson('/api/master/rak', ['nama' => 'A1'])->assertStatus(422);
        }
    }

    public function test_migrasi_menjaga_stok_dan_harga_lama(): void
    {
        $migrasi = require database_path('migrations/2026_12_01_120000_stok_dan_harga_per_cabang.php');
        $migrasi->down();
        $this->assertEquals([10, 15000, 22000], [DB::table('spareparts')->value('stok'), DB::table('spareparts')->value('hpp'), DB::table('sparepart_satuans')->value('harga_jual')]);

        $migrasi->up();

        $sp = Cabang::pakai($this->a->id, fn () => Sparepart::with('satuans')->find($this->id));
        $this->assertEquals([10, 15000, 2, 22000], [$sp->stok, $sp->hpp, $sp->stok_min, $sp->satuans[0]->harga_jual]);
        $this->assertSame(0.0, Cabang::pakai($this->b->id, fn () => Sparepart::find($this->id)->stok));
        $this->assertDatabaseCount('sparepart_satuans', 1);
    }
}
