<?php

namespace Tests\Feature;

use App\Models\Cabang;
use App\Models\KategoriSparepart;
use App\Models\Pemilik;
use App\Models\Satuan;
use App\Models\Sparepart;
use App\Models\StokMutasi;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TransferTest extends TestCase
{
    use RefreshDatabase;

    private Cabang $a;

    private Cabang $b;

    private User $ownerA;

    private User $ownerB;

    private User $kasirB;

    private int $sp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = Cabang::first();
        $this->ownerA = $this->akun('a', 'owner', $this->a);
        $pcs = Satuan::create(['nama' => 'pcs']);
        $this->sp = $this->login($this->ownerA)->postJson('/api/sparepart', [
            'kode' => 'BSI', 'nama' => 'Busi', 'kategori_id' => KategoriSparepart::create(['nama' => 'Busi'])->id, 'satuan_dasar_id' => $pcs->id,
            'stok_min' => 0, 'stok_awal' => 12, 'hpp' => 15000, 'satuans' => [['satuan_id' => $pcs->id, 'isi' => 1, 'harga_jual' => 22000]],
        ])->assertCreated()->json('data.id');
        $this->b = Cabang::create(['kode' => 'BKS', 'nama' => 'Bekasi', 'pemilik_id' => $this->a->pemilik_id]);
        $this->ownerB = $this->akun('b', 'owner', $this->b);
        $this->kasirB = $this->akun('kb', 'kasir', $this->b);
    }

    private function akun(string $u, string $role, Cabang $c): User
    {
        return User::create(['nama' => $u, 'username' => $u, 'password' => 'rahasia1', 'role' => $role, 'cabang_id' => $c->id]);
    }

    private function minta(int $qty = 5): array
    {
        return $this->login($this->kasirB)->postJson('/api/transfer', ['cabang_id' => $this->a->id, 'arah' => 'minta', 'items' => [['sparepart_id' => $this->sp, 'qty' => $qty]]])
            ->assertCreated()->json('data');
    }

    private function aksi(User $u, array $t, string $aksi, array $isi = [])
    {
        return $this->login($u)->postJson("/api/transfer/{$t['id']}/$aksi", $isi);
    }

    private function jumlah(array $t, float $qty, array $lain = []): array
    {
        return ['items' => [['id' => $t['items'][0]['id'], 'qty' => $qty] + $lain]];
    }

    private function sampaiDikirim(int $qty = 5, array $harga = []): array
    {
        $t = $this->minta($qty);
        $this->aksi($this->ownerA, $t, 'setujui', $this->jumlah($t, $qty, $harga))->assertOk();
        if ($harga) {
            $this->aksi($this->ownerB, $t, 'setuju-harga')->assertOk();
        }
        $this->aksi($this->ownerA, $t, 'kirim')->assertOk();

        return $t;
    }

    private function stok(Cabang $c): array
    {
        return Cabang::pakai($c->id, function () {
            $s = Sparepart::with('satuans')->find($this->sp);

            return [$s->stok, $s->hpp, $s->satuans[0]->harga_jual];
        });
    }

    private function saldo(Cabang $c, string $kode): int
    {
        return (int) DB::table('jurnal_baris')->join('jurnals', 'jurnals.id', '=', 'jurnal_baris.jurnal_id')->join('akuns', 'akuns.id', '=', 'jurnal_baris.akun_id')
            ->where('jurnals.cabang_id', $c->id)->where('akuns.kode', $kode)->selectRaw('coalesce(sum(debit),0) - coalesce(sum(kredit),0) as s')->value('s');
    }

    private function persediaanCocok(Cabang $c): void
    {
        [$stok, $hpp] = $this->stok($c);
        $this->assertSame((int) round($stok * $hpp), $this->saldo($c, '1201'), "persediaan {$c->nama}");
        $this->assertSame((float) $stok, (float) StokMutasi::withoutGlobalScope('cabang')->where('cabang_id', $c->id)->sum('qty'), "kartu stok {$c->nama}");
    }

    public function test_sepemilik_pindah_barang_senilai_modal_tanpa_pembayaran(): void
    {
        $t = $this->sampaiDikirim();
        $this->assertEquals([7, 15000], array_slice($this->stok($this->a), 0, 2));
        $this->assertSame(0.0, $this->stok($this->b)[0], 'belum diterima: belum bisa dijual');
        $this->assertSame(75000, $this->saldo($this->a, '1202'));

        $this->aksi($this->kasirB, $t, 'terima', $this->jumlah($t, 5))->assertOk()->assertJsonPath('data.status', 'diterima')->assertJsonPath('data.status_bayar', null);

        $this->assertEquals([5, 15000, 22000], $this->stok($this->b), 'modal dan harga jual usulan ikut');
        $this->assertSame(0, $this->saldo($this->a, '1202'));
        $this->assertSame(0, $this->saldo($this->a, '3301') + $this->saldo($this->b, '3301'));
        $this->assertSame(0, $this->saldo($this->a, '4103'), 'bukan omzet');
        $this->persediaanCocok($this->a);
        $this->persediaanCocok($this->b);
        $this->login($this->ownerB)->getJson('/api/akuntansi/neraca')->assertOk()->assertJsonPath('data.cek_persediaan.selisih', 0);
    }

    public function test_diterima_kurang_wajib_pilih_kembali_atau_hilang(): void
    {
        $t = $this->sampaiDikirim();
        $this->aksi($this->kasirB, $t, 'terima', $this->jumlah($t, 4))->assertStatus(422)->assertJsonValidationErrors('selisih');
        $this->aksi($this->kasirB, $t, 'terima', $this->jumlah($t, 6))->assertStatus(422);
        $this->aksi($this->kasirB, $t, 'terima', $this->jumlah($t, 4) + ['selisih' => 'kembali'])->assertOk();

        $this->assertSame(8.0, $this->stok($this->a)[0]);
        $this->assertSame(4.0, $this->stok($this->b)[0]);
        $this->assertSame(0, $this->saldo($this->a, '1202'));
        $this->persediaanCocok($this->a);
        $this->persediaanCocok($this->b);
    }

    public function test_barang_hilang_menjadi_beban_pengirim(): void
    {
        $t = $this->sampaiDikirim();
        $this->aksi($this->kasirB, $t, 'terima', $this->jumlah($t, 3) + ['selisih' => 'hilang'])->assertOk();

        $this->assertSame(7.0, $this->stok($this->a)[0]);
        $this->assertSame(30000, $this->saldo($this->a, '5301'));
        $this->assertSame(0, $this->saldo($this->a, '1202'));
        $this->persediaanCocok($this->a);
        $this->persediaanCocok($this->b);
    }

    public function test_hak_langkah_dan_urutan_status(): void
    {
        $t = $this->minta();
        $this->aksi($this->ownerB, $t, 'setujui', $this->jumlah($t, 5))->assertStatus(422); // bukan pengirim
        $this->aksi($this->ownerA, $t, 'kirim')->assertStatus(422);                       // belum disetujui
        $this->aksi($this->akun('ka', 'kasir', $this->a), $t, 'setujui', $this->jumlah($t, 5))->assertStatus(422);
        $this->aksi($this->ownerA, $t, 'setujui', $this->jumlah($t, 0))->assertStatus(422);
        $this->aksi($this->ownerA, $t, 'setujui', $this->jumlah($t, 5))->assertOk();
        $this->aksi($this->kasirB, $t, 'terima', $this->jumlah($t, 5))->assertStatus(422); // belum dikirim
        $this->aksi($this->ownerA, $t, 'kirim')->assertOk();
        $this->aksi($this->ownerA, $t, 'kirim')->assertStatus(422);                       // tidak dua kali
        $this->aksi($this->ownerA, $t, 'batal', ['alasan' => 'telat'])->assertStatus(422);
        $this->assertSame(7.0, $this->stok($this->a)[0]);

        $c = Cabang::create(['kode' => 'DPK', 'nama' => 'Depok', 'pemilik_id' => $this->a->pemilik_id]);
        $this->login($this->akun('c', 'owner', $c))->getJson("/api/transfer/{$t['id']}")->assertNotFound();
        $this->getJson('/api/transfer')->assertJsonPath('total', 0);
    }

    public function test_stok_kurang_membatalkan_pengiriman(): void
    {
        $t = $this->minta(50);
        $this->aksi($this->ownerA, $t, 'setujui', $this->jumlah($t, 50))->assertOk();
        $this->aksi($this->ownerA, $t, 'kirim')->assertStatus(422);

        $this->assertSame(12.0, $this->stok($this->a)[0]);
        $this->assertSame('disetujui', Transfer::find($t['id'])->status);
    }

    public function test_tolak_dan_kirim_langsung(): void
    {
        $t = $this->minta();
        $this->aksi($this->ownerA, $t, 'tolak', ['alasan' => 'stok dipakai'])->assertOk()->assertJsonPath('data.status', 'ditolak');

        $isi = ['cabang_id' => $this->b->id, 'arah' => 'kirim', 'items' => [['sparepart_id' => $this->sp, 'qty' => 2]]];
        $this->login($this->akun('ka', 'kasir', $this->a))->postJson('/api/transfer', $isi)->assertForbidden();
        $this->login($this->ownerA)->postJson('/api/transfer', $isi)->assertCreated()->assertJsonPath('data.status', 'disetujui');
        $this->postJson('/api/transfer', ['cabang_id' => $this->a->id] + $isi)->assertStatus(422);
    }

    public function test_beda_pemilik_jual_beli_dengan_persetujuan_harga_dan_tagihan(): void
    {
        $this->b->update(['pemilik_id' => Pemilik::create(['nama' => 'Bu Sari'])->id]);
        $t = $this->minta();
        $this->aksi($this->ownerA, $t, 'setujui', $this->jumlah($t, 5, ['harga' => 18000]))->assertOk()->assertJsonPath('data.status', 'menunggu_harga');
        $this->aksi($this->ownerA, $t, 'kirim')->assertStatus(422); // penerima belum setuju harga
        $this->aksi($this->kasirB, $t, 'setuju-harga')->assertStatus(422);
        $res = $this->aksi($this->ownerB, $t, 'setuju-harga')->assertOk();
        $this->assertArrayNotHasKey('hpp', $res->json('data.items.0'), 'modal pengirim tertutup untuk pemilik lain');
        $this->aksi($this->ownerA, $t, 'kirim')->assertOk()->assertJsonPath('data.items.0.hpp', 15000);
        $this->aksi($this->kasirB, $t, 'terima', $this->jumlah($t, 4) + ['selisih' => 'kembali'])->assertOk()
            ->assertJsonPath('data.total', 72000)->assertJsonPath('data.status_bayar', 'belum');

        $this->assertEquals([4, 18000], array_slice($this->stok($this->b), 0, 2));
        $this->assertSame(72000, $this->saldo($this->a, '1302'));
        $this->assertSame(-72000, $this->saldo($this->a, '4103'));
        $this->assertSame(60000, $this->saldo($this->a, '5101'));
        $this->assertSame(-72000, $this->saldo($this->b, '2102'));

        $this->aksi($this->ownerB, $t, 'bayar', ['metode_bayar' => 'tunai'])->assertStatus(422); // yang berpiutang yang menandai
        $this->aksi($this->ownerA, $t, 'bayar', ['metode_bayar' => 'tunai'])->assertOk()->assertJsonPath('data.status_bayar', 'lunas');
        $this->assertSame(0, $this->saldo($this->a, '1302') + $this->saldo($this->b, '2102'));
        $this->login($this->ownerA)->getJson('/api/laporan/kas')->assertJsonPath('data.total_masuk', 72000);
        $this->login($this->ownerB)->getJson('/api/laporan/kas')->assertJsonPath('data.total_keluar', 72000);
        $this->persediaanCocok($this->a);
        $this->persediaanCocok($this->b);
    }

    public function test_cari_barang_menampilkan_stok_kedua_cabang_tanpa_modal(): void
    {
        $r = $this->login($this->kasirB)->getJson("/api/transfer/barang?cabang_id={$this->a->id}&q=busi")->assertOk()
            ->assertJsonPath('data.0.stok', 0)->assertJsonPath('data.0.stok_lawan', 12);
        $this->assertArrayNotHasKey('hpp', $r->json('data.0'));
    }
}
