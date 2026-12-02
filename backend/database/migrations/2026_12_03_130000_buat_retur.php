<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Retur barang. Dari pelanggan: barang kembali ke stok, uangnya dikembalikan atau memotong bon.
 * Ke supplier: barang keluar dari stok, uangnya kembali atau memotong utang tempo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('returs', function (Blueprint $t) {
            $t->id();
            $t->string('nomor', 30)->unique();
            $t->foreignId('cabang_id')->constrained('cabangs');
            $t->string('jenis', 10); // pelanggan, supplier
            $t->foreignId('transaksi_id')->nullable()->constrained('transaksis');
            $t->foreignId('pembelian_id')->nullable()->constrained('pembelians');
            $t->foreignId('user_id')->constrained('users');
            $t->string('alasan');
            $t->unsignedBigInteger('total'); // nilai barang yang diretur
            $t->unsignedBigInteger('hpp')->default(0); // modal barang yang kembali (retur pelanggan)
            $t->unsignedBigInteger('potong')->default(0); // memotong bon pelanggan atau utang ke supplier
            $t->unsignedBigInteger('tunai')->default(0); // uang yang dikembalikan atau diterima
            $t->string('sumber', 10)->nullable(); // laci, luar (bila ada uang)
            $t->timestamps();
            $t->index(['cabang_id', 'created_at']);
        });
        Schema::create('retur_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('retur_id')->constrained()->cascadeOnDelete();
            $t->foreignId('sparepart_id')->constrained();
            $t->foreignId('transaksi_sparepart_id')->nullable()->constrained('transaksi_spareparts');
            $t->foreignId('pembelian_item_id')->nullable()->constrained('pembelian_items');
            $t->string('nama');
            $t->string('satuan', 30)->nullable(); // satuan dasar
            $t->decimal('qty_dasar', 12, 2);
            $t->unsignedBigInteger('nilai');
            $t->unsignedBigInteger('hpp')->default(0);
        });
        Schema::table('stok_mutasis', fn (Blueprint $t) => $t->unsignedBigInteger('retur_id')->nullable());
    }

    public function down(): void
    {
        Schema::table('stok_mutasis', fn (Blueprint $t) => $t->dropColumn('retur_id'));
        Schema::dropIfExists('retur_items');
        Schema::dropIfExists('returs');
    }
};
