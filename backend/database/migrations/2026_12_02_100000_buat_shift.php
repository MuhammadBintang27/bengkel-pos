<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Shift kasir: dibuka dengan modal awal, ditutup dengan hitungan uang fisik di laci. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cabang_id')->constrained('cabangs');
            // sama dengan cabang_id selama terbuka, null setelah ditutup: database menjamin satu shift terbuka per cabang
            $t->unsignedBigInteger('buka_cabang_id')->nullable()->unique();
            $t->foreignId('dibuka_user_id')->constrained('users');
            $t->dateTime('dibuka_at');
            $t->unsignedBigInteger('modal_awal');
            $t->foreignId('ditutup_user_id')->nullable()->constrained('users');
            $t->dateTime('ditutup_at')->nullable();
            $t->bigInteger('seharusnya')->nullable(); // disalin saat ditutup, tidak berubah lagi
            $t->unsignedBigInteger('uang_fisik')->nullable();
            $t->json('rincian')->nullable(); // uang masuk dan keluar saat ditutup, untuk struk dan riwayat
            $t->string('catatan')->nullable();
            $t->index(['cabang_id', 'dibuka_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shifts');
    }
};
