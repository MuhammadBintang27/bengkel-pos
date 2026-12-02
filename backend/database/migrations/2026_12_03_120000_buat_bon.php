<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bon pelanggan: transaksi diserahkan dan dicatat sebagai penjualan, tetapi sebagian (atau semua) belum dibayar.
 * `bon` = yang belum dibayar saat transaksi ditutup (tetap), `sisa_bon` = yang masih harus ditagih.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transaksis', function (Blueprint $t) {
            $t->unsignedBigInteger('bon')->default(0);
            $t->unsignedBigInteger('sisa_bon')->default(0)->index();
        });
        Schema::create('pelunasans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cabang_id')->constrained('cabangs');
            $t->foreignId('transaksi_id')->constrained('transaksis');
            $t->unsignedBigInteger('jumlah');
            $t->string('metode', 10); // tunai, transfer, qris
            $t->foreignId('user_id')->constrained('users');
            $t->timestamps();
            $t->index(['cabang_id', 'created_at']);
        });

        $now = now();
        DB::table('akuns')->insert(['kode' => '1303', 'nama' => 'Piutang Pelanggan (Bon)', 'tipe' => 'aset', 'created_at' => $now, 'updated_at' => $now]);
    }

    public function down(): void
    {
        DB::table('akuns')->where('kode', '1303')->delete();
        Schema::dropIfExists('pelunasans');
        Schema::table('transaksis', function (Blueprint $t) {
            $t->dropIndex(['sisa_bon']);
            $t->dropColumn(['bon', 'sisa_bon']);
        });
    }
};
