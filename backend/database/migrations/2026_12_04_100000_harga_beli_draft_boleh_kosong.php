<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Draft penerimaan boleh dicatat dulu tanpa harga beli; harga wajib diisi saat diterima (PembelianService::prosesTerima).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pembelian_items', fn (Blueprint $t) => $t->unsignedBigInteger('harga')->nullable()->change());
    }

    public function down(): void
    {
        \Illuminate\Support\Facades\DB::table('pembelian_items')->whereNull('harga')->update(['harga' => 0]);
        Schema::table('pembelian_items', fn (Blueprint $t) => $t->unsignedBigInteger('harga')->nullable(false)->change());
    }
};
