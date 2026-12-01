#!/usr/bin/env bash
# Update aplikasi klien. Pakai: update.sh nama-klien...   atau   update.sh --semua
# Berhenti di klien pertama yang gagal.
set -euo pipefail

BASE=${BASE:-/srv/bengkel}
SUMBER="$BASE/sumber"
SKRIP=$(cd "$(dirname "$0")" && pwd)

klien=("$@")
if [[ ${1:-} == --semua ]]; then
    klien=()
    for d in "$BASE"/klien/*/; do [[ -d $d ]] && klien+=("$(basename "$d")"); done
fi
[[ ${#klien[@]} -gt 0 ]] || { echo "Pakai: update.sh nama-klien... | --semua" >&2; exit 1; }
for k in "${klien[@]}"; do
    [[ -f "$BASE/klien/$k/.env" ]] || { echo "Klien tidak dikenal: $k" >&2; exit 1; }
done

# Build sekali, supaya semua klien menerima versi yang persis sama.
build() {
    git -C "$SUMBER" pull --ff-only
    (cd "$SUMBER/backend" && composer install --no-dev --optimize-autoloader --no-interaction)
    (cd "$SUMBER/frontend" && npm ci && npm run build)
    [[ -f "$SUMBER/backend/public/spa/index.html" ]]
}
build
versi=$(git -C "$SUMBER" rev-parse --short HEAD)

for k in "${klien[@]}"; do
    app="$BASE/klien/$k"
    url=$(sed -n 's/^APP_URL=//p' "$app/.env" | tail -n 1 | tr -d "\"'\r")
    echo "== $k -> $versi"

    (cd "$app" && php artisan down --retry=60)
    # Belum ada yang berubah: bila backup gagal, aplikasi dinyalakan lagi.
    if ! BASE="$BASE" bash "$SKRIP/backup.sh" "$k"; then
        (cd "$app" && php artisan up)
        echo "[$k] Update dibatalkan karena backup gagal. Aplikasi tetap versi lama." >&2
        exit 1
    fi

    # Mulai sini, kegagalan membiarkan aplikasi dalam mode perawatan agar data tidak rusak lebih jauh.
    trap 'echo "[$k] UPDATE GAGAL. Aplikasi masih mode perawatan; backup ada di $BASE/backup/$k" >&2' ERR
    rsync -a --delete --exclude=/.env --exclude=/storage/ --exclude='/bootstrap/cache/*.php' --exclude=/tests/ \
        "$SUMBER/backend/" "$app/"
    rm -f "$app"/bootstrap/cache/*.php # cache versi lama bisa membuat artisan gagal jalan
    cd "$app"
    php artisan package:discover
    php artisan migrate --force
    php artisan config:cache
    php artisan route:cache
    php artisan up
    if ! curl -fsS --max-time 20 -o /dev/null "$url/api/tampilan"; then
        php artisan down --retry=60
        false
    fi
    trap - ERR
    echo "$versi" >"$app/storage/versi"
    echo "[$k] selesai, versi $versi"
done
