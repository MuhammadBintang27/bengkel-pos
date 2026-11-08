<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Buku besar double-entry: bagan akun + jurnal (header) + baris jurnal. Jumlah dalam rupiah bulat. */
return new class extends Migration
{
    private const AKUN = [
        ['1101', 'Kas Laci', 'aset'],
        ['1102', 'Bank / Transfer / QRIS', 'aset'],
        ['1201', 'Persediaan Sparepart', 'aset'],
        ['1301', 'Piutang Kasbon Mekanik', 'aset'],
        ['2101', 'Utang Usaha (Supplier)', 'kewajiban'],
        ['2201', 'Utang Komisi Mekanik', 'kewajiban'],
        ['3101', 'Modal Pemilik', 'ekuitas'],
        ['4101', 'Pendapatan Jasa Servis', 'pendapatan'],
        ['4102', 'Pendapatan Penjualan Sparepart', 'pendapatan'],
        ['5101', 'Harga Pokok Penjualan (HPP)', 'beban'],
        ['5201', 'Beban Komisi Mekanik', 'beban'],
        ['5301', 'Selisih Persediaan', 'beban'],
    ];

    public function up(): void
    {
        Schema::create('akuns', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 10)->unique();
            $table->string('nama', 60);
            $table->string('tipe', 12); // aset, kewajiban, ekuitas, pendapatan, beban
            $table->timestamps();
        });

        Schema::create('jurnals', function (Blueprint $table) {
            $table->id();
            $table->date('tanggal')->index();
            $table->string('keterangan');
            $table->string('sumber_tipe', 20); // transaksi, pembelian, kasbon, pencairan, stok, manual
            $table->unsignedBigInteger('sumber_id')->nullable();
            $table->foreignId('balik_dari')->nullable()->constrained('jurnals'); // jurnal pembalik menunjuk jurnal asalnya
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->timestamps();
            $table->index(['sumber_tipe', 'sumber_id']);
        });

        Schema::create('jurnal_baris', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jurnal_id')->constrained('jurnals')->cascadeOnDelete();
            $table->foreignId('akun_id')->constrained('akuns');
            $table->unsignedBigInteger('debit')->default(0);
            $table->unsignedBigInteger('kredit')->default(0);
            $table->index('akun_id');
        });

        $now = now();
        DB::table('akuns')->insert(array_map(fn ($a) => ['kode' => $a[0], 'nama' => $a[1], 'tipe' => $a[2], 'created_at' => $now, 'updated_at' => $now], self::AKUN));
    }

    public function down(): void
    {
        Schema::dropIfExists('jurnal_baris');
        Schema::dropIfExists('jurnals');
        Schema::dropIfExists('akuns');
    }
};
