<?php

namespace Tests\Feature;

use App\Models\Pengeluaran;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PengeluaranTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $kasir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::create(['nama' => 'Owner', 'username' => 'owner', 'password' => 'rahasia1', 'role' => 'owner']);
        $this->kasir = User::create(['nama' => 'Kasir', 'username' => 'kasir', 'password' => 'rahasia1', 'role' => 'kasir']);
    }

    private function saldo(string $kode): int
    {
        return (int) DB::table('jurnal_baris')->join('akuns', 'akuns.id', '=', 'jurnal_baris.akun_id')->where('akuns.kode', $kode)->sum(DB::raw('debit - kredit'));
    }

    public function test_kasir_mencatat_dari_laci_hari_ini_dan_masuk_kas_jurnal_laporan(): void
    {
        $kemarin = today()->subDay()->format('Y-m-d');
        $this->login($this->kasir)->postJson('/api/pengeluaran', ['kategori' => 'Bensin', 'jumlah' => 20000, 'sumber' => 'luar', 'tanggal' => $kemarin])->assertCreated();

        $p = Pengeluaran::first();
        $this->assertSame([today()->format('Y-m-d'), 'laci'], [$p->tanggal->format('Y-m-d'), $p->sumber]); // kasir dipaksa laci hari ini
        $this->assertSame(20000, $this->saldo('5401'));
        $this->assertSame(-20000, $this->saldo('1101'));

        $this->getJson('/api/laporan/kas')->assertJsonPath('data.total_keluar', 20000)->assertJsonPath('data.keluar.0.jenis', 'pengeluaran');
        $hari = today()->format('Y-m-d');
        $this->login($this->owner)->getJson("/api/laporan?dari=$hari&sampai=$hari")
            ->assertJsonPath('data.ringkas.pengeluaran', 20000)->assertJsonPath('data.ringkas.laba_bersih', -20000)
            ->assertJsonPath('data.pengeluaran.0.kategori', 'Bensin');
    }

    public function test_hanya_owner_yang_membatalkan_dan_jurnal_dibalik(): void
    {
        $this->login($this->kasir)->postJson('/api/pengeluaran', ['kategori' => 'Listrik', 'jumlah' => 50000, 'sumber' => 'laci', 'tanggal' => today()->format('Y-m-d')])->assertCreated();
        $id = Pengeluaran::value('id');
        $this->postJson("/api/pengeluaran/$id/batal", ['alasan' => 'salah catat'])->assertForbidden();

        $this->login($this->owner)->postJson("/api/pengeluaran/$id/batal", ['alasan' => 'salah catat'])->assertOk();
        $this->postJson("/api/pengeluaran/$id/batal", ['alasan' => 'lagi'])->assertUnprocessable();
        $this->assertSame(0, $this->saldo('5401'));
        $this->getJson('/api/laporan/kas')->assertJsonPath('data.total_keluar', 0);
    }

    public function test_dari_laci_butuh_shift_dari_luar_tidak(): void
    {
        $this->login($this->owner);
        DB::table('shifts')->delete();
        $hari = today()->format('Y-m-d');

        $this->postJson('/api/pengeluaran', ['kategori' => 'Sewa', 'jumlah' => 1000000, 'sumber' => 'laci', 'tanggal' => $hari])->assertUnprocessable()->assertJsonValidationErrors('shift');
        $this->postJson('/api/pengeluaran', ['kategori' => 'Sewa', 'jumlah' => 1000000, 'sumber' => 'luar', 'tanggal' => $hari])->assertCreated();
        $this->assertSame(-1000000, $this->saldo('1102'));
    }
}
