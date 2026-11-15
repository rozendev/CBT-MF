#!/bin/sh
set -e

case "${1:-}" in
php-fpm|-*)
TUNING_CONF=/usr/local/etc/php-fpm.d/zzz-tuning.conf
if { [ -e "$TUNING_CONF" ] && [ ! -w "$TUNING_CONF" ]; } ||
   { [ ! -e "$TUNING_CONF" ] && [ ! -w "$(dirname "$TUNING_CONF")" ]; }; then
    echo "[entrypoint] FATAL: FPM tuning target is not writable." >&2
    exit 1
fi

# php-fpm TIDAK menerima variabel lingkungan pada direktif numerik seperti
# pm.max_children (diuji: "unable to parse value ... is not a valid number"),
# jadi konfignya dirender di sini saat container start. Dengan begitu satu
# image yang sama bisa dipakai di VPS 1 core maupun server 8 core tanpa
# rebuild.
if [ -z "$PHP_FPM_MAX_CHILDREN" ]; then
    CORES=$(nproc 2>/dev/null || echo 2)
    # 4 worker per core: request ujian didominasi tunggu Redis/MariaDB, bukan
    # hitung PHP, jadi worker melebihi jumlah core masih berguna. Lebih dari
    # itu cuma menambah rebutan CPU dan memori.
    PHP_FPM_MAX_CHILDREN=$((CORES * 4))
fi

PHP_FPM_START_SERVERS=${PHP_FPM_START_SERVERS:-$(( PHP_FPM_MAX_CHILDREN / 4 ))}
[ "$PHP_FPM_START_SERVERS" -lt 2 ] && PHP_FPM_START_SERVERS=2

cat > "$TUNING_CONF" <<CONF
[www]
pm = dynamic
pm.max_children = ${PHP_FPM_MAX_CHILDREN}
pm.start_servers = ${PHP_FPM_START_SERVERS}
pm.min_spare_servers = ${PHP_FPM_START_SERVERS}
pm.max_spare_servers = ${PHP_FPM_MAX_CHILDREN}
pm.max_requests = ${PHP_FPM_MAX_REQUESTS:-500}
CONF

echo "[entrypoint] php-fpm: max_children=${PHP_FPM_MAX_CHILDREN} start_servers=${PHP_FPM_START_SERVERS} (cores=$(nproc 2>/dev/null || echo '?'))"

cbt_init_runtime_volumes() {
    APP_DIR="${CBT_APP_DIR:-/var/www/html}"
    CFG_DIR="${CBT_CONFIG_DIR:-/var/www/cbt-config}"
    SEED_DIR="${CBT_SEED_DIR:-/opt/cbt-seed}"

    [ "$(id -u)" -eq 0 ] || return 0
    [ -d "$CFG_DIR" ] || return 0

    mkdir -p \
        "${APP_DIR}/vendor" \
        "${APP_DIR}/writable/cache" \
        "${APP_DIR}/writable/session" \
        "${APP_DIR}/writable/debugbar" \
        "${APP_DIR}/writable/uploads" \
        "${APP_DIR}/writable/logs" \
        "${APP_DIR}/writable/imports/jobs" \
        "${APP_DIR}/writable/imports/uploads" \
        "${APP_DIR}/public/uploads/kiosk" \
        "${APP_DIR}/public/uploads/questions" \
        "${APP_DIR}/public/static" \
        "${APP_DIR}/public/ui-bundle"

    if [ -d "${SEED_DIR}/writable" ] && [ ! -f "${APP_DIR}/writable/index.html" ]; then
        cp -a "${SEED_DIR}/writable/." "${APP_DIR}/writable/"
    fi
    if [ -d "${SEED_DIR}/uploads" ] && [ ! -e "${APP_DIR}/public/uploads/.gitkeep" ]; then
        cp -a "${SEED_DIR}/uploads/." "${APP_DIR}/public/uploads/"
    fi

    for dir in \
        "${APP_DIR}/vendor" \
        "${APP_DIR}/writable" \
        "${APP_DIR}/public/uploads" \
        "${APP_DIR}/public/static" \
        "${APP_DIR}/public/ui-bundle"; do
        find "$dir" \( ! -user 33 -o ! -group 33 \) -exec chown 33:33 {} +
    done
    chmod 700 \
        "${APP_DIR}/writable/imports" \
        "${APP_DIR}/writable/imports/jobs" \
        "${APP_DIR}/writable/imports/uploads"

    chown 0:33 "$CFG_DIR"
    chmod 750 "$CFG_DIR"
    if [ -f "${APP_DIR}/.env" ]; then
        tmp_env="${CFG_DIR}/.env.tmp.$$"
        cp "${APP_DIR}/.env" "$tmp_env"
        chown 0:33 "$tmp_env"
        chmod 640 "$tmp_env"
        mv "$tmp_env" "${CFG_DIR}/.env"
    elif [ -f "${CFG_DIR}/.env" ]; then
        rm -f "${CFG_DIR}/.env"
    fi
}

cbt_init_runtime_volumes
;;
esac

exec docker-php-entrypoint "$@"
