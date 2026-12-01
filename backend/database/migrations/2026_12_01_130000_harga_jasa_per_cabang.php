<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Harga standar jasa menjadi milik tiap cabang. Kolom lama diganti nama saja (lihat migrasi stok per cabang). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jasas', fn (Blueprint $t) => $t->renameColumn('harga_standar', 'harga_standar_lama'));
        Schema::create('jasa_cabangs', function (Blueprint $t) {
            $t->foreignId('jasa_id')->constrained()->cascadeOnDelete();
            $t->foreignId('cabang_id')->constrained('cabangs')->cascadeOnDelete();
            $t->unsignedBigInteger('harga_standar')->default(0);
            $t->primary(['jasa_id', 'cabang_id']);
        });
        DB::statement('INSERT INTO jasa_cabangs (jasa_id, cabang_id, harga_standar) SELECT j.id, c.id, j.harga_standar_lama FROM jasas j CROSS JOIN cabangs c');
    }

    public function down(): void
    {
        foreach (DB::table('jasa_cabangs')->where('cabang_id', (int) DB::table('cabangs')->min('id'))->get() as $r) {
            DB::table('jasas')->where('id', $r->jasa_id)->update(['harga_standar_lama' => $r->harga_standar]);
        }
        Schema::drop('jasa_cabangs');
        Schema::table('jasas', fn (Blueprint $t) => $t->renameColumn('harga_standar_lama', 'harga_standar'));
    }
};
