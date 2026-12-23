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
cbt_require_int() {
    _name="$1"
    _val="$2"
    _min="${3:-1}"
    case "$_val" in
        ''|*[!0-9]*)
            echo "[entrypoint] FATAL: ${_name} must be an integer (got '${_val}')." >&2
            exit 1
            ;;
        0)
            if [ "$_min" -gt 0 ]; then
                echo "[entrypoint] FATAL: ${_name} must be >= ${_min} (got '${_val}')." >&2
                exit 1
            fi
            ;;
        0*)
            echo "[entrypoint] FATAL: ${_name} must not have leading zeroes (got '${_val}')." >&2
            exit 1
            ;;
    esac
}

cbt_validate_duration() {
    _name="$1"
    _val="$2"
    case "$_val" in
        0|0s|0m|0h|0d) return 0 ;;
        [1-9]*)
            _num="$_val"
            case "$_num" in
                *[smhd]) _num="${_num%[smhd]}" ;;
            esac
            cbt_require_int "$_name" "$_num" 1
            ;;
        *)
            echo "[entrypoint] FATAL: ${_name} must be a duration like 60s or 0 (got '${_val}')." >&2
            exit 1
            ;;
    esac
}

if [ -z "${PHP_FPM_MAX_CHILDREN:-}" ]; then
    CORES=$(nproc 2>/dev/null || echo 2)
    # 4 worker per core: request ujian didominasi tunggu Redis/MariaDB, bukan
    # hitung PHP, jadi worker melebihi jumlah core masih berguna. Lebih dari
    # itu cuma menambah rebutan CPU dan memori.
    PHP_FPM_MAX_CHILDREN=$((CORES * 4))
fi
cbt_require_int PHP_FPM_MAX_CHILDREN "$PHP_FPM_MAX_CHILDREN" 1

# Pisahkan batas spare dari max_children agar worker pasca-burst dapat turun
# kembali dan tidak menahan RAM tetap di puncak.
if [ -z "${PHP_FPM_MIN_SPARE_SERVERS:-}" ]; then
    PHP_FPM_MIN_SPARE_SERVERS=$(( PHP_FPM_MAX_CHILDREN / 4 ))
    [ "$PHP_FPM_MIN_SPARE_SERVERS" -gt 4 ] && PHP_FPM_MIN_SPARE_SERVERS=4
    [ "$PHP_FPM_MIN_SPARE_SERVERS" -lt 2 ] && PHP_FPM_MIN_SPARE_SERVERS=2
else
    cbt_require_int PHP_FPM_MIN_SPARE_SERVERS "$PHP_FPM_MIN_SPARE_SERVERS" 1
fi
[ "$PHP_FPM_MIN_SPARE_SERVERS" -gt "$PHP_FPM_MAX_CHILDREN" ] && PHP_FPM_MIN_SPARE_SERVERS="$PHP_FPM_MAX_CHILDREN"

if [ -z "${PHP_FPM_MAX_SPARE_SERVERS:-}" ]; then
    PHP_FPM_MAX_SPARE_SERVERS=$(( PHP_FPM_MAX_CHILDREN / 2 ))
else
    cbt_require_int PHP_FPM_MAX_SPARE_SERVERS "$PHP_FPM_MAX_SPARE_SERVERS" 1
fi
[ "$PHP_FPM_MAX_SPARE_SERVERS" -lt "$PHP_FPM_MIN_SPARE_SERVERS" ] && PHP_FPM_MAX_SPARE_SERVERS="$PHP_FPM_MIN_SPARE_SERVERS"
[ "$PHP_FPM_MAX_SPARE_SERVERS" -gt "$PHP_FPM_MAX_CHILDREN" ] && PHP_FPM_MAX_SPARE_SERVERS="$PHP_FPM_MAX_CHILDREN"

if [ -z "${PHP_FPM_START_SERVERS:-}" ]; then
    PHP_FPM_START_SERVERS=$(( PHP_FPM_MAX_CHILDREN / 4 ))
    [ "$PHP_FPM_START_SERVERS" -lt 2 ] && PHP_FPM_START_SERVERS=2
else
    cbt_require_int PHP_FPM_START_SERVERS "$PHP_FPM_START_SERVERS" 1
fi
[ "$PHP_FPM_START_SERVERS" -lt "$PHP_FPM_MIN_SPARE_SERVERS" ] && PHP_FPM_START_SERVERS="$PHP_FPM_MIN_SPARE_SERVERS"
[ "$PHP_FPM_START_SERVERS" -gt "$PHP_FPM_MAX_SPARE_SERVERS" ] && PHP_FPM_START_SERVERS="$PHP_FPM_MAX_SPARE_SERVERS"

PHP_FPM_MAX_REQUESTS="${PHP_FPM_MAX_REQUESTS:-500}"
cbt_require_int PHP_FPM_MAX_REQUESTS "$PHP_FPM_MAX_REQUESTS" 0

cat > "$TUNING_CONF" <<CONF
[www]
pm = dynamic
pm.max_children = ${PHP_FPM_MAX_CHILDREN}
pm.start_servers = ${PHP_FPM_START_SERVERS}
pm.min_spare_servers = ${PHP_FPM_MIN_SPARE_SERVERS}
pm.max_spare_servers = ${PHP_FPM_MAX_SPARE_SERVERS}
pm.max_requests = ${PHP_FPM_MAX_REQUESTS}
CONF

if [ -n "${PHP_FPM_REQUEST_TERMINATE_TIMEOUT:-}" ]; then
    cbt_validate_duration PHP_FPM_REQUEST_TERMINATE_TIMEOUT "$PHP_FPM_REQUEST_TERMINATE_TIMEOUT"
    printf 'request_terminate_timeout = %s\n' "$PHP_FPM_REQUEST_TERMINATE_TIMEOUT" >> "$TUNING_CONF"
fi

echo "[entrypoint] php-fpm: max_children=${PHP_FPM_MAX_CHILDREN} start_servers=${PHP_FPM_START_SERVERS} min_spare=${PHP_FPM_MIN_SPARE_SERVERS} max_spare=${PHP_FPM_MAX_SPARE_SERVERS} max_requests=${PHP_FPM_MAX_REQUESTS} (cores=$(nproc 2>/dev/null || echo '?'))"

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
        "${APP_DIR}/writable/backups/exports" \
        "${APP_DIR}/writable/backups/incoming" \
        "${APP_DIR}/writable/backups/jobs" \
        "${APP_DIR}/writable/backups/rollback" \
        "${APP_DIR}/writable/backups/work" \
        "${APP_DIR}/writable/uploads/assignments" \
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
        "${APP_DIR}/writable/imports/uploads" \
        "${APP_DIR}/writable/backups" \
        "${APP_DIR}/writable/backups/exports" \
        "${APP_DIR}/writable/backups/incoming" \
        "${APP_DIR}/writable/backups/jobs" \
        "${APP_DIR}/writable/backups/rollback" \
        "${APP_DIR}/writable/backups/work" \
        "${APP_DIR}/writable/uploads/assignments"

    # Pastikan aset publik di public/uploads selalu terbaca oleh Nginx (UID 101),
    # termasuk file lama yang terlanjur dibuat mode 0600 oleh PHP-FPM (UID 33).
    find "${APP_DIR}/public/uploads" -type d ! -perm -o=rx -exec chmod a+rx {} + 2>/dev/null || true
    find "${APP_DIR}/public/uploads" -type f ! -perm -o=r -exec chmod a+r {} + 2>/dev/null || true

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
