<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pengaturan extends Model
{
    public const DEFAULT = [
        'nama_bengkel' => 'Tunas Bengkel',
        'alamat' => '',
        'telepon' => '',
        'logo' => '',
        'footer_nota' => 'Terima kasih atas kepercayaan Anda',
        'ukuran_nota' => '58',
        'tema' => 'aura',
        'warna' => 'blue',
        'mode' => 'light',
        'jenis_bengkel' => 'motor',
    ];

    public const JENIS = ['motor', 'mobil', 'keduanya'];

    private const MERK = [
        'motor' => ['Honda', 'Yamaha', 'Suzuki', 'Kawasaki', 'TVS', 'Vespa'],
        'mobil' => ['Toyota', 'Daihatsu', 'Honda', 'Mitsubishi', 'Suzuki', 'Nissan', 'Hyundai', 'Wuling'],
    ];

    public static function jenis(): string
    {
        return self::semua()['jenis_bengkel'];
    }

    /** Sebutan untuk teks layar: "motor", "mobil", atau "kendaraan" bila melayani keduanya. */
    public static function istilah(): string
    {
        return ['motor' => 'motor', 'mobil' => 'mobil'][self::jenis()] ?? 'kendaraan';
    }

    public static function merk(): array
    {
        return self::MERK[self::jenis()] ?? array_values(array_unique(array_merge(...array_values(self::MERK))));
    }

    protected $fillable = ['kunci', 'nilai'];

    /** Semua pengaturan digabung dengan nilai default. */
    public static function semua(): array
    {
        $semua = array_merge(self::DEFAULT, self::pluck('nilai', 'kunci')->map(fn ($v) => $v ?? '')->all());
        // Banyak cabang: alamat, telepon, dan jenis mengikuti cabang aktif; nama cabang ikut tampil di nota.
        if (Cabang::count() > 1 && ($c = Cabang::find(Cabang::aktifId()))) {
            $semua = ['alamat' => (string) $c->alamat, 'telepon' => (string) $c->telepon, 'jenis_bengkel' => $c->jenis, 'cabang' => $c->nama] + $semua;
        }

        return $semua;
    }

    /** $umum = boleh mengubah pengaturan yang berlaku untuk semua cabang. */
    public static function simpan(array $data, bool $umum = true): void
    {
        $data = array_intersect_key($data, self::DEFAULT);
        $cabang = Cabang::find(Cabang::aktifId());
        if (Cabang::count() > 1) {
            foreach (['alamat' => 'alamat', 'telepon' => 'telepon', 'jenis_bengkel' => 'jenis'] as $k => $kolom) {
                if (array_key_exists($k, $data)) {
                    $cabang->{$kolom} = $data[$k];
                    unset($data[$k]);
                }
            }
            $cabang->save();
            $data = $umum ? $data : [];
        } elseif (isset($data['jenis_bengkel'])) {
            $cabang?->update(['jenis' => $data['jenis_bengkel']]);
        }
        foreach ($data as $k => $v) {
            self::updateOrCreate(['kunci' => $k], ['nilai' => $v]);
        }
    }
}
