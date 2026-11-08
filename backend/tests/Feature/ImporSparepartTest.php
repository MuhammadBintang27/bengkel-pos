<?php

namespace Tests\Feature;

use App\Models\KategoriSparepart;
use App\Models\Satuan;
use App\Models\Sparepart;
use App\Models\SparepartSatuan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ImporSparepartTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $kasir;
    private const KEPALA = ['kode', 'nama', 'kategori', 'satuan', 'stok', 'harga_beli', 'harga_jual'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::create(['nama' => 'Owner', 'username' => 'owner', 'password' => 'rahasia1', 'role' => 'owner']);
        $this->kasir = User::create(['nama' => 'Kasir', 'username' => 'kasir', 'password' => 'rahasia1', 'role' => 'kasir']);
    }

    /** Buat file .xlsx sungguhan dari baris-baris (baris pertama = kepala). */
    private function xlsx(array $rows, ?array $kepala = null): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        $book = new Spreadsheet();
        $book->getActiveSheet()->setTitle('Barang')->fromArray(array_merge([$kepala ?? self::KEPALA], $rows), null, 'A1', true);
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, 'stok.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function kirim(UploadedFile $f, bool $simpan)
    {
        return $this->login($this->owner)->post('/api/impor-sparepart', ['file' => $f, 'simpan' => $simpan ? 1 : 0], ['Accept' => 'application/json']);
    }

    public function test_pratinjau_tidak_menyimpan_apa_pun(): void
    {
        $f = $this->xlsx([['BSI', 'Busi', 'Elektrikal', 'pcs', 24, 15000, 20000], ['OLI', 'Oli', 'Pelumas', 'liter', 3, 50000, 70000]]);

        $this->kirim($f, false)->assertOk()->assertJsonPath('data.valid', 2)->assertJsonPath('data.galat', 0)->assertJsonPath('data.disimpan', false);

        $this->assertSame(0, Sparepart::count());
        $this->assertSame(0, KategoriSparepart::count()); // kategori otomatis ikut di-rollback
        $this->assertSame(0, Satuan::count());
        $this->assertSame(0, DB::table('jurnals')->count());
    }

    public function test_simpan_membuat_barang_stok_awal_dan_jurnal_persediaan(): void
    {
        $f = $this->xlsx([['BSI', 'Busi', 'Elektrikal', 'pcs', 24, 15000, 20000], ['', 'Oli', 'Pelumas', 'liter', 3, 'Rp 50.000', '70000']]);

        $this->kirim($f, true)->assertOk()->assertJsonPath('data.disimpan', true);

        $busi = Sparepart::where('kode', 'BSI')->first();
        $this->assertEquals(24, $busi->stok);
        $this->assertSame(15000, (int) $busi->hpp);
        $this->assertDatabaseHas('stok_mutasis', ['sparepart_id' => $busi->id, 'jenis' => 'awal', 'qty' => 24]);
        $this->assertSame(20000, (int) SparepartSatuan::where('sparepart_id', $busi->id)->value('harga_jual'));
        $this->assertSame(2, KategoriSparepart::count());

        $oli = Sparepart::where('nama', 'Oli')->first();
        $this->assertStringStartsWith('SP', $oli->kode); // kode kosong dibuat otomatis
        $this->assertSame(50000, (int) $oli->hpp);        // "Rp 50.000" (teks) dibaca sebagai 50 ribu

        // Buku besar: persediaan = 24 × 15.000 + 3 × 50.000 = 510.000, lawannya modal pemilik.
        $this->assertSame(510000, (int) DB::table('jurnal_baris')->join('akuns', 'akuns.id', '=', 'jurnal_baris.akun_id')->where('akuns.kode', '1201')->sum('debit'));
        $this->assertSame(510000, (int) DB::table('jurnal_baris')->join('akuns', 'akuns.id', '=', 'jurnal_baris.akun_id')->where('akuns.kode', '3101')->sum('kredit'));
    }

    public function test_kategori_dan_satuan_yang_sudah_ada_dipakai_ulang_tanpa_beda_huruf(): void
    {
        $kat = KategoriSparepart::create(['nama' => 'Pelumas']);
        $sat = Satuan::create(['nama' => 'liter']);

        $this->kirim($this->xlsx([['OLI', 'Oli', 'PELUMAS', 'Liter', 3, 50000, 70000]]), true)->assertOk();

        $this->assertSame(1, KategoriSparepart::count());
        $this->assertSame(1, Satuan::count());
        $this->assertSame($kat->id, Sparepart::first()->kategori_id);
        $this->assertSame($sat->id, Sparepart::first()->satuan_dasar_id);
    }

    public function test_satu_baris_salah_membatalkan_semuanya_dan_alasannya_ditampilkan(): void
    {
        Sparepart::unguarded(fn () => Sparepart::create(['kode' => 'ADA', 'nama' => 'Lama', 'kategori_id' => KategoriSparepart::create(['nama' => 'X'])->id, 'satuan_dasar_id' => Satuan::create(['nama' => 'pcs'])->id, 'stok' => 0, 'hpp' => 0, 'aktif' => true]));
        $f = $this->xlsx([
            ['BSI', 'Busi', 'Elektrikal', 'pcs', 24, 15000, 20000],   // baris 2: valid
            ['ADA', 'Dobel', 'Elektrikal', 'pcs', 1, 1000, 2000],     // baris 3: kode sudah ada
            ['BSI', 'Busi lagi', 'Elektrikal', 'pcs', 1, 1000, 2000], // baris 4: kode dobel di dalam file
            ['X1', 'Tanpa harga beli', 'Elektrikal', 'pcs', 5, '', 2000], // baris 5: stok tanpa harga beli
            ['X2', 'Stok abc', 'Elektrikal', 'pcs', 'abc', 100, 2000],    // baris 6: stok bukan angka
        ]);

        $res = $this->kirim($f, true)->assertStatus(422)->assertJsonPath('data.valid', 1)->assertJsonPath('data.galat', 4)->assertJsonPath('data.disimpan', false);

        $baris = collect($res->json('data.baris'));
        $this->assertSame([], $baris->firstWhere('no', 2)['galat']);
        foreach ([3, 4, 5, 6] as $no) {
            $this->assertNotEmpty($baris->firstWhere('no', $no)['galat'], "baris $no");
        }
        $this->assertSame(1, Sparepart::count());           // hanya 'ADA' yang lama
        $this->assertSame(0, DB::table('jurnals')->count());
        $this->assertSame(1, KategoriSparepart::count());   // kategori 'Elektrikal' ikut dibatalkan
    }

    public function test_kolom_wajib_hilang_dan_file_kosong_ditolak(): void
    {
        $this->kirim($this->xlsx([['Busi']], ['nama']), false)->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->kirim($this->xlsx([]), false)->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    public function test_file_bukan_xlsx_ditolak(): void
    {
        $f = UploadedFile::fake()->createWithContent('stok.csv', "nama\nBusi");
        $this->kirim($f, false)->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    public function test_nama_kolom_longgar_dan_baris_kosong_dilewati(): void
    {
        $kepala = ['Nama', 'Kategori', 'Satuan', 'Harga Jual', 'Harga Beli', 'Stok'];
        $f = $this->xlsx([['Busi', 'Elektrikal', 'pcs', 20000, 15000, 4], ['', '', '', '', '', ''], ['Kampas', 'Rem', 'set', 30000, 20000, 2]], $kepala);

        $this->kirim($f, true)->assertOk()->assertJsonPath('data.valid', 2);
        $this->assertSame(2, Sparepart::count());
    }

    public function test_hanya_owner_dan_template_bisa_diunduh(): void
    {
        $f = $this->xlsx([['BSI', 'Busi', 'Elektrikal', 'pcs', 1, 1000, 2000]]);
        $this->login($this->kasir)->post('/api/impor-sparepart', ['file' => $f, 'simpan' => 1], ['Accept' => 'application/json'])->assertForbidden();
        $this->getJson('/api/impor-sparepart/template')->assertForbidden();

        $res = $this->login($this->owner)->get('/api/impor-sparepart/template')->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $res->headers->get('content-type'));
    }

    public function test_template_informatif_dan_baris_contoh_dilewati_saat_impor(): void
    {
        KategoriSparepart::create(['nama' => 'Kategori Sendiri']);
        $res = $this->login($this->owner)->get('/api/impor-sparepart/template')->assertOk();
        $path = $res->baseResponse->getFile()->getPathname();

        $book = IOFactory::load($path);
        $this->assertSame(['Petunjuk Pengisian', 'Barang', '_referensi'], $book->getSheetNames());
        $this->assertSame('hidden', $book->getSheetByName('_referensi')->getSheetState());

        $barang = $book->getSheetByName('Barang');
        $this->assertSame('NAMA*', $barang->getCell('A2')->getValue());
        $this->assertSame('FFC0392B', $barang->getStyle('A2')->getFill()->getStartColor()->getARGB()); // wajib = merah
        $this->assertSame('FF7F8C8D', $barang->getStyle('C2')->getFill()->getStartColor()->getARGB()); // opsional = abu-abu
        $this->assertNotEmpty($barang->getCell('B3')->getValue());                                     // baris penjelasan
        $this->assertSame('A4', $barang->getFreezePane());
        $this->assertNotEmpty($barang->getDataValidation('B10')->getFormula1());                       // dropdown kategori
        $this->assertSame('Kategori Sendiri', $book->getSheetByName('_referensi')->getCell('A2')->getValue()); // master yang sudah ada tampil dulu

        // Template apa adanya (penjelasan + 2 baris contoh) tidak boleh menghasilkan barang.
        $file = new UploadedFile($path, 'template.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $this->kirim($file, true)->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertSame(0, Sparepart::count());
    }

    public function test_baris_contoh_yang_sudah_ditimpa_tetap_diimpor_dan_satuan_besar_didukung(): void
    {
        // Pengguna mengganti nama dan angka contoh, tetapi lupa menghapus CATATAN "CONTOH": tidak boleh hilang diam-diam.
        $kepala = ['NAMA*', 'KATEGORI*', 'SATUAN*', 'SATUAN_BESAR', 'ISI_BESAR', 'STOK', 'HARGA_BELI', 'HARGA_JUAL*', 'HARGA_JUAL_BESAR', 'BARCODE', 'CATATAN'];
        $f = $this->xlsx([['Kampas Rem Depan', 'Rem', 'pcs', 'box', 10, 20, 12000, 18000, 160000, '8991234567890', 'CONTOH - hapus/timpa'], ['Rantai 428', 'Rantai & Gir', 'pcs', 'dus', 5, 0, '', 90000, '', '', '']], $kepala);

        $this->kirim($f, true)->assertOk()->assertJsonPath('data.valid', 2)->assertJsonPath('data.dilewati', 0);

        $kampas = Sparepart::where('nama', 'Kampas Rem Depan')->first();
        $this->assertEquals(20, $kampas->stok);
        $satuan = SparepartSatuan::where('sparepart_id', $kampas->id)->orderBy('isi')->get();
        $this->assertCount(2, $satuan);
        $this->assertSame(160000, (int) $satuan[1]->harga_jual);          // harga besar diisi manual
        $this->assertSame('8991234567890', $satuan[0]->barcode);         // barcode panjang tidak jadi notasi ilmiah

        $rantai = Sparepart::where('nama', 'Rantai 428')->first();
        $this->assertSame(450000, (int) SparepartSatuan::where('sparepart_id', $rantai->id)->orderByDesc('isi')->value('harga_jual')); // 90.000 × 5 otomatis
    }

    public function test_satuan_besar_tanpa_isi_ditolak(): void
    {
        $kepala = ['NAMA*', 'KATEGORI*', 'SATUAN*', 'SATUAN_BESAR', 'HARGA_JUAL*'];
        $res = $this->kirim($this->xlsx([['Busi', 'Elektrikal', 'pcs', 'box', 20000]], $kepala), false)->assertOk()->assertJsonPath('data.galat', 1);
        $this->assertStringContainsString('isi_besar', $res->json('data.baris.0.galat.0'));
    }
}
