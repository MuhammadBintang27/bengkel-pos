<?php

namespace App\Models\Concerns;

use App\Models\Cabang;
use Illuminate\Support\Facades\DB;

/**
 * Sebagian atribut model ini berbeda di tiap cabang dan disimpan di tabel terpisah. Dibaca lewat join ke baris cabang
 * aktif (bisa dipakai di where dan orderBy seperti kolom biasa), dan saat disimpan ditulis kembali ke baris itu.
 * Setiap induk selalu punya baris di setiap cabang (dibuat di sini dan saat cabang baru dibuat).
 *
 * Model menyediakan perCabang(): [tabel, kolom penghubung, [kolom => nilai awal untuk cabang lain]]. Kolom yang disebut
 * salinAntarCabang() nilai awalnya mengikuti cabang pembuat (untuk induk baru) atau cabang pertama (untuk cabang baru).
 */
trait PerCabang
{
    private array $titipanCabang = [];

    protected static function salinAntarCabang(): array
    {
        return [];
    }

    // Dipasang di sini (bukan global scope) supaya refresh() dan fresh() juga membawa kolom cabang.
    public function newQueryWithoutScopes()
    {
        return $this->denganCabang(parent::newQueryWithoutScopes());
    }

    // dipakai whereHas() dan withCount()
    public function newQueryWithoutRelationships()
    {
        return $this->denganCabang(parent::newQueryWithoutRelationships());
    }

    public function qualifyColumn($column)
    {
        [$tabel, , $kolom] = static::perCabang();

        return array_key_exists($column, $kolom) ? "$tabel.$column" : parent::qualifyColumn($column);
    }

    private function denganCabang($query)
    {
        [$tabel, $kunci, $kolom] = static::perCabang();
        $induk = $this->getTable();

        return $query->join($tabel, fn ($j) => $j->on("$tabel.$kunci", '=', "$induk.id")->where("$tabel.cabang_id", Cabang::aktifId()))
            ->select(["$induk.*", ...array_map(fn ($k) => "$tabel.$k", array_keys($kolom))]);
    }

    public static function bootPerCabang(): void
    {
        static::saving(function ($m) {
            $kolom = static::perCabang()[2];
            $m->titipanCabang = array_intersect_key($m->getDirty(), $kolom);
            $nilai = array_intersect_key($m->attributes, $kolom);
            $m->attributes = array_diff_key($m->attributes, $kolom);
            $m->nilaiCabang = $nilai;
        });

        static::created(function ($m) {
            [$tabel, $kunci, $awal] = static::perCabang();
            $aktif = Cabang::aktifId();
            $salin = array_intersect_key($m->titipanCabang, array_flip(static::salinAntarCabang()));
            DB::table($tabel)->insert(Cabang::pluck('id')->map(fn ($c) => [$kunci => $m->getKey(), 'cabang_id' => $c]
                + ($c === $aktif ? $m->titipanCabang : $salin) + $awal)->all());
        });

        static::saved(function ($m) {
            [$tabel, $kunci] = static::perCabang();
            if ($m->titipanCabang) {
                DB::table($tabel)->where($kunci, $m->getKey())->where('cabang_id', Cabang::aktifId())->update($m->titipanCabang);
            }
            $m->attributes += $m->nilaiCabang;
            $m->titipanCabang = [];
            $m->syncOriginal();
        });
    }

    /** Baris cabang untuk semua induk yang sudah ada, dipanggil saat cabang baru dibuat. */
    public static function siapkanCabang(int $cabangId): void
    {
        [$tabel, $kunci, $awal] = static::perCabang();
        $induk = (new static)->getTable();
        $salin = static::salinAntarCabang();
        DB::table($induk)->orderBy('id')->pluck('id')->chunk(500)->each(function ($ids) use ($tabel, $kunci, $awal, $salin, $cabangId) {
            $asal = $salin ? DB::table($tabel)->where('cabang_id', Cabang::utamaId())->whereIn($kunci, $ids)->get()->keyBy($kunci) : collect();
            DB::table($tabel)->insert($ids->map(fn ($id) => [$kunci => $id, 'cabang_id' => $cabangId]
                + (isset($asal[$id]) ? array_intersect_key((array) $asal[$id], array_flip($salin)) : []) + $awal)->values()->all());
        });
    }

    private array $nilaiCabang = [];
}
