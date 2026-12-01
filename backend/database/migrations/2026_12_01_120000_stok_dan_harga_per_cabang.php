<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Daftar barang tetap satu; stok, HPP, stok minimum, rak, aktif, dan harga jual menjadi milik tiap cabang.
 * Tabel baru sengaja tanpa kolom id supaya join dari spareparts tidak membuat "id" ambigu.
 * Kolom lama hanya diganti nama (*_lama): tidak ada data yang dibuang, dan SQLite tidak membangun ulang tabel induk.
 */
return new class extends Migration
{
    private const LAMA = ['stok', 'stok_min', 'hpp', 'rak_id', 'aktif'];

    public function up(): void
    {
        foreach (self::LAMA as $k) {
            Schema::table('spareparts', fn (Blueprint $t) => $t->renameColumn($k, "{$k}_lama"));
        }
        Schema::table('spareparts', fn (Blueprint $t) => $t->unsignedBigInteger('cabang_pembuat_id')->nullable());
        Schema::table('sparepart_satuans', fn (Blueprint $t) => $t->renameColumn('harga_jual', 'harga_jual_lama'));
        Schema::table('sparepart_satuans', fn (Blueprint $t) => $t->unsignedBigInteger('harga_jual_lama')->nullable()->change());

        Schema::create('sparepart_cabangs', function (Blueprint $t) {
            $t->foreignId('sparepart_id')->constrained()->cascadeOnDelete();
            $t->foreignId('cabang_id')->constrained('cabangs')->cascadeOnDelete();
            $t->decimal('stok', 12, 2)->default(0);
            $t->decimal('stok_min', 12, 2)->default(0);
            $t->unsignedBigInteger('hpp')->default(0);
            $t->foreignId('rak_id')->nullable()->constrained('raks');
            $t->boolean('aktif')->default(true);
            $t->primary(['sparepart_id', 'cabang_id']);
        });
        Schema::create('harga_cabangs', function (Blueprint $t) {
            $t->foreignId('sparepart_satuan_id')->constrained('sparepart_satuans')->cascadeOnDelete();
            $t->foreignId('cabang_id')->constrained('cabangs')->cascadeOnDelete();
            $t->unsignedBigInteger('harga_jual')->nullable(); // kosong = belum dijual di cabang ini
            $t->primary(['sparepart_satuan_id', 'cabang_id']);
        });

        // Data yang ada milik cabang pertama; cabang lain (bila sudah ada) mulai dari kosong.
        $pertama = (int) DB::table('cabangs')->min('id');
        DB::table('spareparts')->update(['cabang_pembuat_id' => $pertama]);
        DB::statement("INSERT INTO sparepart_cabangs (sparepart_id, cabang_id, stok, stok_min, hpp, rak_id, aktif)
            SELECT s.id, c.id,
                CASE WHEN c.id = $pertama THEN s.stok_lama ELSE 0 END, CASE WHEN c.id = $pertama THEN s.stok_min_lama ELSE 0 END,
                CASE WHEN c.id = $pertama THEN s.hpp_lama ELSE 0 END, CASE WHEN c.id = $pertama THEN s.rak_id_lama ELSE NULL END, s.aktif_lama
            FROM spareparts s CROSS JOIN cabangs c");
        DB::statement("INSERT INTO harga_cabangs (sparepart_satuan_id, cabang_id, harga_jual)
            SELECT s.id, c.id, CASE WHEN c.id = $pertama THEN s.harga_jual_lama ELSE NULL END FROM sparepart_satuans s CROSS JOIN cabangs c");

        // nama rak unik per cabang, bukan se-bengkel
        Schema::table('raks', function (Blueprint $t) {
            $t->dropUnique(['nama']);
            $t->unique(['cabang_id', 'nama']);
        });
    }

    /** Hanya nilai cabang pertama yang bisa dikembalikan. */
    public function down(): void
    {
        $pertama = (int) DB::table('cabangs')->min('id');
        foreach (DB::table('sparepart_cabangs')->where('cabang_id', $pertama)->get() as $r) {
            DB::table('spareparts')->where('id', $r->sparepart_id)->update(['stok_lama' => $r->stok, 'stok_min_lama' => $r->stok_min, 'hpp_lama' => $r->hpp, 'rak_id_lama' => $r->rak_id, 'aktif_lama' => $r->aktif]);
        }
        foreach (DB::table('harga_cabangs')->where('cabang_id', $pertama)->get() as $r) {
            DB::table('sparepart_satuans')->where('id', $r->sparepart_satuan_id)->update(['harga_jual_lama' => $r->harga_jual ?? 0]);
        }
        Schema::drop('harga_cabangs');
        Schema::drop('sparepart_cabangs');
        Schema::table('raks', function (Blueprint $t) {
            $t->dropUnique(['cabang_id', 'nama']);
            $t->unique(['nama']);
        });
        Schema::table('sparepart_satuans', fn (Blueprint $t) => $t->renameColumn('harga_jual_lama', 'harga_jual'));
        Schema::table('spareparts', fn (Blueprint $t) => $t->dropColumn('cabang_pembuat_id'));
        foreach (self::LAMA as $k) {
            Schema::table('spareparts', fn (Blueprint $t) => $t->renameColumn("{$k}_lama", $k));
        }
    }
};
