# Pasang di shared hosting (paket beli putus + server)

## Syarat hosting
PHP 8.2+ (ekstensi `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd`, `intl`, `zip`), MySQL atau MariaDB, document root yang bisa diarahkan ke folder `public/`, cron job, HTTPS. SSH atau Terminal sangat disarankan.

## Buat file unggahan (di laptop pengembang, PowerShell)

```
.\deploy\zip-hosting.ps1
```

## Pasang pertama
1. Buat database dan user database di panel hosting.
2. Unggah zip ke folder di **luar** `public_html`, lalu ekstrak. Arahkan document root domain ke `public/` di folder itu.
3. Salin `.env.example` menjadi `.env` dan isi:
   ```
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://namabengkel.com
   APP_LOCALE=id
   APP_TIMEZONE=Asia/Jakarta
   LOG_STACK=daily
   JENIS_BENGKEL=motor
   MAKS_CABANG=1
   DB_CONNECTION=mysql
   DB_DATABASE=...
   DB_USERNAME=...
   DB_PASSWORD=...
   SANCTUM_STATEFUL_DOMAINS=namabengkel.com
   SESSION_DOMAIN=namabengkel.com
   SESSION_SECURE_COOKIE=true
   ```
4. Di Terminal:
   ```
   php artisan key:generate
   php artisan migrate --force
   php artisan db:seed --force
   php artisan config:cache && php artisan route:cache
   ```
5. Tambah cron job tiap menit (sesuaikan lokasi PHP dan folder):
   ```
   * * * * * cd /home/user/bengkel && php artisan schedule:run >/dev/null 2>&1
   ```
6. Login `owner` / `owner123` dan **segera ganti password**.

## Backup
- Otomatis tiap 23:30 ke `storage/app/backups` (14 terbaru), lewat cron di atas.
- Salinan itu ada **di server yang sama**. Pemilik harus rutin mengunduh lewat **Pengaturan > Unduh backup sekarang**.
- Cek sesekali bahwa cron jalan: `php artisan db:backup` harus berhasil dan file baru muncul tiap hari.

## Update
1. Unduh backup.
2. `php artisan down`
3. Unggah zip baru dan ekstrak menimpa folder aplikasi. `.env` dan data di `storage` tidak ada di dalam zip, jadi tetap.
4. `rm -f bootstrap/cache/*.php`, lalu `php artisan package:discover`, `php artisan migrate --force`, `php artisan config:cache`, `php artisan route:cache`
5. `php artisan up`

File yang sudah dihapus dari versi baru tetap tertinggal di server; biasanya tidak berpengaruh.

## Pulihkan backup
Ini **menimpa** data. Lewat phpMyAdmin: pilih database, tab **Import**, unggah file `.sql.gz`. Atau di Terminal:
```
gunzip -c storage/app/backups/<file>.sql.gz | mysql -u USER -p NAMA_DATABASE
```
