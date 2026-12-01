# Uji backup PHP: migrasi + data awal di MariaDB sementara, db:backup, impor ke database kosong, lalu bandingkan isinya.
param([string]$MariaDB = 'D:\Dev\mariadb-11.4')
$ErrorActionPreference = 'Stop'
$bin = "$MariaDB\bin"
$backend = Join-Path (Split-Path -Parent $PSScriptRoot) 'backend'
$kerja = Join-Path $env:TEMP "bengkel-tes-backup-$PID"
$storage = Join-Path $kerja 'storage'
New-Item -ItemType Directory -Force "$storage\app", "$storage\logs", "$storage\framework\views", "$storage\framework\cache" | Out-Null
& "$bin\mariadb-install-db.exe" "--datadir=$kerja\db" '--password=tes' | Out-Null
$proses = Start-Process "$bin\mariadbd.exe" -ArgumentList '--no-defaults', "--datadir=`"$kerja\db`"", '--port=3399', '--bind-address=127.0.0.1' -PassThru -WindowStyle Hidden
function Invoke-Sql([string]$kueri) { & "$bin\mariadb.exe" -h 127.0.0.1 -P 3399 -u root -ptes -N -B -e $kueri }
try {
  $siap = $false
  foreach ($i in 1..60) {
    $ErrorActionPreference = 'Continue'; Invoke-Sql 'CREATE DATABASE IF NOT EXISTS asal; CREATE DATABASE IF NOT EXISTS salinan' 2>$null; $ErrorActionPreference = 'Stop'
    if ($LASTEXITCODE -eq 0) { $siap = $true; break }
    Start-Sleep -Milliseconds 500
  }
  if (-not $siap) { throw 'MariaDB tidak menyala' }
  $env:DB_CONNECTION = 'mysql'; $env:DB_HOST = '127.0.0.1'; $env:DB_PORT = '3399'; $env:DB_DATABASE = 'asal'
  $env:DB_USERNAME = 'root'; $env:DB_PASSWORD = 'tes'; $env:LARAVEL_STORAGE_PATH = $storage
  Push-Location $backend
  php artisan migrate --force --seed | Out-Null
  if ($LASTEXITCODE) { throw 'migrasi gagal' }
  Invoke-Sql "INSERT INTO asal.pengaturans (kunci, nilai) VALUES ('alamat', 'Jl. \`"Kutip\`" & titik; koma, emoji \\ garis')"
  php artisan db:backup
  if ($LASTEXITCODE) { throw 'db:backup gagal' }
  Pop-Location
  $file = Get-ChildItem "$storage\app\backups\*.sql.gz" | Select-Object -First 1
  if (-not $file) { throw 'file backup tidak ada' }
  $sql = "$kerja\isi.sql"
  $masuk = [IO.Compression.GzipStream]::new([IO.File]::OpenRead($file.FullName), [IO.Compression.CompressionMode]::Decompress)
  $keluar = [IO.File]::Create($sql); $masuk.CopyTo($keluar); $keluar.Close(); $masuk.Close()
  cmd /c "`"$bin\mariadb.exe`" -h 127.0.0.1 -P 3399 -u root -ptes salinan < `"$sql`""
  if ($LASTEXITCODE) { throw 'impor backup gagal' }
  $tabel = Invoke-Sql "SELECT table_name FROM information_schema.tables WHERE table_schema='asal' ORDER BY 1"
  foreach ($t in $tabel) {
    $a = (Invoke-Sql "CHECKSUM TABLE asal.$t").Split("`t")[1]
    $b = (Invoke-Sql "CHECKSUM TABLE salinan.$t").Split("`t")[1]
    if ($a -ne $b) { throw "Isi tabel $t berbeda setelah dipulihkan" }
  }
  Write-Host "Lolos: $($tabel.Count) tabel sama persis setelah dipulihkan."
}
finally {
  Stop-Process -Id $proses.Id -Force -Confirm:$false
  Start-Sleep -Seconds 1
  Remove-Item -Recurse -Force $kerja -ErrorAction SilentlyContinue
}
