<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Transfer stok antar cabang. Jumlah dalam satuan dasar. Beda pemilik = jual-beli dengan harga transfer. */
return new class extends Migration
{
    private const AKUN = [
        ['1202', 'Persediaan Dalam Perjalanan', 'aset'],
        ['1302', 'Piutang Antar Cabang', 'aset'],
        ['2102', 'Utang Antar Cabang', 'kewajiban'],
        ['3301', 'Pindah Barang Antar Cabang', 'ekuitas'],
        ['4103', 'Penjualan ke Cabang Lain', 'pendapatan'],
    ];

    public function up(): void
    {
        Schema::create('transfers', function (Blueprint $t) {
            $t->id();
            $t->string('nomor', 20)->unique();
            $t->foreignId('dari_cabang_id')->constrained('cabangs');
            $t->foreignId('ke_cabang_id')->constrained('cabangs');
            $t->boolean('beda_pemilik'); // dicatat saat dibuat
            $t->string('status', 15); // diminta, menunggu_harga, disetujui, dikirim, diterima, ditolak, batal
            $t->unsignedBigInteger('total')->default(0); // tagihan beda pemilik, menurut jumlah yang diterima
            $t->string('status_bayar', 10)->nullable(); // belum, lunas (hanya beda pemilik)
            $t->string('metode_bayar', 10)->nullable();
            $t->dateTime('dibayar_at')->nullable();
            $t->string('selisih', 10)->nullable(); // kembali, hilang
            $t->string('catatan')->nullable();
            $t->string('alasan')->nullable();
            $t->foreignId('dibuat_user_id')->constrained('users');
            foreach (['disetujui', 'dikirim', 'diterima'] as $tahap) {
                $t->foreignId("{$tahap}_user_id")->nullable()->constrained('users');
                $t->dateTime("{$tahap}_at")->nullable();
            }
            $t->timestamps();
            $t->index(['dari_cabang_id', 'status']);
            $t->index(['ke_cabang_id', 'status']);
        });
        Schema::create('transfer_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('transfer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('sparepart_id')->constrained();
            $t->decimal('qty_diminta', 12, 2);
            $t->decimal('qty_dikirim', 12, 2)->nullable();
            $t->decimal('qty_diterima', 12, 2)->nullable();
            $t->unsignedBigInteger('hpp')->nullable();   // modal pengirim saat dikirim
            $t->unsignedBigInteger('harga')->nullable(); // harga transfer (beda pemilik)
        });
        Schema::table('stok_mutasis', fn (Blueprint $t) => $t->unsignedBigInteger('transfer_id')->nullable());

        $now = now();
        DB::table('akuns')->insert(array_map(fn ($a) => ['kode' => $a[0], 'nama' => $a[1], 'tipe' => $a[2], 'created_at' => $now, 'updated_at' => $now], self::AKUN));
    }

    public function down(): void
    {
        DB::table('akuns')->whereIn('kode', array_column(self::AKUN, 0))->delete();
        Schema::table('stok_mutasis', fn (Blueprint $t) => $t->dropColumn('transfer_id'));
        Schema::dropIfExists('transfer_items');
        Schema::dropIfExists('transfers');
    }
};
