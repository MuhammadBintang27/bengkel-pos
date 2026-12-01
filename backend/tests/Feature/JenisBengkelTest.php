<?php

namespace Tests\Feature;

use App\Models\Jasa;
use App\Models\KategoriSparepart;
use App\Models\Pengaturan;
use App\Services\TemplateStokAwal;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JenisBengkelTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_mobil_tidak_membawa_data_motor_dan_seed_ulang_tidak_menimpa(): void
    {
        config(['app.jenis_bengkel' => 'mobil']);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame('mobil', Pengaturan::jenis());
        $this->assertTrue(Jasa::where('nama', 'Spooring')->exists());
        $this->assertFalse(Jasa::where('nama', 'Setel rantai')->exists());
        $this->assertFalse(KategoriSparepart::where('nama', 'CVT')->exists());

        config(['app.jenis_bengkel' => 'motor']);
        $this->seed(DatabaseSeeder::class);
        $this->assertSame('mobil', Pengaturan::jenis());
        $this->assertFalse(Jasa::where('nama', 'Setel rantai')->exists());
    }

    public function test_keduanya_memuat_jasa_motor_dan_mobil(): void
    {
        config(['app.jenis_bengkel' => 'keduanya']);
        $this->seed(DatabaseSeeder::class);

        foreach (['Setel rantai', 'Spooring', 'Ganti oli', 'Ganti oli mobil'] as $nama) {
            $this->assertTrue(Jasa::where('nama', $nama)->exists(), $nama);
        }
        $this->assertSame('kendaraan', Pengaturan::istilah());
    }

    public function test_istilah_saran_merk_dan_contoh_template_mengikuti_pengaturan(): void
    {
        Pengaturan::simpan(['jenis_bengkel' => 'mobil']);
        $this->login(\App\Models\User::create(['nama' => 'Kasir', 'username' => 'kasir', 'password' => 'rahasia1', 'role' => 'kasir']));

        $this->postJson('/api/transaksi', ['jenis' => 'servis'])->assertStatus(422)->assertJsonPath('errors.plat.0', 'Isi plat nomor mobil yang masuk.');
        $merk = collect($this->getJson('/api/master/kendaraan/meta')->json('data.fields'))->firstWhere('key', 'merk');
        $this->assertContains('Toyota', $merk['suggest']);
        $this->getJson('/api/tampilan')->assertJsonPath('data.jenis_bengkel', 'mobil');

        $sheet = (new TemplateStokAwal())->buat([], [], [], 'mobil')->getSheetByName(TemplateStokAwal::SHEET);
        $this->assertContains($sheet->getCell('A4')->getValue(), TemplateStokAwal::namaContoh());
        $this->assertSame('Busi Denso K20TT', $sheet->getCell('A4')->getValue());
    }
}
