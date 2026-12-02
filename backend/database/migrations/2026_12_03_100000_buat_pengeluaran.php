<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Pengeluaran operasional (listrik, bensin, gaji, sewa, ...): beban usaha, dibayar dari laci atau dari luar. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengeluarans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cabang_id')->constrained('cabangs');
            $t->date('tanggal');
            $t->string('kategori', 40);
            $t->string('keterangan', 200)->nullable();
            $t->unsignedBigInteger('jumlah');
            $t->string('sumber', 10); // laci, luar
            $t->foreignId('user_id')->constrained('users');
            $t->dateTime('batal_at')->nullable();
            $t->foreignId('batal_user_id')->nullable()->constrained('users');
            $t->string('batal_alasan')->nullable();
            $t->timestamps();
            $t->index(['cabang_id', 'tanggal']);
        });

        $now = now();
        DB::table('akuns')->insert(['kode' => '5401', 'nama' => 'Beban Operasional', 'tipe' => 'beban', 'created_at' => $now, 'updated_at' => $now]);
    }

    public function down(): void
    {
        DB::table('akuns')->where('kode', '5401')->delete();
        Schema::dropIfExists('pengeluarans');
    }
};
