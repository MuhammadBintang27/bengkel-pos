<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fondasi cabang (RANCANGAN §15): pemilik, cabang, dan cabang_id di semua data yang milik satu cabang. Data yang sudah ada
 * masuk ke cabang pertama. Foreign key hanya dipasang di luar SQLite: SQLite membangun ulang tabel untuk menambahkannya,
 * dan baris anak (mis. transaksi_jasas) ikut terhapus.
 */
return new class extends Migration
{
    private const TABEL = ['users', 'mekaniks', 'raks', 'transaksis', 'pembelians', 'stok_mutasis', 'saldo_mutasis', 'pencairans', 'jurnals'];

    public function up(): void
    {
        Schema::create('pemiliks', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 100);
            $table->timestamps();
        });
        Schema::create('cabangs', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 6)->unique();
            $table->string('nama', 80);
            $table->string('alamat')->nullable();
            $table->string('telepon', 30)->nullable();
            $table->foreignId('pemilik_id')->constrained('pemiliks');
            $table->string('jenis', 10)->default('motor');
            $table->boolean('aktif')->default(true);
            $table->timestamps();
        });

        $setelan = DB::table('pengaturans')->pluck('nilai', 'kunci');
        $nama = $setelan['nama_bengkel'] ?? 'Pusat';
        $waktu = ['created_at' => now(), 'updated_at' => now()];
        $pemilik = DB::table('pemiliks')->insertGetId(['nama' => $nama] + $waktu);
        $cabang = DB::table('cabangs')->insertGetId([
            'kode' => 'PST', 'nama' => 'Pusat', 'pemilik_id' => $pemilik, 'jenis' => $setelan['jenis_bengkel'] ?? 'motor',
        ] + $waktu);

        foreach (self::TABEL as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->unsignedBigInteger('cabang_id')->nullable()->index();
            });
            DB::table($t)->update(['cabang_id' => $cabang]);
            if (DB::getDriverName() !== 'sqlite') {
                Schema::table($t, fn (Blueprint $table) => $table->foreign('cabang_id')->references('id')->on('cabangs'));
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABEL as $t) {
            Schema::table($t, function (Blueprint $table) use ($t) {
                if (DB::getDriverName() !== 'sqlite') {
                    $table->dropForeign(['cabang_id']);
                }
                $table->dropIndex("{$t}_cabang_id_index");
                $table->dropColumn('cabang_id');
            });
        }
        Schema::dropIfExists('cabangs');
        Schema::dropIfExists('pemiliks');
    }
};
