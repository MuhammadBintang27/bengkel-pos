<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Prive: uang yang diambil pemilik untuk keperluan pribadi. Akun ekuitas bersaldo debit (mengurangi modal). */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('akuns')->where('kode', '3201')->exists()) {
            DB::table('akuns')->insert(['kode' => '3201', 'nama' => 'Prive Pemilik', 'tipe' => 'ekuitas', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        DB::table('akuns')->where('kode', '3201')->delete();
    }
};
