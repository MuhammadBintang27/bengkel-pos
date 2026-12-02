<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kapan pemilik terakhir diingatkan servis berkala, supaya tidak diingatkan berulang untuk servis yang sama. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kendaraans', fn (Blueprint $t) => $t->dateTime('diingatkan_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('kendaraans', fn (Blueprint $t) => $t->dropColumn('diingatkan_at'));
    }
};
