# Pasang dan rawat di VPS

Satu VPS, satu folder dan satu database per klien.

```
/srv/bengkel/
  sumber/          git clone repo ini (tempat build, tidak dibuka ke web)
  klien/<nama>/    isi backend/ milik satu klien, dengan .env sendiri
  backup/<nama>/   backup database
```

## Siapkan server (sekali)

Pasang PHP 8.2+ (FPM, dengan ekstensi untuk Laravel dan PhpSpreadsheet), Composer, Node.js, MySQL atau MariaDB, nginx, git, rsync, curl.

Buat satu user Linux `bengkel` yang menjalankan skrip **dan** PHP-FPM, supaya tidak ada masalah izin file. nginx hanya perlu bisa membaca folder `public/`.

```bash
git clone <alamat-repo> /srv/bengkel/sumber
```

## Tambah klien baru

Contoh nama klien `majumotor`. Pakai database dan user database tersendiri untuk tiap klien.

```bash
cd /srv/bengkel/sumber/backend && composer install --no-dev --optimize-autoloader
cd ../frontend && npm ci && npm run build
mkdir -p /srv/bengkel/klien/majumotor
rsync -a --exclude=/.env --exclude=/tests/ --exclude='/bootstrap/cache/*.php' ../backend/ /srv/bengkel/klien/majumotor/
cd /srv/bengkel/klien/majumotor && cp .env.example .env && chmod 600 .env
```

Isi `.env`:

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://majumotor.domainanda.com
APP_LOCALE=id
APP_TIMEZONE=Asia/Jakarta
LOG_STACK=daily
JENIS_BENGKEL=motor            # motor | mobil | keduanya
MAKS_CABANG=1                  # jumlah cabang sesuai paket klien
DB_CONNECTION=mysql
DB_DATABASE=majumotor
DB_USERNAME=majumotor
DB_PASSWORD=...
SANCTUM_STATEFUL_DOMAINS=majumotor.domainanda.com
SESSION_DOMAIN=majumotor.domainanda.com
SESSION_SECURE_COOKIE=true
```

```bash
php artisan key:generate
php artisan migrate --force
php artisan db:seed --force
php artisan config:cache && php artisan route:cache
```

Arahkan nginx ke `/srv/bengkel/klien/majumotor/public` (konfigurasi Laravel standar) dan pasang HTTPS dengan certbot.

**Segera login dan ganti password `owner`.** Password awalnya sama di setiap instalasi baru.

## Menambah jatah cabang

Ubah `MAKS_CABANG` di `.env` klien, lalu `php artisan config:cache`. Menu **Cabang** muncul untuk owner cabang pertama bila jatahnya lebih dari 1.

## Backup harian

`crontab -e` sebagai user `bengkel`:

```
30 23 * * * BACKUP_REMOTE=drive:bengkel-backup bash /srv/bengkel/sumber/deploy/backup.sh >> /srv/bengkel/backup.log 2>&1
```

- `BACKUP_REMOTE` adalah tujuan [rclone](https://rclone.org) di luar server (atur dulu dengan `rclone config`). Tanpa itu backup hanya ada di VPS dan ikut hilang bila VPS rusak.
- Disimpan 14 terbaru per klien di server (`SIMPAN=30` untuk mengubah). Salinan di luar server tidak dihapus otomatis.
- Periksa `backup.log` secara berkala: skrip tidak mengirim notifikasi.

## Update

Push perubahan ke git, lalu update klien percobaan dulu, baru semuanya:

```bash
bash /srv/bengkel/sumber/deploy/update.sh percobaan
bash /srv/bengkel/sumber/deploy/update.sh --semua
```

Tiap klien: mode perawatan → backup → salin versi baru → migrasi → nyalakan → cek. Berhenti di klien pertama yang gagal. Versi terpasang tercatat di `klien/<nama>/storage/versi`. Lakukan saat bengkel tutup.

## Pulihkan backup

Ini **menimpa** data klien tersebut. Semua data setelah waktu backup hilang.

```bash
cd /srv/bengkel/klien/majumotor
php artisan down
gunzip -c /srv/bengkel/backup/majumotor/<file>.sql.gz | mysql -u majumotor -p majumotor
php artisan up
```

Bila update gagal di tengah migrasi, kosongkan dulu database (hapus lalu buat lagi) sebelum memulihkan, dan kembalikan juga kode versi lama. Coba pemulihan ke database percobaan sesekali.

## Sewa telat bayar

Belum otomatis. Untuk sementara `php artisan down` mematikan aplikasi klien, `php artisan up` menyalakannya lagi.
