<?php

namespace Database\Seeders;

use App\Models\Cabang;
use App\Models\Jasa;
use App\Models\KategoriJasa;
use App\Models\KategoriSparepart;
use App\Models\Pengaturan;
use App\Models\Satuan;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::firstOrCreate(['username' => 'owner'], [
            'nama' => 'Pemilik Bengkel',
            'password' => 'owner123',
            'role' => 'owner',
            'harus_ganti_password' => true,
        ]);

        // Nilai yang sudah tersimpan menang, supaya seed ulang tidak menimpa pilihan di menu Pengaturan.
        $jenis = Pengaturan::where('kunci', 'jenis_bengkel')->value('nilai') ?? config('app.jenis_bengkel');
        if (! in_array($jenis, Pengaturan::JENIS, true)) {
            throw new \InvalidArgumentException('JENIS_BENGKEL harus salah satu dari: '.implode(', ', Pengaturan::JENIS));
        }
        Pengaturan::firstOrCreate(['kunci' => 'jenis_bengkel'], ['nilai' => $jenis]);
        if (Cabang::count() === 1) {
            Cabang::query()->update(['jenis' => $jenis]);
        }
        $motor = $jenis !== 'mobil';
        $mobil = $jenis !== 'motor';

        foreach (['pcs', 'set', 'pasang', 'box', 'dus', 'pak', 'botol', 'liter', 'meter', 'roll'] as $s) {
            Satuan::firstOrCreate(['nama' => $s]);
        }

        $kategori = ['Oli', 'Busi', 'Kampas rem', 'Ban', 'Aki', 'Filter', 'Bearing', 'Kabel', 'Lampu',
            ...($motor ? ['Rantai dan gear', 'CVT'] : []),
            ...($mobil ? ['AC', 'Radiator dan pendingin', 'Suspensi'] : []),
            'Kelistrikan', 'Aksesoris', 'Lainnya'];
        foreach ($kategori as $k) {
            KategoriSparepart::firstOrCreate(['nama' => $k]);
        }

        // Contoh jasa umum; harga bisa diubah owner di Master Jasa. Nama jasa unik, jadi versi mobil diberi nama berbeda.
        $jasa = [];
        if ($motor) {
            $jasa = [
                'Servis rutin' => ['Servis ringan' => 35000, 'Ganti oli' => 10000, 'Servis injeksi' => 50000],
                'Servis besar' => ['Servis CVT' => 50000, 'Turun mesin' => 400000, 'Skir klep' => 150000],
                'Kelistrikan' => ['Cek kelistrikan' => 25000, 'Ganti lampu' => 10000],
                'Mesin' => ['Setel klep' => 35000, 'Bersihkan karburator' => 35000],
                'Kaki-kaki' => ['Ganti kampas rem' => 15000, 'Ganti bearing roda' => 30000, 'Setel rantai' => 10000],
                'Ban' => ['Tambal ban tubeless' => 15000, 'Ganti ban' => 15000],
                'Body' => ['Pasang aksesoris' => 20000],
            ];
        }
        if ($mobil) {
            $jasa = array_merge_recursive($jasa, [
                'Servis rutin' => ['Tune up mobil' => 250000, 'Ganti oli mobil' => 50000],
                'Mesin' => ['Turun mesin mobil' => 2500000, 'Kuras radiator' => 75000],
                'Kelistrikan' => ['Scan ECU' => 100000],
                'AC' => ['Servis AC' => 250000, 'Isi freon' => 150000],
                'Kaki-kaki' => ['Ganti kampas rem mobil' => 100000, 'Spooring' => 150000, 'Balancing' => 100000],
                'Ban' => ['Tambal ban mobil' => 30000, 'Rotasi ban' => 50000],
            ]);
        }
        foreach ($jasa as $kat => $list) {
            $k = KategoriJasa::firstOrCreate(['nama' => $kat]);
            foreach ($list as $nama => $harga) {
                Jasa::firstOrCreate(['nama' => $nama], ['kategori_id' => $k->id, 'harga_standar' => $harga]);
            }
        }

        // Sparepart sengaja tidak di-seed: isi lewat Sparepart > Impor Excel (contoh: database/contoh/contoh-stok-awal.xlsx).
        $this->call([SupplierContohSeeder::class]);
    }
}
