#!/usr/bin/env bash
# Backup database klien. Pakai: backup.sh [nama-klien...]   (tanpa nama = semua klien)
set -euo pipefail
umask 077

BASE=${BASE:-/srv/bengkel}
SIMPAN=${SIMPAN:-14}              # jumlah backup terbaru yang disimpan per klien
BACKUP_REMOTE=${BACKUP_REMOTE:-}  # tujuan rclone di luar server, mis. "drive:bengkel-backup"

# Nilai satu kunci dari .env (tanpa mengeksekusi isinya).
env_val() {
    local v
    v=$(sed -n "s/^$2=//p" "$1" | tail -n 1)
    v=${v%$'\r'}
    if [[ $v == \"*\" || $v == \'*\' ]]; then v=${v:1:${#v}-2}; fi
    printf '%s' "$v"
}

backup() {
    local klien=$1 env="$BASE/klien/$1/.env" dir="$BASE/backup/$1" db host port file
    [[ -f $env ]] || { echo "[$klien] .env tidak ditemukan: $env" >&2; return 1; }
    db=$(env_val "$env" DB_DATABASE)
    [[ -n $db ]] || { echo "[$klien] DB_DATABASE kosong" >&2; return 1; }
    host=$(env_val "$env" DB_HOST)
    port=$(env_val "$env" DB_PORT)
    mkdir -p "$dir"
    file="$dir/$db-$(date +%Y%m%d-%H%M%S).sql.gz"

    # Ditulis ke .part dulu: backup yang gagal di tengah tidak boleh terlihat seperti backup utuh.
    if ! MYSQL_PWD=$(env_val "$env" DB_PASSWORD) mysqldump --single-transaction --no-tablespaces --routines \
        -h "${host:-127.0.0.1}" -P "${port:-3306}" -u "$(env_val "$env" DB_USERNAME)" "$db" | gzip >"$file.part" \
        || ! gzip -dc "$file.part" | tail -n 1 | grep -q 'Dump completed'; then
        rm -f "$file.part"
        echo "[$klien] BACKUP GAGAL" >&2
        return 1
    fi
    mv "$file.part" "$file"
    echo "[$klien] backup: $file"

    # Hapus yang lama hanya setelah backup baru berhasil.
    ls -1 "$dir"/*.sql.gz | sort -r | tail -n +"$((SIMPAN + 1))" | while IFS= read -r lama; do rm -f -- "$lama"; done

    if [[ -n $BACKUP_REMOTE ]]; then
        rclone copy "$file" "$BACKUP_REMOTE/$klien" || { echo "[$klien] SALIN KE LUAR SERVER GAGAL" >&2; return 1; }
    fi
}

klien=("$@")
if [[ ${#klien[@]} -eq 0 ]]; then
    for d in "$BASE"/klien/*/; do [[ -d $d ]] && klien+=("$(basename "$d")"); done
fi
[[ ${#klien[@]} -gt 0 ]] || { echo "Tidak ada klien di $BASE/klien" >&2; exit 1; }

# Satu klien gagal tidak menghentikan backup klien lain, tapi hasil akhirnya tetap gagal.
gagal=0
for k in "${klien[@]}"; do backup "$k" || gagal=1; done
exit $gagal
