<?php

namespace Tests\Feature;

use App\Models\KategoriSparepart;
use App\Models\Mekanik;
use App\Models\SaldoMutasi;
use App\Models\Satuan;
use App\Models\Sparepart;
use App\Models\SparepartSatuan;
use App\Models\Supplier;
use App\Models\User;
use App\Services\JurnalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class AkuntansiTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $kasir;
    private Sparepart $busi;
    private Supplier $sup;
    private int $pcs;
    private int $box;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::create(['nama' => 'Owner', 'username' => 'owner', 'password' => 'rahasia1', 'role' => 'owner']);
        $this->kasir = User::create(['nama' => 'Kasir', 'username' => 'kasir', 'password' => 'rahasia1', 'role' => 'kasir']);
        $this->sup = Supplier::create(['nama' => 'Toko A']);
        $kat = KategoriSparepart::create(['nama' => 'Umum']);
        $this->pcs = Satuan::create(['nama' => 'pcs'])->id;
        $this->box = Satuan::create(['nama' => 'box'])->id;

        $this->busi = new Sparepart;
        $this->busi->forceFill(['kode' => 'BSI', 'nama' => 'Busi', 'kategori_id' => $kat->id, 'satuan_dasar_id' => $this->pcs, 'stok' => 24, 'hpp' => 15000, 'aktif' => true])->save();
        SparepartSatuan::create(['sparepart_id' => $this->busi->id, 'satuan_id' => $this->pcs, 'isi' => 1, 'harga_jual' => 20000]);
        SparepartSatuan::create(['sparepart_id' => $this->busi->id, 'satuan_id' => $this->box, 'isi' => 10, 'harga_jual' => 185000]);
    }

    /** Saldo akun dalam arti debit − kredit. */
    private function saldo(string $kode): int
    {
        return (int) DB::table('jurnal_baris')->join('akuns', 'akuns.id', '=', 'jurnal_baris.akun_id')->where('akuns.kode', $kode)
            ->selectRaw('coalesce(sum(debit) - sum(kredit), 0) as s')->value('s');
    }

    private function jual()
    {
        return $this->login($this->kasir)->postJson('/api/penjualan', [
            'items' => [['sparepart_id' => $this->busi->id, 'satuan_id' => $this->pcs, 'qty' => 2], ['sparepart_id' => $this->busi->id, 'satuan_id' => $this->box, 'qty' => 1, 'diskon' => 5000]],
            'metode_bayar' => 'tunai', 'dibayar' => 220000, 'total' => 220000,
        ])->assertCreated();
    }

    private function beli(array $terima)
    {
        return $this->login($this->kasir)->postJson('/api/pembelian', [
            'supplier_id' => $this->sup->id, 'tanggal_faktur' => now()->format('Y-m-d'),
            'items' => [['sparepart_id' => $this->busi->id, 'satuan_id' => $this->box, 'qty' => 2, 'harga' => 15000]], 'terima' => $terima,
        ])->assertCreated();
    }

    public function test_penjualan_mencatat_pendapatan_hpp_dan_seimbang(): void
    {
        $this->jual();

        $this->assertSame(220000, $this->saldo('1101'));   // kas laci bertambah
        $this->assertSame(-220000, $this->saldo('4102'));  // pendapatan sparepart (kredit)
        $this->assertSame(180000, $this->saldo('5101'));   // HPP 12 pcs × 15.000
        $this->assertSame(-180000, $this->saldo('1201'));  // persediaan berkurang
        $this->login($this->owner)->getJson('/api/akuntansi/neraca-saldo')->assertOk()->assertJsonPath('data.total_debit', 220000 + 180000)->assertJsonPath('data.total_kredit', 220000 + 180000);
    }

    public function test_transfer_masuk_ke_bank_bukan_kas_laci(): void
    {
        $this->login($this->kasir)->postJson('/api/penjualan', ['items' => [['sparepart_id' => $this->busi->id, 'satuan_id' => $this->pcs, 'qty' => 1]], 'metode_bayar' => 'qris', 'dibayar' => 20000, 'total' => 20000])->assertCreated();

        $this->assertSame(0, $this->saldo('1101'));
        $this->assertSame(20000, $this->saldo('1102'));
    }

    public function test_batal_penjualan_dibalik_dengan_jurnal_pembalik(): void
    {
        $id = $this->jual()->json('data.id');
        $this->login($this->owner)->postJson("/api/transaksi/$id/batal", ['alasan' => 'salah input'])->assertOk();

        foreach (['1101', '4102', '5101', '1201'] as $kode) {
            $this->assertSame(0, $this->saldo($kode), $kode);
        }
        $this->assertSame(2, DB::table('jurnals')->count()); // asal + pembalik, tidak ada yang dihapus
        $this->postJson("/api/transaksi/$id/batal", ['alasan' => 'ulang'])->assertUnprocessable();
        $this->assertSame(2, DB::table('jurnals')->count());
    }

    public function test_penerimaan_lunas_dan_tempo_memakai_utang_usaha(): void
    {
        $this->beli(['status_bayar' => 'lunas', 'metode_bayar' => 'tunai', 'sumber' => 'laci']);
        $this->assertSame(30000, $this->saldo('1201'));
        $this->assertSame(0, $this->saldo('2101'));
        $this->assertSame(-30000, $this->saldo('1101'));

        $id = $this->beli(['status_bayar' => 'tempo', 'jatuh_tempo' => now()->addDays(7)->format('Y-m-d')])->json('data.id');
        $this->assertSame(-30000, $this->saldo('2101')); // utang 30.000 (kredit)

        $this->postJson("/api/pembelian/$id/bayar", ['metode_bayar' => 'transfer', 'sumber' => 'luar'])->assertOk();
        $this->assertSame(0, $this->saldo('2101'));
        $this->assertSame(-30000, $this->saldo('1102'));
    }

    public function test_batal_penerimaan_membalik_penerimaan_dan_pembayaran(): void
    {
        $id = $this->beli(['status_bayar' => 'lunas', 'metode_bayar' => 'tunai', 'sumber' => 'laci'])->json('data.id');
        $this->login($this->owner)->postJson("/api/pembelian/$id/batal", ['alasan' => 'barang salah'])->assertOk();

        foreach (['1201', '2101', '1101'] as $kode) {
            $this->assertSame(0, $this->saldo($kode), $kode);
        }
    }

    public function test_kasbon_dan_pencairan_menutup_piutang_dan_utang_komisi(): void
    {
        $budi = Mekanik::create(['nama' => 'Budi', 'komisi_persen' => 40, 'batas_kasbon' => 500000]);
        SaldoMutasi::create(['mekanik_id' => $budi->id, 'tanggal' => today(), 'jumlah' => 50000, 'jenis' => 'komisi', 'user_id' => $this->owner->id]);

        $this->login($this->owner)->postJson("/api/saldo/{$budi->id}/kasbon", ['jumlah' => 20000, 'metode' => 'tunai', 'sumber' => 'laci'])->assertCreated();
        $this->assertSame(20000, $this->saldo('1301'));

        $id = $this->postJson("/api/saldo/{$budi->id}/cairkan", ['sampai' => today()->format('Y-m-d'), 'metode' => 'tunai', 'sumber' => 'laci'])->assertCreated()->json('data.id');
        $this->assertSame(0, $this->saldo('1301'));       // kasbon terpotong
        $this->assertSame(50000, $this->saldo('2201'));   // komisi dilunasi (debit; kredit awalnya tidak ada karena baris dibuat manual)
        $this->assertSame(-50000, $this->saldo('1101'));  // 20.000 kasbon + 30.000 dibayar

        $this->postJson("/api/pencairan/$id/batal", ['alasan' => 'salah hitung'])->assertOk();
        $this->assertSame(20000, $this->saldo('1301'));   // piutang kembali
        $this->assertSame(-20000, $this->saldo('1101'));  // hanya kasbon yang tersisa
    }

    public function test_penyesuaian_stok_dan_koreksi_hpp_mengubah_nilai_persediaan(): void
    {
        $this->login($this->owner)->postJson("/api/stok/{$this->busi->id}/penyesuaian", ['stok_baru' => 20, 'keterangan' => 'hilang 4'])->assertOk();
        $this->assertSame(60000, $this->saldo('5301'));   // 4 × 15.000 jadi beban selisih
        $this->assertSame(-60000, $this->saldo('1201'));

        $this->postJson("/api/stok/{$this->busi->id}/koreksi-hpp", ['hpp_baru' => 14000, 'keterangan' => 'salah ketik'])->assertOk();
        $this->assertSame(80000, $this->saldo('5301'));   // + 20 × 1.000
        $this->assertSame(-80000, $this->saldo('1201'));
    }

    public function test_jurnal_manual_harus_seimbang_dan_hanya_owner(): void
    {
        $baris = [['kode' => '1101', 'debit' => 1000000], ['kode' => '3101', 'kredit' => 1000000]];
        $this->login($this->kasir)->postJson('/api/akuntansi/jurnal', ['tanggal' => today()->format('Y-m-d'), 'keterangan' => 'Saldo awal kas', 'baris' => $baris])->assertForbidden();

        $this->login($this->owner)->postJson('/api/akuntansi/jurnal', ['tanggal' => today()->format('Y-m-d'), 'keterangan' => 'Saldo awal kas', 'baris' => $baris])->assertCreated();
        $this->assertSame(1000000, $this->saldo('1101'));

        $this->postJson('/api/akuntansi/jurnal', ['tanggal' => today()->format('Y-m-d'), 'keterangan' => 'Tidak seimbang', 'baris' => [['kode' => '1101', 'debit' => 5000], ['kode' => '3101', 'kredit' => 4000]]])
            ->assertUnprocessable()->assertJsonValidationErrors('baris');
        $this->assertSame(1, DB::table('jurnals')->count());
    }

    public function test_persamaan_akuntansi_neraca_seimbang(): void
    {
        $this->login($this->owner)->postJson('/api/akuntansi/jurnal', ['tanggal' => today()->format('Y-m-d'), 'keterangan' => 'Modal awal', 'baris' => [['kode' => '1101', 'debit' => 500000], ['kode' => '3101', 'kredit' => 500000]]]);
        $this->jual();
        $this->beli(['status_bayar' => 'tempo', 'jatuh_tempo' => now()->addDays(7)->format('Y-m-d')]);

        $d = $this->login($this->owner)->getJson('/api/akuntansi/neraca')->assertOk()->json('data');
        $this->assertSame($d['total_aset'], $d['total_kewajiban'] + $d['total_ekuitas']);
        $this->assertSame(40000, $d['laba_berjalan']); // 220.000 − HPP 180.000

        $lr = $this->getJson('/api/akuntansi/laba-rugi')->assertOk()->json('data');
        $this->assertSame(220000, $lr['total_pendapatan']);
        $this->assertSame(40000, $lr['laba_bersih']);
    }

    public function test_jurnal_tidak_seimbang_ditolak_oleh_service(): void
    {
        $this->expectException(LogicException::class);
        app(JurnalService::class)->catat('manual', null, 'rusak', [['1101', 100, 0], ['3101', 0, 90]]);
    }

    public function test_saldo_awal_selisihnya_masuk_modal_dan_hanya_sekali(): void
    {
        $body = ['tanggal' => today()->format('Y-m-d'), 'kas_laci' => 1000000, 'bank' => 500000, 'piutang_kasbon' => 100000, 'utang_usaha' => 300000];
        $this->login($this->kasir)->postJson('/api/akuntansi/saldo-awal', $body)->assertForbidden();

        $this->login($this->owner)->postJson('/api/akuntansi/saldo-awal', $body)->assertCreated();
        $this->assertSame(1000000, $this->saldo('1101'));
        $this->assertSame(500000, $this->saldo('1102'));
        $this->assertSame(100000, $this->saldo('1301'));
        $this->assertSame(-300000, $this->saldo('2101'));
        $this->assertSame(-1300000, $this->saldo('3101')); // 1.600.000 aset − 300.000 utang

        $this->postJson('/api/akuntansi/saldo-awal', $body)->assertUnprocessable()->assertJsonValidationErrors('kas_laci');
        $this->assertSame(1, DB::table('jurnals')->count());
    }

    public function test_saldo_awal_dengan_utang_lebih_besar_dari_aset_membuat_modal_negatif(): void
    {
        $this->login($this->owner)->postJson('/api/akuntansi/saldo-awal', ['tanggal' => today()->format('Y-m-d'), 'kas_laci' => 100000, 'bank' => 0, 'piutang_kasbon' => 0, 'utang_usaha' => 400000])->assertCreated();
        $this->assertSame(300000, $this->saldo('3101')); // debit: modal defisit
    }

    public function test_prive_mengurangi_kas_dan_ekuitas_dan_tampil_di_rekap_kas(): void
    {
        $this->login($this->owner)->postJson('/api/akuntansi/saldo-awal', ['tanggal' => today()->format('Y-m-d'), 'kas_laci' => 500000, 'bank' => 0, 'piutang_kasbon' => 0, 'utang_usaha' => 0]);
        $this->postJson('/api/akuntansi/prive', ['jumlah' => 120000, 'sumber' => 'laci', 'tanggal' => today()->format('Y-m-d'), 'keterangan' => 'Uang makan'])->assertCreated();

        $this->assertSame(380000, $this->saldo('1101'));
        $this->assertSame(120000, $this->saldo('3201'));
        $this->getJson('/api/laporan/kas')->assertOk()->assertJsonPath('data.total_keluar', 120000)->assertJsonPath('data.keluar.0.jenis', 'prive');

        $n = $this->getJson('/api/akuntansi/neraca')->assertOk()->json('data');
        $this->assertSame($n['total_aset'], $n['total_kewajiban'] + $n['total_ekuitas']);
        $this->assertSame(380000, $n['total_ekuitas']); // modal 500.000 − prive 120.000

        $this->postJson('/api/akuntansi/prive', ['jumlah' => 0, 'sumber' => 'laci', 'tanggal' => today()->format('Y-m-d')])->assertUnprocessable();
        $this->login($this->kasir)->postJson('/api/akuntansi/prive', ['jumlah' => 1000, 'sumber' => 'laci', 'tanggal' => today()->format('Y-m-d')])->assertForbidden();
    }

    public function test_bangun_jurnal_dari_data_lama_dan_aman_diulang(): void
    {
        // Data "sebelum buku besar": ditulis langsung ke tabel, tanpa lewat service.
        \App\Models\Transaksi::create(['nomor' => 'INV-L', 'jenis' => 'penjualan', 'user_id' => $this->kasir->id, 'status' => 'lunas', 'metode_bayar' => 'tunai',
            'total' => 50000, 'total_sparepart' => 50000, 'total_hpp' => 30000, 'dibayar' => 50000, 'lunas_at' => now()]);
        \App\Models\Pembelian::create(['nomor' => 'PB-L', 'supplier_id' => $this->sup->id, 'tanggal_faktur' => today(), 'user_id' => $this->owner->id, 'status' => 'diterima',
            'status_bayar' => 'lunas', 'total' => 20000, 'sumber' => 'laci', 'metode_bayar' => 'tunai', 'diterima_at' => now(), 'dibayar_at' => now()]);

        $this->artisan('akuntansi:bangun')->assertSuccessful();
        $n = DB::table('jurnals')->count();
        $this->assertSame(3, $n); // penjualan + terima + bayar
        $this->assertSame(50000 - 20000, $this->saldo('1101'));
        $this->assertSame(30000, $this->saldo('5101'));
        $this->assertSame(20000 - 30000, $this->saldo('1201')); // masuk 20.000, keluar 30.000

        $this->artisan('akuntansi:bangun')->assertSuccessful();
        $this->assertSame($n, DB::table('jurnals')->count()); // tidak dobel
    }

    public function test_laporan_akuntansi_hanya_untuk_owner(): void
    {
        $this->login($this->kasir)->getJson('/api/akuntansi/neraca')->assertForbidden();
        $this->getJson('/api/akuntansi/jurnal')->assertForbidden();
    }
}
