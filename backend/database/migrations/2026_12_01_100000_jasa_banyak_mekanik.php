<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Satu baris jasa bisa dikerjakan beberapa mekanik, masing-masing dengan porsi. Data lama = satu mekanik porsi 100.
 * Data dititipkan di tabel tanpa foreign key selama transaksi_jasas diubah: SQLite membangun ulang tabel itu, dan
 * tabel anak yang sudah terhubung akan ikut terhapus (cascade).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->titipkan('SELECT id AS transaksi_jasa_id, mekanik_id, 100 AS porsi, komisi_persen, komisi, created_at, updated_at FROM transaksi_jasas');

        Schema::table('transaksi_jasas', function (Blueprint $table) {
            $table->dropForeign(['mekanik_id']);
        });
        Schema::table('transaksi_jasas', function (Blueprint $table) {
            $table->dropColumn(['mekanik_id', 'komisi_persen']);
        });

        Schema::create('transaksi_jasa_mekaniks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaksi_jasa_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mekanik_id')->constrained();
            $table->decimal('porsi', 5, 2);
            $table->decimal('komisi_persen', 5, 2);
            $table->unsignedBigInteger('komisi');
            $table->timestamps();
            $table->unique(['transaksi_jasa_id', 'mekanik_id']);
        });
        DB::statement('INSERT INTO transaksi_jasa_mekaniks (transaksi_jasa_id, mekanik_id, porsi, komisi_persen, komisi, created_at, updated_at)
            SELECT transaksi_jasa_id, mekanik_id, porsi, komisi_persen, komisi, created_at, updated_at FROM titipan_mekaniks');
        Schema::drop('titipan_mekaniks');
    }

    /** Hanya mekanik pertama yang bisa dikembalikan ke baris jasa. */
    public function down(): void
    {
        $this->titipkan('SELECT id, transaksi_jasa_id, mekanik_id, komisi_persen FROM transaksi_jasa_mekaniks');
        Schema::drop('transaksi_jasa_mekaniks');
        Schema::table('transaksi_jasas', function (Blueprint $table) {
            $table->foreignId('mekanik_id')->nullable()->constrained();
            $table->decimal('komisi_persen', 5, 2)->default(0);
        });
        foreach (DB::table('titipan_mekaniks')->orderByDesc('id')->get() as $m) {
            DB::table('transaksi_jasas')->where('id', $m->transaksi_jasa_id)->update(['mekanik_id' => $m->mekanik_id, 'komisi_persen' => $m->komisi_persen]);
        }
        Schema::drop('titipan_mekaniks');
    }

    private function titipkan(string $select): void
    {
        Schema::dropIfExists('titipan_mekaniks');
        DB::statement("CREATE TABLE titipan_mekaniks AS $select");
    }
};
