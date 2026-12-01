# Menyiapkan isi installer di src-tauri/sumber: aplikasi Laravel + frontend, PHP, Apache, dan MariaDB.
# Jalankan dari PowerShell (bukan Git Bash). Dipanggil otomatis oleh `npm run build`.
param(
  [string]$MariaDB = 'D:\Dev\mariadb-11.4',
  [string]$Php = 'C:\xampp\php',
  [string]$Apache = 'C:\xampp\apache',
  [switch]$UntukTes # boleh tanpa kunci lisensi; installer yang dibuat begini tidak bisa diaktifkan
)
$ErrorActionPreference = 'Stop'
$akar = Split-Path -Parent $PSScriptRoot
$sumber = Join-Path $PSScriptRoot 'src-tauri\sumber'

foreach ($f in "$MariaDB\bin\mariadbd.exe", "$Php\php8apache2_4.dll", "$Apache\bin\httpd.exe") {
  if (-not (Test-Path $f)) { throw "Tidak ditemukan: $f. Atur lewat parameter -MariaDB, -Php, atau -Apache." }
}
if (-not $UntukTes -and (Get-Content -Raw "$PSScriptRoot\src-tauri\lisensi.pub") -notmatch '^[0-9a-f]{64}\s*$') {
  throw 'Kunci lisensi belum dibuat. Sekali saja: cd alat-lisensi; cargo run --release -- buat-kunci'
}
if (Test-Path $sumber) { Remove-Item -Recurse -Force $sumber }
New-Item -ItemType Directory -Force "$sumber\app", "$sumber\php\ext", "$sumber\apache\bin", "$sumber\apache\modules", "$sumber\apache\conf", "$sumber\mariadb\bin" | Out-Null

# --- aplikasi
Push-Location "$akar\frontend"
npm run build
if ($LASTEXITCODE) { Pop-Location; throw 'Build frontend gagal' }
Pop-Location

# .env, data, dan tes milik laptop pengembang TIDAK boleh ikut ke installer klien.
robocopy "$akar\backend" "$sumber\app" /E /NFL /NDL /NJH /NJS /NP `
  /XD "$akar\backend\vendor" "$akar\backend\storage" "$akar\backend\tests" "$akar\backend\node_modules" "$akar\backend\bootstrap\cache" `
  /XF .env .env.* *.sqlite phpunit.xml .phpunit.result.cache | Out-Null
if ($LASTEXITCODE -ge 8) { throw "Menyalin backend gagal ($LASTEXITCODE)" }
New-Item -ItemType Directory -Force "$sumber\app\bootstrap\cache" | Out-Null
composer install --working-dir="$sumber\app" --no-dev --optimize-autoloader --no-interaction --no-scripts
if ($LASTEXITCODE) { throw 'composer install gagal' }
$bocor = Get-ChildItem -Recurse -Force "$sumber\app" -File | Where-Object { $_.Name -eq '.env' -or $_.Extension -eq '.sqlite' }
if ($bocor) { throw "File rahasia ikut tersalin: $($bocor.FullName -join ', ')" }
# Penanda build: bila berbeda dari yang terpasang, aplikasi membuat backup lalu menjalankan migrasi.
$git = (git -C $akar rev-parse --short HEAD)
Set-Content -Path "$sumber\app\build.txt" -Value "$(Get-Date -Format yyyyMMdd-HHmmss)-$git" -Encoding ascii

# --- PHP: hanya yang dipakai
Copy-Item "$Php\php.exe", "$Php\*.dll" "$sumber\php\"
foreach ($e in 'curl', 'fileinfo', 'gd', 'intl', 'mbstring', 'opcache', 'openssl', 'pdo_mysql', 'zip') { Copy-Item "$Php\ext\php_$e.dll" "$sumber\php\ext\" }
Copy-Item "$Php\license.txt" "$sumber\php\" -ErrorAction SilentlyContinue

# --- Apache
Copy-Item "$Apache\bin\httpd.exe", "$Apache\bin\*.dll" "$sumber\apache\bin\"
foreach ($m in 'authz_core', 'dir', 'mime', 'negotiation', 'rewrite') { Copy-Item "$Apache\modules\mod_$m.so" "$sumber\apache\modules\" }
Copy-Item "$Apache\conf\mime.types" "$sumber\apache\conf\"
Copy-Item "$Apache\LICENSE.txt" "$sumber\apache\" -ErrorAction SilentlyContinue

# --- MariaDB. mysqld.exe: nama lama yang dipanggil mariadb-install-db saat membuat database pertama
foreach ($f in 'mariadbd.exe', 'mysqld.exe', 'mariadb.exe', 'mariadb-install-db.exe', 'mariadb-admin.exe', 'mariadb-dump.exe') { Copy-Item "$MariaDB\bin\$f" "$sumber\mariadb\bin\" }
Copy-Item "$MariaDB\bin\*.dll" "$sumber\mariadb\bin\"
Copy-Item -Recurse "$MariaDB\share" "$sumber\mariadb\share"

# Runtime Visual C++ ikut dibawa: laptop klien yang bersih belum tentu memilikinya.
foreach ($d in 'vcruntime140.dll', 'vcruntime140_1.dll', 'msvcp140.dll') {
  foreach ($t in "$sumber\php", "$sumber\apache\bin", "$sumber\mariadb\bin") { Copy-Item "$env:SystemRoot\System32\$d" $t -Force }
}

$mb = [math]::Round(((Get-ChildItem -Recurse $sumber | Measure-Object Length -Sum).Sum) / 1MB)
Write-Host "Siap: $sumber ($mb MB)"
