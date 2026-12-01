<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Template Excel impor barang + stok awal: sheet Petunjuk, Barang (kolom wajib merah, penjelasan per kolom, baris contoh kuning,
 * dropdown, validasi angka) dan _referensi (daftar dropdown, tersembunyi). Definisi kolom dipakai juga oleh pembaca impor
 * supaya nama kolom, baris penjelasan, dan baris contoh selalu sinkron dengan file yang kita buat.
 */
class TemplateStokAwal
{
    public const SHEET = 'Barang';
    public const CATATAN_CONTOH = 'CONTOH - hapus/timpa';
    private const BARIS_DATA = 4;   // baris 1 judul, 2 kepala kolom, 3 penjelasan
    private const BARIS_AKHIR = 1003; // dropdown dan validasi berlaku sampai baris ini (batas impor 1.000 baris)

    /** kunci => [judul, wajib, lebar, penjelasan, contoh 1, contoh 2]. Urutan = urutan kolom di Excel. */
    public const KOLOM = [
        'nama' => ['NAMA*', true, 30, 'Nama barang lengkap.', 'Busi NGK CPR9EA-9', 'Oli Mesin Yamalube 1L'],
        'kategori' => ['KATEGORI*', true, 22, 'Pilih dari dropdown, atau ketik kategori baru (dibuat otomatis).', 'Busi & Kelistrikan', 'Oli & Pelumas'],
        'merk' => ['MEREK', false, 16, 'Merek/pabrikan (opsional).', 'NGK', 'Yamalube'],
        'kode' => ['KODE', false, 14, 'Kode barang (opsional). Kosong = dibuat otomatis. Tidak boleh sama dengan kode yang sudah ada.', '', ''],
        'part_number' => ['PART_NUMBER', false, 18, 'Nomor part pabrikan (opsional).', 'CPR9EA-9', ''],
        'kompatibel' => ['KOMPATIBEL', false, 28, 'Kendaraan yang cocok (opsional), bebas diketik.', 'Honda Beat, Vario, Scoopy', 'Yamaha Mio, Fino'],
        'satuan' => ['SATUAN*', true, 14, 'Satuan terkecil/dasar barang. Pilih dari dropdown atau ketik baru. Contoh: pcs, liter, botol.', 'pcs', 'botol'],
        'satuan_besar' => ['SATUAN_BESAR', false, 14, 'Opsional. Kemasan besar bila barang juga dibeli/dijual per box atau dus.', 'box', 'dus'],
        'isi_besar' => ['ISI_BESAR', false, 12, 'Wajib jika SATUAN_BESAR diisi. Isi satuan dasar dalam 1 satuan besar. Contoh: 10 (1 box = 10 pcs).', 10, 12],
        'stok_min' => ['STOK_MIN', false, 12, 'Batas stok minimum (opsional), dalam satuan dasar. Di bawah angka ini barang tampil "Menipis".', 10, 12],
        'stok' => ['STOK', false, 12, 'Jumlah stok hari ini, dalam satuan dasar. Kosong atau 0 bila stok memang kosong.', 24, 36],
        'harga_beli' => ['HARGA_BELI', false, 14, 'Harga beli per satuan dasar. WAJIB bila STOK lebih dari 0. Angka saja, tanpa Rp.', 15000, 38000],
        'harga_jual' => ['HARGA_JUAL*', true, 14, 'Harga jual per satuan dasar. Angka saja, tanpa Rp atau titik.', 20000, 50000],
        'harga_jual_besar' => ['HARGA_JUAL_BESAR', false, 16, 'Opsional. Harga jual per 1 satuan besar. Kosong = dihitung otomatis (HARGA_JUAL × ISI_BESAR).', 185000, ''],
        'barcode' => ['BARCODE', false, 18, 'Barcode satuan dasar (opsional), tidak boleh sama dengan barang lain.', '', ''],
        'rak' => ['RAK', false, 12, 'Posisi/rak penyimpanan (opsional). Rak baru dibuat otomatis.', 'A1', 'B2'],
        'catatan' => ['CATATAN', false, 24, 'Catatan pribadi Anda di Excel ini. TIDAK ikut disimpan ke sistem.', self::CATATAN_CONTOH, self::CATATAN_CONTOH],
    ];

    private const KATEGORI_UMUM = ['Oli & Pelumas', 'Busi & Kelistrikan', 'Ban & Velg', 'Rem', 'Filter', 'Aki', 'Rantai & Gir', 'Kopling & Transmisi', 'Lampu', 'Aksesoris', 'Lain-lain'];
    private const KATEGORI_MOBIL = ['Oli & Pelumas', 'Busi & Kelistrikan', 'Ban & Velg', 'Rem', 'Filter', 'Aki', 'AC', 'Radiator & Pendingin', 'Suspensi', 'Kopling & Transmisi', 'Lampu', 'Aksesoris', 'Lain-lain'];

    /** Pengganti [contoh 1, contoh 2] untuk bengkel mobil. */
    private const CONTOH_MOBIL = [
        'nama' => ['Busi Denso K20TT', 'Oli Mesin TMO 10W-40 4L'],
        'merk' => ['Denso', 'TMO'],
        'part_number' => ['K20TT', ''],
        'kompatibel' => ['Avanza, Xenia, Rush', 'Innova, Fortuner'],
    ];

    private const SATUAN_UMUM = ['pcs', 'set', 'pasang', 'botol', 'kaleng', 'liter', 'meter', 'unit', 'box', 'dus'];

    /** Nama contoh yang dilewati saat impor (hanya bila CATATAN masih "CONTOH"), supaya lupa menghapus tidak membuat barang palsu. */
    public static function namaContoh(): array
    {
        return [self::KOLOM['nama'][4], self::KOLOM['nama'][5], ...self::CONTOH_MOBIL['nama']];
    }

    public static function penjelasanNama(): string
    {
        return self::KOLOM['nama'][3];
    }

    /** Normalisasi judul kolom Excel ke kunci: huruf kecil, tanpa tanda *, spasi/strip jadi garis bawah. */
    public static function kunci(mixed $judul): string
    {
        return str_replace([' ', '-'], '_', trim(str_replace('*', '', mb_strtolower((string) $judul))));
    }

    /** @param  string[]  $kategori  @param  string[]  $satuan  @param  string[]  $rak  master yang sudah ada, digabung dengan daftar umum. */
    public function buat(array $kategori, array $satuan, array $rak, string $jenis = 'motor'): Spreadsheet
    {
        $umum = match ($jenis) {
            'mobil' => self::KATEGORI_MOBIL,
            'keduanya' => array_merge(self::KATEGORI_UMUM, self::KATEGORI_MOBIL),
            default => self::KATEGORI_UMUM,
        };
        $book = new Spreadsheet();
        $this->petunjuk($book->getActiveSheet());
        $barang = $book->createSheet();
        $ref = $book->createSheet();
        $akhir = $this->referensi($ref, $this->gabung($umum, $kategori), $this->gabung(self::SATUAN_UMUM, $satuan), $this->gabung([], $rak));
        $this->barang($barang, $akhir, $jenis === 'mobil' ? self::CONTOH_MOBIL : []);
        $ref->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
        $book->setActiveSheetIndex(0);

        return $book;
    }

    private function gabung(array $umum, array $ada): array
    {
        $hasil = [];
        foreach (array_merge($ada, $umum) as $n) {
            $hasil[mb_strtolower(trim($n))] ??= trim($n);
        }

        return array_values($hasil);
    }

    private function gaya(Worksheet $s, string $range, string $isi, bool $tebal = false, string $teks = 'FF000000', bool $miring = false, int $ukuran = 11): void
    {
        $s->getStyle($range)->applyFromArray([
            'font' => ['bold' => $tebal, 'italic' => $miring, 'size' => $ukuran, 'color' => ['argb' => $teks]],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $isi]],
            'alignment' => ['wrapText' => true, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
    }

    private function petunjuk(Worksheet $s): void
    {
        $s->setTitle('Petunjuk Pengisian');
        $s->getColumnDimension('A')->setWidth(3);
        $s->getColumnDimension('B')->setWidth(26);
        $s->getColumnDimension('C')->setWidth(80);
        $s->setShowGridlines(false);

        $s->setCellValue('B2', 'Template Impor Barang & Stok Awal - Bengkel');
        $s->getStyle('B2')->getFont()->setBold(true)->setSize(15);
        $s->setCellValue('B3', 'Sparepart dan stok awal sekaligus. Dipakai saat pertama kali pindah ke sistem, lewat menu Sparepart > Impor Excel.');
        $s->getStyle('B3')->getFont()->setItalic(true)->getColor()->setARGB('FF666666');

        $s->mergeCells('B5:C5');
        $s->setCellValue('B5', 'Isi sheet "Barang" (satu baris = satu barang, sudah termasuk stok hari ini), simpan sebagai .xlsx, lalu unggah di menu Sparepart > Impor Excel. Sebelum disimpan, sistem menampilkan pratinjau dan alasan bila ada baris yang salah.');
        $s->getStyle('B5')->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        $s->getRowDimension(5)->setRowHeight(34);

        $langkah = [
            ['1.', 'Kolom berjudul MERAH (ada tanda *) wajib diisi. Kolom ABU-ABU opsional.'],
            ['2.', 'Baris KUNING adalah CONTOH. Hapus atau timpa dengan data asli Anda. Jangan mengubah urutan atau nama kolom, dan jangan mengubah nama sheet.'],
            ['3.', 'KATEGORI, SATUAN, SATUAN_BESAR, dan RAK: pilih dari dropdown, atau ketik nama baru. Yang belum ada di sistem dibuat otomatis saat impor.'],
            ['4.', 'SATUAN = satuan terkecil barang (pcs, liter, botol). Semua angka stok dan harga memakai satuan ini. Barang yang dijual per box/dus: isi SATUAN_BESAR dan ISI_BESAR (contoh 1 box = 10 pcs, ISI_BESAR = 10).'],
            ['5.', 'HARGA_JUAL = harga per satuan dasar. HARGA_JUAL_BESAR boleh kosong: dihitung otomatis dari HARGA_JUAL × ISI_BESAR. Isi hanya bila harga per box/dus berbeda (misal ada diskon).'],
            ['6.', 'STOK = jumlah di rak hari ini, dalam satuan dasar. Bila STOK lebih dari 0, HARGA_BELI wajib diisi: ini dasar nilai persediaan dan HPP awal.'],
            ['7.', 'Kolom stok dan harga diisi ANGKA SAJA, tanpa "Rp". Contoh: 15000.'],
            ['8.', 'KODE boleh kosong (dibuat otomatis). Kode yang sudah ada di Master Data ditolak, bukan ditimpa. Impor ini hanya untuk barang baru.'],
            ['9.', 'CATATAN murni untuk Anda di file ini dan tidak ikut disimpan ke sistem.'],
            ['10.', 'SEMUA baris harus valid. Jika ada satu yang salah, tidak ada yang disimpan; perbaiki di Excel lalu periksa lagi. Maksimal 1.000 baris per file.'],
        ];
        $s->setCellValue('B7', 'Cara Mengisi');
        $s->getStyle('B7')->getFont()->setBold(true)->setSize(12);
        $r = 8;
        foreach ($langkah as [$no, $teks]) {
            $s->setCellValueExplicit("B$r", $no, DataType::TYPE_STRING);
            $s->setCellValue("C$r", $teks);
            $s->getStyle("B$r")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setVertical(Alignment::VERTICAL_TOP);
            $s->getStyle("C$r")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
            $s->getRowDimension($r)->setRowHeight(strlen($teks) > 130 ? 46 : (strlen($teks) > 80 ? 32 : 18));
            $r++;
        }

        $r++;
        $s->setCellValue("B$r", 'Legenda Warna');
        $s->getStyle("B$r")->getFont()->setBold(true)->setSize(12);
        foreach ([['FFC0392B', 'Judul kolom WAJIB diisi', 'FFFFFFFF'], ['FF7F8C8D', 'Judul kolom opsional', 'FFFFFFFF'], ['FFFFF2CC', 'Baris contoh - hapus sebelum diunggah', 'FF000000']] as [$warna, $arti, $teks]) {
            $r++;
            $s->setCellValue("B$r", '');
            $this->gaya($s, "B$r", $warna, teks: $teks);
            $s->setCellValue("C$r", $arti);
        }
    }

    /** @return array{0: int, 1: int, 2: int} baris terakhir tiap daftar (kategori, satuan, rak) untuk rentang dropdown, tanpa baris kosong */
    private function referensi(Worksheet $s, array $kategori, array $satuan, array $rak): array
    {
        $s->setTitle('_referensi');
        foreach ([['KATEGORI', $kategori], ['SATUAN', $satuan], ['RAK', $rak]] as $i => [$judul, $daftar]) {
            $kol = Coordinate::stringFromColumnIndex($i + 1);
            $s->setCellValue("{$kol}1", $judul);
            foreach ($daftar as $j => $v) {
                $s->setCellValueExplicit("{$kol}".($j + 2), $v, DataType::TYPE_STRING);
            }
        }

        return [max(count($kategori), 1) + 1, max(count($satuan), 1) + 1, max(count($rak), 1) + 1];
    }

    private function barang(Worksheet $s, array $akhirReferensi, array $ganti): void
    {
        $s->setTitle(self::SHEET);
        $n = count(self::KOLOM);
        $akhir = Coordinate::stringFromColumnIndex($n);

        $s->mergeCells("A1:{$akhir}1");
        $s->setCellValue('A1', 'DATA BARANG & STOK AWAL');
        $this->gaya($s, "A1:{$akhir}1", 'FF1F3A5F', true, 'FFFFFFFF', ukuran: 13);
        $s->getRowDimension(1)->setRowHeight(24);
        $s->getRowDimension(2)->setRowHeight(32);
        $s->getRowDimension(3)->setRowHeight(78);

        $i = 0;
        foreach (self::KOLOM as $kunci => [$judul, $b, $c, $hint, $contoh1, $contoh2]) {
            $i++;
            [$contoh1, $contoh2] = $ganti[$kunci] ?? [$contoh1, $contoh2];
            $kol = Coordinate::stringFromColumnIndex($i);
            $wajib = $b;
            $lebar = $c;
            $s->getColumnDimension($kol)->setWidth($lebar);
            $s->setCellValue("{$kol}2", $judul);
            $this->gaya($s, "{$kol}2", $wajib ? 'FFC0392B' : 'FF7F8C8D', true, 'FFFFFFFF');
            $s->getStyle("{$kol}2")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $s->setCellValue("{$kol}3", $hint);
            $this->gaya($s, "{$kol}3", 'FFF3F3F3', false, 'FF555555', true, 9);
            $s->getStyle("{$kol}3")->getAlignment()->setVertical(Alignment::VERTICAL_TOP);

            foreach ([self::BARIS_DATA => $contoh1, self::BARIS_DATA + 1 => $contoh2] as $baris => $v) {
                if ($v !== '') {
                    $s->setCellValue("{$kol}{$baris}", $v);
                }
                $this->gaya($s, "{$kol}{$baris}", 'FFFFF2CC', false, 'FF000000');
            }
            // Kode, part number, dan barcode selalu teks supaya Excel tidak mengubah 0123 atau barcode panjang menjadi angka ilmiah.
            if (in_array($kunci, ['kode', 'part_number', 'barcode'], true)) {
                $s->getStyle("{$kol}".self::BARIS_DATA.":{$kol}".self::BARIS_AKHIR)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
            }
            $rentang = "{$kol}".self::BARIS_DATA.":{$kol}".self::BARIS_AKHIR;
            match ($kunci) {
                'kategori' => $s->setDataValidation($rentang, $this->dropdown("_referensi!\$A\$2:\$A\${$akhirReferensi[0]}", 'Kategori baru akan dibuat otomatis saat impor.')),
                'satuan', 'satuan_besar' => $s->setDataValidation($rentang, $this->dropdown("_referensi!\$B\$2:\$B\${$akhirReferensi[1]}", 'Satuan baru akan dibuat otomatis saat impor.')),
                'rak' => $s->setDataValidation($rentang, $this->dropdown("_referensi!\$C\$2:\$C\${$akhirReferensi[2]}", 'Rak baru akan dibuat otomatis saat impor.')),
                'isi_besar' => $s->setDataValidation($rentang, $this->angka('Isi satuan besar harus berupa angka lebih dari 0.', DataValidation::OPERATOR_GREATERTHAN)),
                'stok_min', 'stok', 'harga_beli', 'harga_jual', 'harga_jual_besar' => $s->setDataValidation($rentang, $this->angka('Isi angka saja (tidak minus), tanpa Rp.', DataValidation::OPERATOR_GREATERTHANOREQUAL)),
                default => null,
            };
        }
        $s->freezePane('A'.self::BARIS_DATA);
    }

    private function dropdown(string $sumber, string $pesan): DataValidation
    {
        return (new DataValidation())->setType(DataValidation::TYPE_LIST)->setErrorStyle(DataValidation::STYLE_INFORMATION)
            ->setAllowBlank(true)->setShowDropDown(true)->setShowErrorMessage(true)->setErrorTitle('Nilai baru')->setError($pesan)->setFormula1($sumber);
    }

    private function angka(string $pesan, string $operator): DataValidation
    {
        return (new DataValidation())->setType(DataValidation::TYPE_DECIMAL)->setOperator($operator)->setErrorStyle(DataValidation::STYLE_STOP)
            ->setAllowBlank(true)->setShowErrorMessage(true)->setErrorTitle('Bukan angka')->setError($pesan)->setFormula1('0');
    }
}
