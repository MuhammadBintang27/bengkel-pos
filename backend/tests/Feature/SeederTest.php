<?php

namespace Tests\Feature;

use App\Models\Jasa;
use App\Models\KategoriSparepart;
use App\Models\Satuan;
use App\Models\Sparepart;
use App\Models\SparepartSatuan;
use App\Models\StokMutasi;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_membuat_master_dasar_tanpa_sparepart(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(0, Sparepart::count()); // sparepart diisi lewat impor Excel
        $this->assertDatabaseHas('users', ['username' => 'owner', 'role' => 'owner']);
        $this->assertGreaterThan(0, Satuan::count());
        $this->assertGreaterThan(0, KategoriSparepart::count());
        $this->assertGreaterThan(0, Jasa::count());
        $this->assertGreaterThan(0, Supplier::count());
    }

    public function test_dijalankan_dua_kali_tidak_dobel(): void
    {
        $this->seed(DatabaseSeeder::class);
        $hitung = fn () => [User::count(), Satuan::count(), KategoriSparepart::count(), Jasa::count(), Supplier::count()];
        $awal = $hitung();

        $this->seed(DatabaseSeeder::class);

        $this->assertSame($awal, $hitung());
    }

    public function test_file_contoh_bisa_diimpor_dan_buku_besar_cocok_dengan_stok(): void
    {
        $this->seed(DatabaseSeeder::class);
        $file = new UploadedFile(database_path('contoh/contoh-stok-awal.xlsx'), 'contoh-stok-awal.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $res = $this->login(User::where('username', 'owner')->first())->post('/api/impor-sparepart', ['file' => $file, 'simpan' => 1], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(0, $res->json('data.galat'));
        $this->assertGreaterThan(30, Sparepart::count());

        foreach (Sparepart::with('satuans')->get() as $sp) {
            $dasar = $sp->satuans->firstWhere('satuan_id', $sp->satuan_dasar_id);
            $this->assertNotNull($dasar, "{$sp->kode} tidak punya baris satuan dasar");
            $this->assertEquals(1, $dasar->isi, "{$sp->kode}: isi satuan dasar harus 1");
            $this->assertLessThan($dasar->harga_jual, $sp->hpp, "{$sp->kode}: HPP harus di bawah harga jual (laba positif)");
            $this->assertEquals($sp->stok, StokMutasi::where('sparepart_id', $sp->id)->sum('qty'), "{$sp->kode}: stok tidak cocok dengan kartu stok");
        }
        // harga satuan besar tidak boleh lebih mahal dari membeli eceran satuan dasar
        foreach (SparepartSatuan::with('sparepart.satuans')->get() as $s) {
            $eceran = $s->sparepart->satuans->firstWhere('satuan_id', $s->sparepart->satuan_dasar_id)->harga_jual;
            $this->assertLessThanOrEqual($eceran * $s->isi, $s->harga_jual, "{$s->sparepart->kode}: harga per satuan besar lebih mahal dari eceran");
        }

        // Nilai persediaan di buku besar = Σ stok × HPP (tidak ada selisih), dan lawannya Modal Pemilik.
        $nilai = (int) round(Sparepart::all()->sum(fn ($s) => $s->stok * $s->hpp));
        $persediaan = (int) DB::table('jurnal_baris')->join('akuns', 'akuns.id', '=', 'jurnal_baris.akun_id')->where('akuns.kode', '1201')->selectRaw('sum(debit) - sum(kredit) as s')->value('s');
        $this->assertSame($nilai, $persediaan);
        $this->getJson('/api/akuntansi/neraca')->assertOk()->assertJsonPath('data.cek_persediaan.selisih', 0);
    }
}
