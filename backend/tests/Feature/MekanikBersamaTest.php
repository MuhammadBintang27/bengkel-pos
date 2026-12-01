<?php

namespace Tests\Feature;

use App\Models\Mekanik;
use App\Models\SaldoMutasi;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MekanikBersamaTest extends TestCase
{
    use RefreshDatabase;

    private Mekanik $a;

    private Mekanik $b;

    private int $id;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = Mekanik::create(['nama' => 'Andi', 'komisi_persen' => 40]);
        $this->b = Mekanik::create(['nama' => 'Budi', 'komisi_persen' => 30]);
        $this->login(User::create(['nama' => 'Owner', 'username' => 'owner', 'password' => 'rahasia1', 'role' => 'owner']));
        $this->id = $this->postJson('/api/transaksi', ['jenis' => 'servis', 'plat' => 'B1234XYZ'])->assertCreated()->json('data.id');
    }

    private function jasa(array $d)
    {
        return $this->postJson("/api/transaksi/{$this->id}/jasa", $d + ['nama' => 'Turun mesin', 'harga' => 400000]);
    }

    private function porsi(float $a, float $b): array
    {
        return [['mekanik_id' => $this->a->id, 'porsi' => $a], ['mekanik_id' => $this->b->id, 'porsi' => $b]];
    }

    public function test_komisi_dibagi_menurut_porsi_dan_persen_masing_masing(): void
    {
        $res = $this->jasa(['mekaniks' => $this->porsi(60, 40)])->assertOk();
        $this->assertSame(144000, $res->json('data.total_komisi')); // 240.000×40% + 160.000×30%
        $this->assertCount(1, $res->json('data.jasas'), 'nota pelanggan tetap satu baris');
        $this->assertSame([96000, 48000], array_column($res->json('data.jasas.0.mekaniks'), 'komisi'));

        $this->postJson("/api/transaksi/{$this->id}/bayar", ['metode_bayar' => 'tunai', 'dibayar' => 400000])->assertOk();
        $this->assertSame(96000, (int) SaldoMutasi::where('mekanik_id', $this->a->id)->sum('jumlah'));
        $this->assertSame(48000, (int) SaldoMutasi::where('mekanik_id', $this->b->id)->sum('jumlah'));
        $lap = collect($this->getJson('/api/laporan?dari='.today()->format('Y-m-d').'&sampai='.today()->format('Y-m-d'))->assertOk()->json('data.komisi_mekanik'))->pluck('komisi', 'nama');
        $this->assertEquals(['Andi' => 96000, 'Budi' => 48000], $lap->all());

        $this->postJson("/api/transaksi/{$this->id}/batal", ['alasan' => 'salah input'])->assertOk();
        $this->assertSame(0, (int) SaldoMutasi::sum('jumlah'));
    }

    public function test_tanpa_porsi_dibagi_rata_dan_porsi_salah_ditolak(): void
    {
        $c = Mekanik::create(['nama' => 'Cici', 'komisi_persen' => 30]);
        $res = $this->jasa(['mekaniks' => [['mekanik_id' => $this->a->id], ['mekanik_id' => $this->b->id], ['mekanik_id' => $c->id]]])->assertOk();
        $this->assertEquals([33.34, 33.33, 33.33], array_column($res->json('data.jasas.0.mekaniks'), 'porsi'));

        $this->jasa(['mekaniks' => $this->porsi(60, 30)])->assertStatus(422)->assertJsonValidationErrors('mekaniks');
        $this->jasa(['mekaniks' => [['mekanik_id' => $this->a->id, 'porsi' => 50], ['mekanik_id' => $this->a->id, 'porsi' => 50]]])->assertStatus(422);
        $this->jasa(['mekaniks' => []])->assertStatus(422);
        $this->jasa([])->assertStatus(422)->assertJsonValidationErrors('mekanik_id');
        $this->assertDatabaseCount('transaksi_jasas', 1);
    }

    public function test_ubah_harga_dan_mekanik_memakai_persen_salinan(): void
    {
        $this->jasa(['mekanik_id' => $this->a->id])->assertOk();
        $row = Transaksi::find($this->id)->jasas()->first()->id;
        $this->a->update(['komisi_persen' => 90]); // perubahan master tidak mengubah baris lama

        $url = "/api/transaksi/{$this->id}/jasa/$row";
        $this->assertSame(80000, $this->putJson($url, ['harga' => 200000])->assertOk()->json('data.total_komisi'));
        $this->assertSame(70000, $this->putJson($url, ['mekaniks' => $this->porsi(50, 50)])->assertOk()->json('data.total_komisi'));
        $this->assertSame(60000, $this->putJson($url, ['mekanik_id' => $this->b->id])->assertOk()->json('data.total_komisi'));
        $this->assertDatabaseCount('transaksi_jasa_mekaniks', 1);
    }

    public function test_dua_mekanik_melihat_pekerjaan_yang_sama_dan_kasir_tidak_melihat_komisi(): void
    {
        $this->jasa(['mekaniks' => $this->porsi(50, 50)])->assertOk();
        foreach ([$this->a, $this->b] as $m) {
            $u = User::create(['nama' => $m->nama, 'username' => 'm'.$m->id, 'password' => 'rahasia1', 'role' => 'mekanik', 'mekanik_id' => $m->id]);
            $this->login($u)->getJson('/api/mekanik/pekerjaan')->assertOk()->assertJsonPath('data.0.jasa_saya.0', 'Turun mesin');
        }
        $kasir = User::create(['nama' => 'Kasir', 'username' => 'kasir', 'password' => 'rahasia1', 'role' => 'kasir']);
        $j = $this->login($kasir)->getJson("/api/transaksi/{$this->id}")->assertOk()->json('data.jasas.0');
        $this->assertArrayNotHasKey('komisi', $j);
        $this->assertArrayNotHasKey('komisi', $j['mekaniks'][0]);
        $this->assertArrayNotHasKey('komisi_persen', $j['mekaniks'][0]);
    }

    public function test_migrasi_memindahkan_data_lama(): void
    {
        $this->jasa(['mekanik_id' => $this->a->id])->assertOk();
        $migrasi = require database_path('migrations/2026_12_01_100000_jasa_banyak_mekanik.php');
        $migrasi->down();
        $this->assertSame($this->a->id, (int) DB::table('transaksi_jasas')->value('mekanik_id'));
        $migrasi->up();

        $m = DB::table('transaksi_jasa_mekaniks')->get();
        $this->assertCount(1, $m);
        $this->assertEquals([$this->a->id, 100, 40, 160000], [$m[0]->mekanik_id, $m[0]->porsi, $m[0]->komisi_persen, $m[0]->komisi]);
    }
}
