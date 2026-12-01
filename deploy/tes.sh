#!/usr/bin/env bash
# Tes alur backup.sh dan update.sh dengan perintah tiruan (tanpa MySQL/server). Pakai: bash deploy/tes.sh
set -euo pipefail
SKRIP=$(cd "$(dirname "$0")" && pwd)
T=$(mktemp -d)
trap 'rm -rf "$T"' EXIT
export BASE="$T/bengkel" LOG="$T/log" PATH="$T/bin:$PATH"
mkdir -p "$T/bin" "$BASE/sumber/backend/public/spa" "$BASE/sumber/frontend" "$BASE/klien/a" "$BASE/klien/b"
touch "$BASE/sumber/backend/public/spa/index.html"
for k in a b; do printf 'APP_URL=http://%s.test\nDB_DATABASE=db_%s\nDB_USERNAME=u\nDB_PASSWORD="r a$h"\n' "$k" "$k" >"$BASE/klien/$k/.env"; done

tiruan() { printf '#!/usr/bin/env bash\n%s\n' "$2" >"$T/bin/$1"; chmod +x "$T/bin/$1"; }
tiruan mysqldump '[[ $MYSQL_PWD == "r a\$h" ]] || exit 9; echo "-- isi"; [[ -n ${DUMP_RUSAK:-} ]] && exit 2; echo "-- Dump completed"'
tiruan php 'echo "$(basename "$PWD") php $*" >>"$LOG"; [[ $2 == migrate && -n ${MIGRASI_RUSAK:-} ]] && exit 1; exit 0'
for c in git composer npm rsync; do tiruan $c 'exit 0'; done
tiruan curl 'exit 0'

cek() { if ! eval "$1"; then echo "GAGAL: $2" >&2; exit 1; fi; echo "ok  $2"; }
jumlah() { find "$BASE/backup/$1" -name "$2" | wc -l; }
reset() { rm -rf "$LOG" "$BASE/backup"; }

reset; bash "$SKRIP/backup.sh" >/dev/null
cek '[[ $(jumlah a "*.sql.gz") -eq 1 && $(jumlah b "*.sql.gz") -eq 1 ]]' 'backup semua klien'

reset; mkdir -p "$BASE/backup/a"; for i in 1 2 3; do echo | gzip >"$BASE/backup/a/db_a-2000010$i.sql.gz"; done
SIMPAN=2 bash "$SKRIP/backup.sh" a >/dev/null
cek '[[ $(jumlah a "*.sql.gz") -eq 2 && ! -e $BASE/backup/a/db_a-20000101.sql.gz ]]' 'hanya backup terbaru yang disimpan'

reset; mkdir -p "$BASE/backup/a"; echo | gzip >"$BASE/backup/a/lama.sql.gz"
cek '! DUMP_RUSAK=1 SIMPAN=1 bash "$SKRIP/backup.sh" a >/dev/null 2>&1' 'dump gagal dilaporkan'
cek '[[ -e $BASE/backup/a/lama.sql.gz && $(jumlah a "*") -le 2 && $(jumlah a "*.part") -eq 0 ]]' 'dump gagal tidak menghapus backup lama'

reset; mkdir -p "$BASE/klien/a/storage" "$BASE/klien/b/storage"; bash "$SKRIP/update.sh" --semua >/dev/null
cek 'grep -q "b php artisan up" "$LOG"' 'update semua klien sampai selesai'

reset; cek '! DUMP_RUSAK=1 bash "$SKRIP/update.sh" a b >/dev/null 2>&1' 'backup gagal membatalkan update'
cek 'grep -q "a php artisan up" "$LOG" && ! grep -q migrate "$LOG" && ! grep -q "^b " "$LOG"' 'backup gagal: nyala lagi, tanpa migrasi, klien lain tidak disentuh'

reset; cek '! MIGRASI_RUSAK=1 bash "$SKRIP/update.sh" a b >/dev/null 2>&1' 'migrasi gagal menghentikan update'
cek '! grep -q "artisan up" "$LOG" && ! grep -q "^b " "$LOG"' 'migrasi gagal: tetap mode perawatan, klien lain tidak disentuh'

reset; tiruan curl 'exit 22'
cek '! bash "$SKRIP/update.sh" a >/dev/null 2>&1' 'aplikasi tidak menjawab dianggap gagal'
cek '[[ $(tail -n 1 "$LOG") == "a php artisan down --retry=60" ]]' 'aplikasi tidak menjawab: kembali ke mode perawatan'
echo "Semua tes lolos."
