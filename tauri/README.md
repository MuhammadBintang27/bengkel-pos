# Aplikasi desktop (paket beli putus, laptop klien)

Satu installer Windows berisi aplikasi (`backend/` + hasil build `frontend/`), PHP, Apache, dan MariaDB. Klien tidak perlu memasang apa pun lagi. Tidak ada kode aplikasi kedua di folder ini: saat build, sumbernya disalin dari `backend/` dan `frontend/`.

- MariaDB di `127.0.0.1:3308`, aplikasi di port `8090` (bisa dibuka HP di Wi-Fi yang sama: `http://<IP laptop>:8090`).
- Menutup jendela hanya menyembunyikannya. Menyala otomatis saat Windows dinyalakan. Menu tray **Matikan server dan keluar** menghentikan semuanya.

## Syarat build (di laptop pengembang)

- Node.js, Composer, Rust (`stable-x86_64-pc-windows-msvc`), Visual Studio Build Tools (Desktop development with C++)
- XAMPP di `C:\xampp` (sumber PHP dan Apache)
- MariaDB 11.4 versi ZIP di `D:\Dev\mariadb-11.4`

Lokasi lain: `.\siapkan.ps1 -MariaDB <folder> -Php <folder> -Apache <folder>`.

## Build

Dari **PowerShell**, bukan Git Bash:

```
cd tauri
npm install
npm run build
```

Hasil: `src-tauri/target/release/bundle/nsis/*.exe`.

Sebelum merilis versi baru, naikkan `version` di `src-tauri/tauri.conf.json` dan `Cargo.toml`, lalu jalankan tes (`npm run siapkan`, lalu `npm test`). Tes memakai folder sementara, tetapi port 3308 dan 8090 harus kosong (tutup aplikasinya).

## Pemasangan di klien

1. Jalankan installer (minta izin admin sekali, termasuk untuk aturan firewall).
2. Buka **Aplikasi Bengkel**, pilih jenis bengkel, tunggu sampai muncul halaman login.
3. Login `owner` / `owner123`, **segera ganti password**.
4. Klik kanan ikon tray, **Backup dan pulihkan**, pilih folder flashdisk atau Google Drive.
5. Praktikkan sekali pemulihan di depan klien.
6. Untuk HP mekanik, atur IP tetap laptop di router.

Perbarui aplikasi dengan menjalankan installer baru di atas yang lama. Saat dibuka, aplikasi membuat backup lalu menyesuaikan database.

## Data

Semua di `C:\ProgramData\BengkelData\`, tidak terhapus saat update atau uninstall.

| Isi | Keterangan |
|---|---|
| `config.json` | Password database dan kunci aplikasi. **Jangan dihapus.** Zona waktu bisa diubah di sini (`Asia/Jakarta`, `Asia/Makassar`, `Asia/Jayapura`), lalu buka ulang aplikasi |
| `db\` | Database |
| `backup\` | Backup harian, manual, sebelum update, sebelum pulihkan, dan saat keluar. 14 terbaru per jenis |
| `log\`, `storage\logs\` | Catatan bila ada masalah |

## Backup dan pulihkan

File `bengkel-<tanggal>-<jam>-<jenis>.sql.gz`. Isinya data pelanggan dan keuangan, **tidak dikunci kata sandi**.

Laptop baru: pasang, pada layar pertama pilih **Saya punya file backup**, pulihkan. Data pengguna dan password ikut dari backup.

## Batasan

- Satu laptop, satu bengkel, tanpa cabang.
- Satu akun Windows: data dibuat oleh akun yang pertama membuka aplikasi.
- Akun Windows lain di laptop itu bisa membaca folder data.
- Belum ada lisensi: installer bisa dipasang di laptop mana pun.
- Bila penyesuaian database saat update gagal, pasang lagi installer versi lama lalu pulihkan backup `sebelum-update`.
