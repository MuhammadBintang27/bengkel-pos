<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\KategoriSparepart;
use App\Models\Rak;
use App\Models\Satuan;
use App\Models\User;
use App\Services\JurnalService;
use App\Services\StokService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Impor barang + stok awal dari Excel (owner). Tiap baris dikirim ke SparepartController::store, jadi aturan validasi,
 * kartu stok, dan jurnal persediaan persis sama dengan menambah barang lewat form. Pratinjau = proses yang sama lalu di-rollback;
 * menyimpan hanya terjadi bila SEMUA baris valid (satu transaksi, tidak ada impor setengah jadi).
 */
class ImporSparepartController extends Controller
{
    private const KOLOM = ['kode', 'nama', 'merk', 'kategori', 'satuan', 'stok', 'harga_beli', 'harga_jual', 'stok_min', 'rak', 'barcode', 'part_number', 'kompatibel'];
    private const WAJIB = ['nama', 'kategori', 'satuan', 'harga_jual'];
    private const MAKS_BARIS = 1000;

    public function template(): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';
        $w = new Writer();
        $w->openToFile($path);
        $w->getCurrentSheet()->setName('Barang');
        $w->addRow(Row::fromValues(self::KOLOM));
        $w->addNewSheetAndMakeItCurrent()->setName('Petunjuk');
        foreach ([
            'Isi sheet "Barang" mulai baris 2. Jangan ubah nama kolom di baris 1.',
            'Wajib: nama, kategori, satuan, harga_jual. Kolom lain boleh kosong.',
            'satuan = satuan dasar barang (mis. pcs, liter). Satuan lain (box, dus) ditambah lewat Master Data setelah impor.',
            'stok = jumlah di rak hari ini dalam satuan dasar. Bila stok diisi, harga_beli wajib (harga beli per satuan dasar).',
            'harga_jual = harga jual per satuan dasar. Kategori, satuan, dan rak yang belum ada dibuat otomatis.',
            'kode kosong = dibuatkan otomatis. Kode yang sudah ada di Master Data ditolak, bukan ditimpa.',
            'Semua baris harus valid. Jika ada satu yang salah, tidak ada yang disimpan.',
        ] as $t) {
            $w->addRow(Row::fromValues([$t]));
        }
        $w->close();

        return response()->download($path, 'template-stok-awal.xlsx')->deleteFileAfterSend(true);
    }

    public function impor(Request $r, SparepartController $sparepart, StokService $stok, JurnalService $jurnal)
    {
        $r->validate(['file' => 'required|file|mimes:xlsx|max:2048', 'simpan' => 'nullable|boolean'], [
            'file.required' => 'Pilih file Excel (.xlsx) dulu.', 'file.mimes' => 'File harus berformat .xlsx (Excel).', 'file.max' => 'Ukuran file maksimal 2 MB.',
        ]);
        $baris = $this->baca($r->file('file')->getRealPath());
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

        $data = ['baris' => $hasil, 'valid' => count($hasil) - $galat, 'galat' => $galat, 'disimpan' => $disimpan];
        if ($simpan && ! $disimpan) {
            return response()->json(['message' => 'Ada baris yang bermasalah, tidak ada yang disimpan. Perbaiki file lalu coba lagi.', 'data' => $data], 422);
        }

        return response()->json(['data' => $data, 'message' => $disimpan ? count($hasil).' barang berhasil diimpor.' : null]);
    }

    /** @return array<int, array<string, mixed>> baris data dengan nomor baris Excel ('no'), tanpa baris kosong. */
    private function baca(string $path): array
    {
        $reader = new Reader();
        $reader->open($path);
        $peta = [];
        $baris = [];
        try {
            foreach ($reader->getSheetIterator() as $sheet) { // hanya sheet pertama
                foreach ($sheet->getRowIterator() as $no => $row) {
                    $sel = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $row->toArray());
                    if ($no === 1) {
                        foreach ($sel as $i => $h) {
                            $peta[$i] = str_replace([' ', '-'], '_', mb_strtolower((string) $h));
                        }
                        if ($hilang = array_diff(self::WAJIB, $peta)) {
                            throw ValidationException::withMessages(['file' => 'Kolom wajib tidak ada di baris 1: '.implode(', ', $hilang).'. Pakai template dari tombol Unduh Template.']);
                        }

                        continue;
                    }
                    if (! array_filter($sel, fn ($v) => $v !== '' && $v !== null)) {
                        continue;
                    }
                    if (count($baris) >= self::MAKS_BARIS) {
                        throw ValidationException::withMessages(['file' => 'Maksimal '.self::MAKS_BARIS.' baris per impor. Pecah menjadi beberapa file.']);
                    }
                    $b = ['no' => $no];
                    foreach ($peta as $i => $kolom) {
                        if (in_array($kolom, self::KOLOM, true)) {
                            $b[$kolom] = $sel[$i] ?? '';
                        }
                    }
                    $baris[] = $b;
                }
                break;
            }
        } finally {
            $reader->close();
        }
        if (! $baris) {
            throw ValidationException::withMessages(['file' => 'Tidak ada baris barang di file. Isi mulai baris 2.']);
        }

        return $baris;
    }

    private function proses(array $b, User $user, SparepartController $sparepart, StokService $stok, JurnalService $jurnal): array
    {
        $out = ['no' => $b['no'], 'kode' => (string) ($b['kode'] ?? ''), 'nama' => (string) ($b['nama'] ?? ''), 'kategori' => (string) ($b['kategori'] ?? ''), 'satuan' => (string) ($b['satuan'] ?? ''),
            'stok' => $b['stok'] ?? '', 'harga_beli' => $b['harga_beli'] ?? '', 'harga_jual' => $b['harga_jual'] ?? '', 'galat' => []];

        try {
            $kategori = $this->master(KategoriSparepart::class, $out['kategori'], 60, 'Kategori');
            $satuan = $this->master(Satuan::class, $out['satuan'], 30, 'Satuan');
            $rak = $this->master(Rak::class, (string) ($b['rak'] ?? ''), 40, 'Rak', wajib: false);
            if (! $kategori || ! $satuan) {
                throw new InvalidArgumentException(! $kategori ? 'Kategori wajib diisi.' : 'Satuan wajib diisi.');
            }
            $stokAwal = $this->angka($b['stok'] ?? null, 'stok', false);
            $payload = [
                'kode' => $out['kode'] ?: null, 'nama' => $out['nama'], 'merk' => $b['merk'] ?? null, 'part_number' => $b['part_number'] ?? null, 'kompatibel' => $b['kompatibel'] ?? null,
                'kategori_id' => $kategori->id, 'rak_id' => $rak?->id, 'satuan_dasar_id' => $satuan->id, 'stok_min' => $this->angka($b['stok_min'] ?? null, 'stok_min', false) ?? 0,
                'stok_awal' => $stokAwal, 'hpp' => $this->angka($b['harga_beli'] ?? null, 'harga_beli', true),
                'satuans' => [['satuan_id' => $satuan->id, 'isi' => 1, 'harga_jual' => $this->angka($b['harga_jual'] ?? null, 'harga_jual', true) ?? 0, 'barcode' => ($b['barcode'] ?? '') !== '' ? (string) $b['barcode'] : null]],
            ];
            if (($b['harga_jual'] ?? '') === '' || ($b['harga_jual'] ?? null) === null) {
                throw new InvalidArgumentException('harga_jual wajib diisi.');
            }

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

    /** Cari master menurut nama (tanpa beda huruf besar), buat bila belum ada. */
    private function master(string $model, string $nama, int $maks, string $label, bool $wajib = true): ?object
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

    /** Angka dari sel Excel. Rupiah: pemisah ribuan (titik/koma) dibuang; stok: koma dianggap desimal. Kosong → null. */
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
