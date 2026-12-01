# Membuat zip siap unggah untuk shared hosting. Hasil: deploy/hasil/bengkel-<versi>.zip. Jalankan dari PowerShell.
$ErrorActionPreference = 'Stop'
$akar = Split-Path -Parent $PSScriptRoot
$hasil = Join-Path $PSScriptRoot 'hasil'
$isi = Join-Path $hasil 'isi'
if (Test-Path $isi) { Remove-Item -Recurse -Force $isi }
New-Item -ItemType Directory -Force $isi | Out-Null

Push-Location "$akar\frontend"
npm run build
if ($LASTEXITCODE) { Pop-Location; throw 'Build frontend gagal' }
Pop-Location

# .env, data, dan tes milik laptop pengembang TIDAK boleh ikut. storage hanya kerangka foldernya.
robocopy "$akar\backend" $isi /E /NFL /NDL /NJH /NJS /NP `
  /XD "$akar\backend\vendor" "$akar\backend\storage" "$akar\backend\tests" "$akar\backend\node_modules" "$akar\backend\bootstrap\cache" `
  /XF .env .env.backup .env.production *.sqlite phpunit*.xml .phpunit.result.cache | Out-Null
if ($LASTEXITCODE -ge 8) { throw "Menyalin backend gagal ($LASTEXITCODE)" }
foreach ($d in 'app\private', 'app\public', 'framework\cache\data', 'framework\sessions', 'framework\views', 'logs') {
  New-Item -ItemType Directory -Force "$isi\storage\$d" | Out-Null
  Set-Content -Path "$isi\storage\$d\.gitignore" -Value "*`n!.gitignore" -Encoding ascii
}
New-Item -ItemType Directory -Force "$isi\bootstrap\cache" | Out-Null
Set-Content -Path "$isi\bootstrap\cache\.gitignore" -Value "*`n!.gitignore" -Encoding ascii
composer install --working-dir="$isi" --no-dev --optimize-autoloader --no-interaction --no-scripts
if ($LASTEXITCODE) { throw 'composer install gagal' }
$bocor = Get-ChildItem -Recurse -Force $isi -File | Where-Object { $_.Name -eq '.env' -or $_.Extension -eq '.sqlite' }
if ($bocor) { throw "File rahasia ikut tersalin: $($bocor.FullName -join ', ')" }

$versi = "$(Get-Date -Format yyyyMMdd)-$(git -C $akar rev-parse --short HEAD)"
$zip = Join-Path $hasil "bengkel-$versi.zip"
if (Test-Path $zip) { Remove-Item -Force $zip }
# tar bawaan Windows menulis pemisah folder "/" (Compress-Archive menulis "\" yang rusak bila diekstrak di Linux)
tar.exe -a -c -f $zip -C $isi .
if ($LASTEXITCODE) { throw 'Membuat zip gagal' }
Remove-Item -Recurse -Force $isi
Write-Host "Siap diunggah: $zip ($([math]::Round((Get-Item $zip).Length / 1MB)) MB)"
