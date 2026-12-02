<p align="center">
  <img src="frontend/public/favicon.svg" width="96" alt="Logo SIMOTO">
</p>

<h1 align="center">SIMOTO</h1>

<p align="center">
  <strong>Sistem Informasi Manajemen Otomotif</strong><br>
  Kasir, servis, stok, pembelian, komisi mekanik, dan pembukuan bengkel dalam satu aplikasi.
</p>

<p align="center">
  <img src="https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white" alt="Laravel 12">
  <img src="https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white" alt="PHP 8.2+">
  <img src="https://img.shields.io/badge/Vue-3-4FC08D?logo=vuedotjs&logoColor=white" alt="Vue 3">
  <img src="https://img.shields.io/badge/PrimeVue-4-41B883" alt="PrimeVue 4">
  <img src="https://img.shields.io/badge/MariaDB%20%2F%20MySQL-003545?logo=mariadb&logoColor=white" alt="MariaDB / MySQL">
  <img src="https://img.shields.io/badge/Tauri-2-24C8DB?logo=tauri&logoColor=white" alt="Tauri 2">
</p>

---

SIMOTO adalah aplikasi manajemen untuk bengkel motor, mobil, atau keduanya. Satu alur mencatat kendaraan masuk, jasa dan sparepart, mekanik yang mengerjakan, sampai pembayaran dan nota. Stok, harga pokok, komisi mekanik, kas harian, dan jurnal akuntansi ikut diperbarui secara otomatis, sehingga pemilik bisa melihat omzet dan laba tanpa menghitung manual.

Satu codebase bisa dipasang dengan tiga cara: **aplikasi desktop Windows** (server lokal dalam satu installer), **shared hosting**, atau **VPS**.

<p align="center">
  <img src="docs/gambar/login-desktop.png" width="74%" alt="Halaman login SIMOTO di desktop">
  &nbsp;
  <img src="docs/gambar/login-hp.png" width="22%" alt="Halaman login SIMOTO di HP">
</p>

## Daftar isi

- [Fitur](#fitur)
- [Peran pengguna](#peran-pengguna)
- [Pilihan pemasangan](#pilihan-pemasangan)
- [Teknologi](#teknologi)
- [Struktur repositori](#struktur-repositori)
- [Menjalankan untuk pengembangan](#menjalankan-untuk-pengembangan)
- [Pengujian](#pengujian)
- [Dokumentasi lanjutan](#dokumentasi-lanjutan)

## Fitur

### Operasional bengkel
- **Papan Servis.** Kendaraan yang sedang di bengkel dikelompokkan per tahap (Antri, Dikerjakan, Siap Bayar, Lunas Hari Ini), lengkap dengan lama pengerjaan dan peringatan bila terlalu lama. Kendaraan baru cukup didaftarkan dengan mengetik pelat nomor.
- **Kasir sparepart bergaya POS.** Grid barang dengan pencarian dan scan barcode, keranjang yang tahan refresh, bisa melayani beberapa pelanggan sekaligus, dan menahan keranjang untuk dibuka lagi nanti.
- **Nota** ukuran 58 mm, 80 mm, atau A5, serta pengiriman nota lewat WhatsApp.
- **Halaman mekanik** yang bisa dibuka dari HP: daftar pekerjaan, pembaruan status, serta saldo dan slip komisi sendiri.

### Stok dan pembelian
- **Satuan bertingkat** (pcs, box, dus, liter, dan seterusnya), masing-masing dengan harga jual dan barcode sendiri. Stok selalu disimpan dalam satuan dasar.
- **Penerimaan barang dari supplier**, dibayar lunas atau tempo, dengan harga pokok rata-rata tertimbang dan pengingat jatuh tempo.
- **Kartu stok, penyesuaian, dan stok opname** untuk banyak barang sekaligus. Stok tidak pernah minus.
- **Retur** dari pelanggan maupun ke supplier.

### Keuangan
- **Shift kasir** dengan modal awal, setoran, dan selisih kas.
- **Bon pelanggan**: sebagian bisa dibayar nanti, dengan pelunasan bertahap dan tagihan lewat WhatsApp.
- **Komisi mekanik**: masuk otomatis saat transaksi lunas, dicairkan per periode (harian, mingguan, atau bulanan) beserta slipnya, termasuk kasbon dan potongannya.
- **Pengeluaran operasional, rekap kas, dan laporan** omzet, laba kotor, dan laba bersih.
- **Jurnal akuntansi otomatis** dari setiap transaksi.

### Lainnya
- **Banyak cabang** dengan stok, harga, dan transfer barang antar cabang.
- **Pengingat servis berkala** untuk pelanggan, lewat WhatsApp.
- **Tampilan yang bisa diatur** pemilik: tema, warna utama, serta mode terang atau gelap.
- **Backup database harian** otomatis, plus backup dan pemulihan manual.

## Peran pengguna

| Peran | Akses |
|---|---|
| **Owner** | Semua fitur: master data, harga, void transaksi, stok, pencairan komisi, laporan, dan pengaturan |
| **Kasir** | Pelanggan, kendaraan, transaksi dan pembayaran, penerimaan barang, rekap kas hari ini |
| **Mekanik** | Pekerjaan yang ditugaskan kepadanya, status pengerjaan, serta saldo dan komisi sendiri |

Data sensitif seperti harga pokok, laba, dan komisi disembunyikan dari peran yang tidak berhak langsung di API, bukan hanya di tampilan.

## Pilihan pemasangan

| Pilihan | Cocok untuk | Panduan |
|---|---|---|
| **Desktop Windows** | Satu bengkel dengan satu laptop kasir. Installer sudah berisi PHP, Apache, dan MariaDB, dan HP mekanik terhubung lewat Wi-Fi bengkel. Dilengkapi lisensi per perangkat. | [tauri/README.md](tauri/README.md) |
| **Shared hosting** | Diakses dari mana saja tanpa server sendiri. Tidak butuh queue worker atau Node.js di server; cukup satu cron job. | [deploy/HOSTING.md](deploy/HOSTING.md) |
| **VPS** | Banyak klien di satu server, satu folder dan satu database per klien, dengan skrip update dan backup. | [deploy/README.md](deploy/README.md) |

## Teknologi

| Lapisan | Teknologi |
|---|---|
| Backend | Laravel 12 (PHP 8.2+), REST API JSON di `/api` |
| Autentikasi | Laravel Sanctum, mode SPA (session cookie dan CSRF) |
| Frontend | Vue 3, Vue Router, Pinia, PrimeVue 4, Tailwind CSS 4, Vite |
| Database | MariaDB atau MySQL (SQLite untuk pengujian) |
| Desktop | Tauri 2 (Rust) dengan PHP, Apache, dan MariaDB terpaket |
| Pengujian | PHPUnit (backend), Vitest (frontend) |

Frontend dibangun menjadi file statis di `backend/public/spa` dan dilayani Laravel dari domain yang sama dengan API, sehingga tidak perlu CORS dan bisa dibuka langsung dari HP.

## Struktur repositori

```
backend/    Aplikasi Laravel: API, logika bisnis, migrasi, dan pengujian
frontend/   SPA Vue 3; hasil build masuk ke backend/public/spa
tauri/      Pembungkus aplikasi desktop Windows dan alat lisensi
deploy/     Skrip dan panduan pemasangan di shared hosting dan VPS
docs/       Gambar untuk dokumentasi
RANCANGAN.md  Rancangan lengkap: alur, aturan bisnis, dan perhitungan
```

## Menjalankan untuk pengembangan

**Prasyarat:** PHP 8.2+, Composer, Node.js 20+, dan MariaDB atau MySQL.

### 1. Backend

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
```

Lalu sesuaikan `.env`:

```env
APP_LOCALE=id
APP_TIMEZONE=Asia/Jakarta
JENIS_BENGKEL=motor        # motor, mobil, atau keduanya

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=simoto
DB_USERNAME=root
DB_PASSWORD=
```

Siapkan database, lalu jalankan server:

```bash
php artisan migrate --seed
php artisan serve           # http://127.0.0.1:8000
```

### 2. Frontend

```bash
cd frontend
npm install
npm run dev                 # http://localhost:5173, permintaan /api diteruskan ke backend
```

Alamat backend bisa diganti lewat variabel `BACKEND_URL` bila tidak berjalan di `http://127.0.0.1:8000`.

### 3. Masuk

Gunakan akun awal **`owner` / `owner123`**. Aplikasi akan meminta password diganti saat login pertama.

### Build produksi

```bash
cd frontend
npm run build               # hasil di backend/public/spa
```

## Pengujian

```bash
cd backend && php artisan test     # pengujian fitur backend (PHPUnit)
cd frontend && npm test            # pengujian logika frontend (Vitest)
```

## Dokumentasi lanjutan

- [RANCANGAN.md](RANCANGAN.md): rancangan sistem, alur kerja, aturan bisnis, dan rumus perhitungan (harga pokok, komisi, laba).
- [tauri/README.md](tauri/README.md): build installer desktop, lisensi, data, serta backup dan pemulihan.
- [deploy/HOSTING.md](deploy/HOSTING.md): pemasangan di shared hosting.
- [deploy/README.md](deploy/README.md): pemasangan dan perawatan di VPS.

---

<p align="center">© 2026 SIMOTO · Sistem Informasi Manajemen Otomotif</p>
