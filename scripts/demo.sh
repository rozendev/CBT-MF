#!/usr/bin/env bash
# Pengelola instans DEMO (terpisah dari produksi).
#
#   bash scripts/demo.sh init <base_url>   tulis .env.demo, src/.env, halaman nginx
#   bash scripts/demo.sh up                build + start (reset otomatis saat start)
#   bash scripts/demo.sh reset             paksa reset data sekarang
#   bash scripts/demo.sh set-url <url>     ganti app.baseURL (mis. subdomain baru)
#   bash scripts/demo.sh status | logs | down
#
# Semua perintah memakai project compose 'cbt-mf-demo' dan berkas .env.demo,
# jadi tidak pernah menyentuh container/volume produksi (project 'cbt-mf').
set -euo pipefail

PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$PROJECT_DIR"

ENV_FILE="$PROJECT_DIR/.env.demo"
APP_ENV="$PROJECT_DIR/src/.env"
COMPOSE=(docker compose -p cbt-mf-demo -f docker-compose.yml -f docker-compose.demo.yml --env-file "$ENV_FILE")

die() { echo "Error: $*" >&2; exit 1; }
rand() { openssl rand -hex "${1:-16}"; }

validate_url() {
    [[ "$1" =~ ^https?://[A-Za-z0-9.-]+(:[0-9]+)?/?$ ]] || die "URL tidak valid: '$1' (contoh: https://demo.sekolah.sch.id/)"
}

write_app_env() {
    local base_url="$1" token="$2" db_pass="$3"
    [[ "$base_url" == */ ]] || base_url="$base_url/"
    local tmp
    tmp=$(mktemp "$APP_ENV.tmp.XXXXXX")
    cat > "$tmp" <<EOF
# Dibuat oleh scripts/demo.sh. Instans DEMO, bukan produksi.
# Penanda ini wajib: docker/demo/reset.sh menolak DROP DATABASE tanpanya.
DEMO_INSTANCE=true

app.baseURL = '$base_url'

database.default.hostname = 'mariadb'
database.default.port = 3306
database.default.database = 'cbt_demo'
database.default.username = 'cbt_demo'
database.default.password = '$db_pass'

INTRUDER_TOKEN='$token'
CORS_ALLOWED_ORIGINS='https://appassets.androidplatform.net'
KIOSK_APP_SECRET=''
INSTALLER_LOCKED=true
EOF
    # 0644 sementara: php-fpm (GID 33) harus bisa membaca. reset.sh (root) lalu
    # memasang grup 33 + mode 0640 tanpa mengganti pemilik host.
    chmod 644 "$tmp"
    mv -f "$tmp" "$APP_ENV"
}

env_get() { grep -E "^$2=" "$1" | head -1 | cut -d= -f2- | sed -e "s/^'//" -e "s/'$//"; }

do_init() {
    local base_url="${1:-}"
    [ -n "$base_url" ] || die "Pemakaian: demo.sh init <base_url>"
    validate_url "$base_url"
    command -v openssl >/dev/null || die "openssl dibutuhkan."

    if [ ! -f "$ENV_FILE" ]; then
        local db_pass redis_pass
        db_pass=$(rand 16); redis_pass=$(rand 16)
        umask 077
        cat > "$ENV_FILE" <<EOF
# Dibuat oleh scripts/demo.sh. Dibaca docker compose project cbt-mf-demo.
DEMO_PORT=8090
DEMO_RESET_HOURS=3

DB_HOST=mariadb
DB_PORT=3306
DB_DATABASE=cbt_demo
DB_USERNAME=cbt_demo
DB_PASSWORD=$db_pass
MYSQL_ROOT_PASSWORD=$(rand 16)
DB_BUFFER_POOL=128M
DB_MAX_CONNECTIONS=100

REDIS_HOST=redis
REDIS_PORT=6379
REDIS_PASSWORD=$redis_pass

PHP_FPM_MAX_CHILDREN=8
WEBSOCKET_MEMORY=192m
IMPORT_WORKER_CPUS=0.25
IMPORT_WORKER_MEMORY=192m
CF_TUNNEL_TOKEN=

CONTAINER_NGINX=cbtdemo_nginx
CONTAINER_PHP=cbtdemo_php
CONTAINER_WEBSOCKET=cbtdemo_websocket
CONTAINER_CLOUDFLARED=cbtdemo_cloudflared
CONTAINER_DB=cbtdemo_mariadb
CONTAINER_REDIS=cbtdemo_redis
EOF
        umask 022
        echo "✓ .env.demo ditulis"
    else
        echo "• .env.demo sudah ada, dipertahankan"
    fi

    local token
    token=$( [ -f "$APP_ENV" ] && env_get "$APP_ENV" INTRUDER_TOKEN || true )
    [ -n "$token" ] || token=$(rand 32)
    write_app_env "$base_url" "$token" "$(env_get "$ENV_FILE" DB_PASSWORD)"
    echo "✓ src/.env ditulis (baseURL $base_url)"

    local html="$PROJECT_DIR/.runtime/nginx/html" f
    rm -rf "$html"; mkdir -p "$html"
    cp -a docker/nginx/html/. "$html/"
    for f in "$html/errors/403.html" "$html/errors/404.html"; do
        [ -f "$f" ] && sed -i "s|var TOKEN = '[^']*';|var TOKEN = '${token}';|" "$f"
    done
    echo "✓ halaman nginx runtime dibuat"
}

require_init() { [ -f "$ENV_FILE" ] && [ -f "$APP_ENV" ] || die "Jalankan dulu: bash scripts/demo.sh init <base_url>"; }

do_set_url() {
    local url="${1:-}"; [ -n "$url" ] || die "Pemakaian: demo.sh set-url <url>"
    validate_url "$url"; require_init
    write_app_env "$url" "$(env_get "$APP_ENV" INTRUDER_TOKEN)" "$(env_get "$ENV_FILE" DB_PASSWORD)"
    echo "✓ baseURL = $url"
    # Konfigurasi dibaca ulang per request; reload php-fpm agar opcache/preload ikut segar.
    "${COMPOSE[@]}" exec -T demo-reset sh -c 'chown :33 /var/www/html/.env && chmod 640 /var/www/html/.env' || true
    "${COMPOSE[@]}" restart php websocket >/dev/null 2>&1 || true
}

case "${1:-}" in
    init)    shift; do_init "$@" ;;
    up)      require_init; "${COMPOSE[@]}" up -d --build --remove-orphans
             echo "Demo: http://<host>:$(env_get "$ENV_FILE" DEMO_PORT) — reset awal berjalan, pantau: bash scripts/demo.sh logs demo-reset" ;;
    down)    "${COMPOSE[@]}" down ;;
    reset)   require_init; "${COMPOSE[@]}" exec demo-reset sh /demo/reset.sh ;;
    set-url) shift; do_set_url "$@" ;;
    status)  "${COMPOSE[@]}" ps ;;
    logs)    shift; "${COMPOSE[@]}" logs -f --tail=100 "$@" ;;
    *)       sed -n '2,10p' "$0"; exit 1 ;;
esac
