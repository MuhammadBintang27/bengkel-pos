<?php

namespace Tests\Feature;

use App\Models\Mekanik;
use App\Models\Shift;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShiftTest extends TestCase
{
    use RefreshDatabase;

    protected bool $bukaShift = false;

    private function user(string $nama, string $role = 'kasir'): User
    {
        return User::create(['nama' => $nama, 'username' => strtolower($nama), 'password' => 'rahasia1', 'role' => $role]);
    }

    public function test_tanpa_shift_transaksi_dan_pembayaran_ditolak(): void
    {
        $kasir = $this->user('Ani');
        $t = Transaksi::create(['nomor' => 'INV-1', 'jenis' => 'penjualan', 'user_id' => $kasir->id, 'status' => 'selesai', 'total' => 0]);
        $this->login($kasir);

        foreach (['/api/transaksi', '/api/penjualan', "/api/transaksi/{$t->id}/bayar"] as $url) {
            $this->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors('shift');
        }

        $this->postJson('/api/shift', ['modal_awal' => 0])->assertCreated();
        $this->postJson('/api/transaksi', ['jenis' => 'penjualan'])->assertCreated();
    }

    public function test_satu_shift_terbuka_dan_hanya_pembuka_atau_owner_yang_menutup(): void
    {
        [$ani, $budi, $owner] = [$this->user('Ani'), $this->user('Budi'), $this->user('Owner', 'owner')];

        $this->login($ani)->postJson('/api/shift', ['modal_awal' => 100000])->assertCreated();
        $this->login($budi)->postJson('/api/shift', ['modal_awal' => 0])->assertUnprocessable();
        $id = Shift::terbuka()->id;
        $this->postJson("/api/shift/$id/tutup", ['uang_fisik' => 0])->assertForbidden();

        $this->login($owner)->postJson("/api/shift/$id/tutup", ['uang_fisik' => 100000])->assertOk();
        $this->postJson("/api/shift/$id/tutup", ['uang_fisik' => 1])->assertUnprocessable();
        $this->login($budi)->postJson('/api/shift', ['modal_awal' => 0])->assertCreated();
    }

    public function test_dua_shift_sehari_dihitung_terpisah(): void
    {
        $owner = $this->user('Owner', 'owner');
        $mekanik = Mekanik::create(['nama' => 'Joko', 'komisi_persen' => 40, 'batas_kasbon' => 500000]);
        $lunas = fn (string $nomor, string $metode, int $total) => Transaksi::create(['nomor' => $nomor, 'jenis' => 'penjualan', 'user_id' => $owner->id,
            'status' => 'lunas', 'metode_bayar' => $metode, 'total' => $total, 'dibayar' => $total, 'lunas_at' => now()]);
        $this->login($owner);

        $this->travelTo(today()->setTime(8, 0));
        $this->postJson('/api/shift', ['modal_awal' => 100000])->assertCreated();
        $this->travel(1)->hours();
        $lunas('INV-1', 'tunai', 80000);
        $lunas('INV-2', 'qris', 50000);
        $this->postJson("/api/saldo/{$mekanik->id}/kasbon", ['jumlah' => 20000, 'metode' => 'tunai', 'sumber' => 'laci'])->assertCreated();

        $this->getJson('/api/shift')->assertOk()->assertJsonPath('data.aktif.kas.seharusnya', 160000);
        $this->postJson('/api/shift/'.Shift::terbuka()->id.'/tutup', ['uang_fisik' => 150000, 'catatan' => 'kurang'])->assertOk();

        $this->travel(1)->hours();
        $this->postJson('/api/shift', ['modal_awal' => 50000])->assertCreated();
        $this->travel(1)->hours();
        $lunas('INV-3', 'tunai', 30000);

        $this->getJson('/api/shift')->assertOk()->assertJsonPath('data.aktif.kas.seharusnya', 80000);
        $hariIni = '?dari='.today()->format('Y-m-d').'&sampai='.today()->format('Y-m-d');
        $this->getJson("/api/shift/riwayat$hariIni")->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.rincian.tunai_masuk', 30000) // shift yang berjalan dihitung langsung
            ->assertJsonPath('data.1.seharusnya', 160000)->assertJsonPath('data.1.uang_fisik', 150000);

        // struk memakai angka saat ditutup, walau transaksinya dibatalkan belakangan
        $id = Shift::whereNotNull('ditutup_at')->value('id');
        Transaksi::where('nomor', 'INV-1')->update(['status' => 'batal']);
        $this->getJson("/api/shift/$id")->assertOk()
            ->assertJsonPath('data.rincian.tunai_masuk', 80000)->assertJsonPath('data.rincian.total_keluar', 20000)
            ->assertJsonPath('data.dibuka_oleh.nama', 'Owner');
        $this->getJson('/api/shift/'.Shift::terbuka()->id)->assertNotFound();
        $bulanLalu = today()->subMonthNoOverflow();
        $this->getJson('/api/shift/riwayat?dari='.$bulanLalu->copy()->startOfMonth()->format('Y-m-d').'&sampai='.$bulanLalu->copy()->endOfMonth()->format('Y-m-d'))->assertJsonCount(0, 'data');
        $this->getJson('/api/shift/riwayat?dari=2020-01-01&sampai='.today()->format('Y-m-d'))->assertUnprocessable();
        $this->login($this->user('Ani'))->getJson("/api/shift/$id")->assertNotFound();
    }
}
