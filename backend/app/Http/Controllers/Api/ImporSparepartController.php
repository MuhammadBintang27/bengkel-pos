<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\KategoriSparepart;
use App\Models\Pengaturan;
use App\Models\Rak;
use App\Models\Satuan;
use App\Models\User;
use App\Services\JurnalService;
use App\Services\StokService;
use App\Services\TemplateStokAwal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Impor barang + stok awal dari Excel (owner). Tiap baris dikirim ke SparepartController::store, jadi aturan validasi,
 * kartu stok, dan jurnal persediaan persis sama dengan menambah barang lewat form. Pratinjau = proses yang sama lalu di-rollback;
 * menyimpan hanya terjadi bila SEMUA baris valid (satu transaksi, tidak ada impor setengah jadi).
 */
class ImporSparepartController extends Controller
{
    private const WAJIB = ['nama', 'kategori', 'satuan', 'harga_jual'];
    private const MAKS_BARIS = 1000;
    private const TEKS = ['kode', 'barcode', 'part_number']; // sel angka (mis. barcode) dibaca sebagai teks utuh, bukan 8.99E+12

    public function template(TemplateStokAwal $tpl): BinaryFileResponse
    {
        $book = $tpl->buat(
            KategoriSparepart::orderBy('nama')->pluck('nama')->all(),
            Satuan::orderBy('nama')->pluck('nama')->all(),
            Rak::orderBy('nama')->pluck('nama')->all(),
            Pengaturan::jenis(),
        );
        $path = tempnam(sys_get_temp_dir(), 'tpl');
        (new Xlsx($book))->save($path);

        return response()->download($path, 'template-stok-awal-bengkel.xlsx')->deleteFileAfterSend(true);
    }

    public function impor(Request $r, SparepartController $sparepart, StokService $stok, JurnalService $jurnal)
    {
        $r->validate(['file' => 'required|file|mimes:xlsx|max:2048', 'simpan' => 'nullable|boolean'], [
            'file.required' => 'Pilih file Excel (.xlsx) dulu.', 'file.mimes' => 'File harus berformat .xlsx (Excel).', 'file.max' => 'Ukuran file maksimal 2 MB.',
        ]);
        [$baris, $dilewati] = $this->baca($r->file('file')->getRealPath());
        $simpan = $r->boolean('simpan');

        DB::beginTransaction();
        try {
            $hasil = array_map(fn ($b) => $this->proses($b, $r->user(), $sparepart, $stok, $jurnal), $baris);
            $galat = count(array_filter($hasil, fn ($h) => $h['galat']));
            $disimpan = $simpan && $galat === 0;
            $disimpan ? DB::commit() : DB::rollBack();
        } catch (Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        $data = ['baris' => $hasil, 'valid' => count($hasil) - $galat, 'galat' => $galat, 'dilewati' => $dilewati, 'disimpan' => $disimpan];
        if ($simpan && ! $disimpan) {
            return response()->json(['message' => 'Ada baris yang bermasalah, tidak ada yang disimpan. Perbaiki file lalu coba lagi.', 'data' => $data], 422);
        }

        return response()->json(['data' => $data, 'message' => $disimpan ? count($hasil).' barang berhasil diimpor.' : null]);
    }

    /**
     * @return array{0: array<int, array<string, mixed>>, 1: int} baris data (dengan nomor baris Excel 'no') dan jumlah baris contoh yang dilewati.
     *                                                           Kepala kolom dicari di 10 baris pertama; baris penjelasan dan baris contoh template dilewati.
     */
    private function baca(string $path): array
    {
        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            $book = $reader->load($path);
            $sheet = $book->getSheetByName(TemplateStokAwal::SHEET) ?? $book->getSheet(0);
            $sel = $sheet->toArray(null, true, false, false);
        } catch (Throwable) {
            throw ValidationException::withMessages(['file' => 'File tidak bisa dibaca. Pastikan ini file Excel (.xlsx) yang utuh, sebaiknya dari template.']);
        }

        $kepala = null;
        foreach (array_slice($sel, 0, 10, true) as $i => $row) {
            $peta = array_map(fn ($v) => TemplateStokAwal::kunci($v), $row);
            if (! array_diff(self::WAJIB, $peta)) {
                [$kepala, $awal] = [$peta, $i + 1];
                break;
            }
        }
        if ($kepala === null) {
            $hilang = implode(', ', self::WAJIB);
            throw ValidationException::withMessages(['file' => "Kepala kolom tidak ditemukan. File harus punya kolom: $hilang. Pakai template dari tombol Unduh Template."]);
        }

        $baris = [];
        $dilewati = 0;
        foreach (array_slice($sel, $awal, null, true) as $i => $row) {
            $b = ['no' => $i + 1];
            foreach ($kepala as $k => $kunci) {
                if (isset(TemplateStokAwal::KOLOM[$kunci])) {
                    $b[$kunci] = $this->sel($row[$k] ?? null, in_array($kunci, self::TEKS, true));
                }
            }
            if (! array_filter(array_diff_key($b, ['no' => 0]), fn ($v) => $v !== '')) {
                continue;
            }
            if (($b['nama'] ?? '') === TemplateStokAwal::penjelasanNama()) { // baris penjelasan kolom milik template
                continue;
            }
            if (($b['catatan'] ?? '') === TemplateStokAwal::CATATAN_CONTOH && in_array($b['nama'] ?? '', TemplateStokAwal::namaContoh(), true)) {
                $dilewati++;

                continue;
            }
            if (count($baris) >= self::MAKS_BARIS) {
                throw ValidationException::withMessages(['file' => 'Maksimal '.self::MAKS_BARIS.' baris per impor. Pecah menjadi beberapa file.']);
            }
            $baris[] = $b;
        }
        if (! $baris) {
            throw ValidationException::withMessages(['file' => $dilewati
                ? 'Hanya ada baris contoh. Hapus atau timpa baris kuning dengan data barang Anda.'
                : 'Tidak ada baris barang di file. Isi mulai baris di bawah kepala kolom.']);
        }

        return [$baris, $dilewati];
    }

    private function sel(mixed $v, bool $teks): mixed
    {
        if (is_string($v)) {
            return trim($v);
        }
        if ($v === null) {
            return '';
        }
        // Angka utuh di kolom teks (barcode, kode): tulis tanpa notasi ilmiah.
        return $teks && is_float($v) && floor($v) === $v ? sprintf('%.0f', $v) : $v;
    }

    private function proses(array $b, User $user, SparepartController $sparepart, StokService $stok, JurnalService $jurnal): array
    {
        $out = ['no' => $b['no'], 'kode' => (string) ($b['kode'] ?? ''), 'nama' => (string) ($b['nama'] ?? ''), 'kategori' => (string) ($b['kategori'] ?? ''), 'satuan' => (string) ($b['satuan'] ?? ''),
            'satuan_besar' => (string) ($b['satuan_besar'] ?? ''), 'stok' => $b['stok'] ?? '', 'harga_beli' => $b['harga_beli'] ?? '', 'harga_jual' => $b['harga_jual'] ?? '', 'galat' => []];

        try {
            $kategori = $this->master(KategoriSparepart::class, $out['kategori'], 60, 'Kategori');
            $satuan = $this->master(Satuan::class, $out['satuan'], 30, 'Satuan');
            $besar = $this->master(Satuan::class, $out['satuan_besar'], 30, 'Satuan besar');
            $rak = $this->master(Rak::class, (string) ($b['rak'] ?? ''), 40, 'Rak');
            if (! $kategori || ! $satuan) {
                throw new InvalidArgumentException(! $kategori ? 'Kategori wajib diisi.' : 'Satuan wajib diisi.');
            }
            if (($b['harga_jual'] ?? '') === '') {
                throw new InvalidArgumentException('Kolom harga_jual wajib diisi.');
            }
            $hargaJual = $this->angka($b['harga_jual'], 'harga_jual', true);

            $satuans = [['satuan_id' => $satuan->id, 'isi' => 1, 'harga_jual' => $hargaJual, 'barcode' => ($b['barcode'] ?? '') !== '' ? (string) $b['barcode'] : null]];
            if ($besar) {
                $isi = $this->angka($b['isi_besar'] ?? null, 'isi_besar', false);
                if (! $isi || $isi <= 1) {
                    throw new InvalidArgumentException('Kolom isi_besar wajib diisi dan lebih dari 1 bila satuan_besar diisi.');
                }
                if ($besar->id === $satuan->id) {
                    throw new InvalidArgumentException('Satuan besar tidak boleh sama dengan satuan dasar.');
                }
                $satuans[] = ['satuan_id' => $besar->id, 'isi' => $isi, 'harga_jual' => $this->angka($b['harga_jual_besar'] ?? null, 'harga_jual_besar', true) ?? (int) round($hargaJual * $isi)];
            }

            $payload = [
                'kode' => $out['kode'] ?: null, 'nama' => $out['nama'], 'merk' => $b['merk'] ?? null, 'part_number' => $b['part_number'] ?? null, 'kompatibel' => $b['kompatibel'] ?? null,
                'kategori_id' => $kategori->id, 'rak_id' => $rak?->id, 'satuan_dasar_id' => $satuan->id,
                'stok_min' => $this->angka($b['stok_min'] ?? null, 'stok_min', false) ?? 0,
                'stok_awal' => $this->angka($b['stok'] ?? null, 'stok', false), 'hpp' => $this->angka($b['harga_beli'] ?? null, 'harga_beli', true),
                'satuans' => $satuans,
            ];

            $req = Request::create('/api/sparepart', 'POST', array_filter($payload, fn ($v) => $v !== null && $v !== ''));
            $req->setUserResolver(fn () => $user);
            $sparepart->store($req, $stok, $jurnal);
        } catch (ValidationException $e) {
            $out['galat'] = array_values(array_unique(array_merge(...array_values($e->errors()))));
        } catch (InvalidArgumentException $e) {
            $out['galat'] = [$e->getMessage()];
        }

        return $out;
    }

    /** Cari master menurut nama (tanpa beda huruf besar), buat bila belum ada. Kosong → null. */
    private function master(string $model, string $nama, int $maks, string $label): ?object
    {
        $nama = trim(preg_replace('/\s+/', ' ', $nama));
        if ($nama === '') {
            return null;
        }
        if (mb_strlen($nama) > $maks) {
            throw new InvalidArgumentException("$label maksimal $maks huruf.");
        }

        return $model::whereRaw('lower(nama) = ?', [mb_strtolower($nama)])->first() ?? $model::create(['nama' => $nama]);
    }

    /** Angka dari sel Excel. Rupiah: pemisah ribuan (titik/koma) dibuang; lainnya: koma dianggap desimal. Kosong → null. */
    private function angka(mixed $v, string $kolom, bool $rupiah): int|float|null
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_string($v)) {
            $v = preg_replace('/(rp|\s)/i', '', $v);
            $v = $rupiah ? preg_replace('/[.,]/', '', $v) : str_replace(',', '.', $v);
        }
        if (! is_numeric($v) || $v < 0) {
            throw new InvalidArgumentException("Kolom $kolom harus berupa angka (tidak minus).");
        }

        return $rupiah ? (int) round((float) $v) : round((float) $v, 2);
    }
}
