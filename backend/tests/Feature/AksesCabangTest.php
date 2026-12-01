<?php

namespace Tests\Feature;

use App\Models\Cabang;
use App\Models\Mekanik;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AksesCabangTest extends TestCase
{
    use RefreshDatabase;

    private User $ownerA;

    private User $ownerB;

    private Cabang $b;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.maks_cabang' => 3]);
        $this->ownerA = $this->akun('a', 'owner');
        $this->login($this->ownerA)->postJson('/api/cabang', $this->cabang('BKS', 'Bekasi'))->assertCreated();
        $this->b = Cabang::where('kode', 'BKS')->firstOrFail();
        $this->ownerB = User::where('username', 'bks')->firstOrFail();
    }

    private function akun(string $u, string $role, ?int $cabang = null): User
    {
        return User::create(['nama' => $u, 'username' => $u, 'password' => 'rahasia1', 'role' => $role, 'cabang_id' => $cabang]);
    }

    private function cabang(string $kode, string $nama, array $lain = []): array
    {
        return $lain + ['kode' => $kode, 'nama' => $nama, 'jenis' => 'motor', 'owner' => ['nama' => "Owner $nama", 'username' => strtolower($kode), 'password' => 'rahasia1']];
    }

    private function pusat(): User
    {
        $u = $this->akun('pusat', 'pusat');
        $u->forceFill(['cabang_id' => null])->save();

        return $u;
    }

    private function servis(User $u, string $plat = 'B1234XYZ'): array
    {
        return $this->login($u)->postJson('/api/transaksi', ['jenis' => 'servis', 'plat' => $plat])->assertCreated()->json('data');
    }

    public function test_data_tiap_cabang_terpisah_dan_nomor_memuat_kode(): void
    {
        $a = $this->servis($this->ownerA);
        $b = $this->servis($this->ownerB, 'B9999ZZ');
        $this->assertStringStartsWith('INV-PST-', $a['nomor']);
        $this->assertStringStartsWith('INV-BKS-', $b['nomor']);
        $this->assertLessThanOrEqual(20, strlen($b['nomor']));

        $this->login($this->ownerB)->getJson('/api/transaksi')->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $b['id']);
        $this->getJson("/api/transaksi/{$a['id']}")->assertNotFound();
        $this->postJson("/api/transaksi/{$a['id']}/batal", ['alasan' => 'iseng'])->assertNotFound();
        $this->getJson('/api/dashboard')->assertJsonPath('data.transaksi_terbuka', 1);
        $this->getJson('/api/papan')->assertOk();
    }

    public function test_mekanik_dan_pengguna_cabang_lain_tidak_terjangkau(): void
    {
        $m = Mekanik::create(['nama' => 'Andi', 'komisi_persen' => 40]); // cabang pertama
        $t = $this->servis($this->ownerB);
        $this->postJson("/api/transaksi/{$t['id']}/jasa", ['nama' => 'x', 'harga' => 1000, 'mekanik_id' => $m->id])->assertStatus(422);
        $this->getJson('/api/master/mekanik')->assertJsonPath('total', 0);
        $this->postJson('/api/master/pengguna', ['nama' => 'x', 'username' => 'xx', 'role' => 'mekanik', 'mekanik_id' => $m->id, 'password' => 'rahasia1'])->assertStatus(422);
        $this->getJson('/api/master/pengguna')->assertJsonPath('total', 1)->assertJsonPath('data.0.username', 'bks');
        $this->putJson("/api/master/pengguna/{$this->ownerA->id}", ['nama' => 'diambil', 'username' => 'a', 'role' => 'owner'])->assertNotFound();
        $this->postJson('/api/master/pengguna', ['nama' => 'p', 'username' => 'p2', 'role' => 'pusat', 'password' => 'rahasia1'])->assertStatus(422);

        $this->postJson('/api/master/pengguna', ['nama' => 'k', 'username' => 'kasirb', 'role' => 'kasir', 'password' => 'rahasia1'])->assertCreated();
        $this->assertSame($this->b->id, User::where('username', 'kasirb')->value('cabang_id'));
    }

    public function test_pusat_melihat_per_cabang_tanpa_bisa_mengubah(): void
    {
        $this->servis($this->ownerB);
        $pusat = $this->pusat();
        $this->login($pusat)->getJson('/api/transaksi')->assertJsonPath('total', 0);
        $this->getJson('/api/transaksi', ['X-Cabang' => $this->b->id])->assertJsonPath('total', 1);
        $this->getJson('/api/me', ['X-Cabang' => $this->b->id])->assertJsonPath('data.cabang.aktif.kode', 'BKS');
        $this->postJson('/api/transaksi', ['jenis' => 'servis', 'plat' => 'B1ZZ'], ['X-Cabang' => $this->b->id])->assertForbidden();
        $this->putJson('/api/pengaturan', [])->assertForbidden();
        $this->deleteJson('/api/master/jasa/1')->assertForbidden();
        $this->getJson('/api/cabang/ringkasan?dari=2026-01-01&sampai=2030-01-01')->assertOk()->assertJsonCount(2, 'data.cabang');
    }

    public function test_cabang_beda_pemilik_tertutup_untuk_pusat(): void
    {
        $this->login($this->ownerA)->postJson('/api/cabang', $this->cabang('DPK', 'Depok', ['pemilik_nama' => 'Bu Sari']))->assertCreated();
        $depok = Cabang::where('kode', 'DPK')->first();
        $this->login($this->pusat())->getJson('/api/transaksi', ['X-Cabang' => $depok->id])->assertForbidden();
        $this->getJson('/api/cabang/ringkasan?dari=2026-01-01&sampai=2030-01-01')->assertJsonCount(2, 'data.cabang');
    }

    public function test_hanya_pengelola_dan_dibatasi_jumlah_paket(): void
    {
        $this->login($this->ownerB)->postJson('/api/cabang', $this->cabang('DPK', 'Depok'))->assertForbidden();
        $this->getJson('/api/cabang/ringkasan?dari=2026-01-01&sampai=2026-01-02')->assertForbidden();

        config(['app.maks_cabang' => 2]);
        $this->login($this->ownerA)->postJson('/api/cabang', $this->cabang('DPK', 'Depok'))->assertStatus(422);
        $this->assertDatabaseMissing('users', ['username' => 'dpk']);

        // menonaktifkan membebaskan jatah; pengaktifan ulang tetap dihitung
        $this->putJson("/api/cabang/{$this->b->id}", ['aktif' => false])->assertOk()->assertJsonPath('data.pemilik_id', $this->b->pemilik_id);
        $this->postJson('/api/cabang', $this->cabang('DPK', 'Depok'))->assertCreated();
        $this->putJson("/api/cabang/{$this->b->id}", ['aktif' => true])->assertStatus(422);
        $this->putJson('/api/cabang/'.Cabang::utamaId(), ['aktif' => false])->assertStatus(422);
        $this->login($this->ownerB->fresh())->getJson('/api/me')->assertUnauthorized();
    }

    public function test_pengaturan_cabang_tidak_mengubah_cabang_lain(): void
    {
        $isi = ['nama_bengkel' => 'Diganti B', 'alamat' => 'Jl. Bekasi', 'telepon' => '021', 'logo' => '', 'footer_nota' => 'x', 'ukuran_nota' => '58', 'tema' => 'aura', 'warna' => 'blue', 'mode' => 'light', 'jenis_bengkel' => 'mobil'];
        $this->login($this->ownerB)->putJson('/api/pengaturan', $isi)->assertOk()
            ->assertJsonPath('data.alamat', 'Jl. Bekasi')->assertJsonPath('data.jenis_bengkel', 'mobil')->assertJsonPath('data.nama_bengkel', 'Tunas Bengkel');
        $this->login($this->ownerA)->getJson('/api/pengaturan')->assertJsonPath('data.alamat', '')->assertJsonPath('data.jenis_bengkel', 'motor')->assertJsonPath('data.cabang', 'Pusat');
    }

    public function test_riwayat_servis_terbawa_hanya_antar_cabang_sepemilik(): void
    {
        $t = $this->servis($this->ownerA);
        $kendaraan = $t['kendaraan_id'];
        $this->login($this->ownerB)->getJson("/api/kendaraan/$kendaraan/riwayat")->assertJsonPath('data.kunjungan', 1)->assertJsonPath('data.riwayat.0.cabang_lain', true);

        $this->b->update(['pemilik_id' => \App\Models\Pemilik::create(['nama' => 'Lain'])->id]);
        $this->getJson("/api/kendaraan/$kendaraan/riwayat")->assertJsonPath('data.kunjungan', 0);
    }

    public function test_harga_jasa_per_cabang_dan_daftar_jasa_hanya_diubah_cabang_pertama(): void
    {
        $kat = \App\Models\KategoriJasa::create(['nama' => 'Servis']);
        $isi = ['nama' => 'Tune up', 'kategori_id' => $kat->id, 'harga_standar' => 100000];
        $id = $this->login($this->ownerA)->postJson('/api/master/jasa', $isi)->assertCreated()->json('data.id');

        $this->login($this->ownerB)->getJson('/api/cari/jasa?q=tune')->assertJsonPath('data.0.harga_standar', 100000);
        $this->putJson("/api/master/jasa/$id", ['harga_standar' => 150000] + $isi)->assertOk();
        $this->putJson("/api/master/jasa/$id", ['nama' => 'Ganti nama'] + $isi)->assertStatus(422);
        $this->deleteJson("/api/master/jasa/$id")->assertStatus(422);
        $this->getJson('/api/cari/jasa?q=tune')->assertJsonPath('data.0.harga_standar', 150000);
        $this->login($this->ownerA)->getJson('/api/cari/jasa?q=tune')->assertJsonPath('data.0.harga_standar', 100000);
    }

    public function test_backup_hanya_untuk_owner_cabang_pertama(): void
    {
        $this->login($this->ownerB)->getJson('/api/backup')->assertForbidden();
        $this->login($this->pusat())->getJson('/api/backup')->assertForbidden();
    }
}
