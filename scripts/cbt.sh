#!/bin/bash
# ============================================================
# CBT-MF CLI Helper
# Satu perintah ditulis sekali di senarai CMD; menu dan CLI
# sama-sama dirender dari sana.
# ============================================================

set -euo pipefail

CYAN='\033[0;36m'; GREEN='\033[0;32m'; YELLOW='\033[0;33m'
RED='\033[0;31m'; BLUE='\033[0;34m'; MAGENTA='\033[0;35m'
WHITE='\033[0;37m'; DIM='\033[2m'; BOLD='\033[1m'; NC='\033[0m'

# Output non-interaktif (redirect, cron, CI) harus tetap bersih dan mudah
# diparsing. NO_COLOR mengikuti konvensi https://no-color.org/.
# warn/die menulis ke stderr sementara info/ok ke stdout, jadi cukup SATU
# aliran yang bukan tty untuk mematikan semua warna; begitu ANSI tidak
# pernah bocor ke berkas log di salah satu aliran. Trade-off: menyalurkan
# stdout ke less/pager membuat warna di stderr ikut hilang.
if [ ! -t 1 ] || [ ! -t 2 ] || [ -n "${NO_COLOR:-}" ]; then
    CYAN=''; GREEN=''; YELLOW=''; RED=''; BLUE=''; MAGENTA=''
    WHITE=''; DIM=''; BOLD=''; NC=''
fi

# die() sering dipanggil dari dalam $( ), dan 'exit' di sana hanya
# mematikan subshell-nya: skrip induk jalan terus dengan nilai kosong.
# Sinyal ke $$ (PID skrip, tetap sama di dalam subshell) yang membuat
# induknya benar-benar berhenti; trap-nya menjaga agar berhenti rapi
# dengan status 1, bukan 143 plus "Terminated".
#
# Batasan bash yang jujur: TERM yang tiba ketika sebuah perintah foreground
# (mis. 'docker compose up') sedang berjalan baru dieksekusi SETELAH perintah
# itu selesai — bash tidak menyela anak yang sedang jalan. Trap ini menjamin
# status keluar rapi, bukan interupsi seketika.
trap 'exit 1' TERM
die() {
    printf '%b\n' "${RED}Error: $*${NC}" >&2
    kill -TERM $$ 2>/dev/null
    exit 1
}
warn() { printf '%b\n' "${YELLOW}$*${NC}" >&2; }
info() { printf '%b\n' "${CYAN}$*${NC}"; }
ok()   { printf '%b\n' "${GREEN}$*${NC}"; }

# Resolusi $0 termasuk bila skrip dipanggil lewat symlink (mis. tautan di
# /usr/local/bin). 'readlink -f' dipakai bila tersedia; tanpa itu (mis.
# readlink bawaan macOS) jatuh ke loop cd -P + readlink per-tautan.
# Catatan: hasilnya selalu jalur fisik (pwd -P), bukan jalur logis.
resolve_script_dir() {
    local source="$0" target dir
    if target=$(readlink -f "$source" 2>/dev/null) && [ -n "$target" ]; then
        printf '%s\n' "$(cd "$(dirname "$target")" && pwd)"
        return 0
    fi
    while [ -L "$source" ]; do
        dir=$(cd -P "$(dirname "$source")" && pwd)
        target=$(readlink "$source") || return 1
        case "$target" in
            /*) source="$target" ;;
            *)  source="$dir/$target" ;;
        esac
    done
    printf '%s\n' "$(cd -P "$(dirname "$source")" && pwd)"
}
SCRIPT_DIR="$(resolve_script_dir)" || SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
PROJECT_DIR="$(dirname "$SCRIPT_DIR")"

# Android is a native developer command: do not read server .env or require root.
case "${1:-}" in
    android|build-app)
        # Tanpa cek ini, 'exec bash' pada berkas yang hilang baru error
        # setelah skrip asli ditimpa; cek dulu supaya pesannya ramah.
        [ -f "$SCRIPT_DIR/cbt-android.sh" ] \
            || die "Skrip '$SCRIPT_DIR/cbt-android.sh' tidak ditemukan.
Perintah 'android'/'build-app' memerlukannya; pastikan repositori lengkap."
        ;;
esac
case "${1:-}" in
    android)   shift; exec bash "$SCRIPT_DIR/cbt-android.sh" "$@" ;;
    build-app) shift; exec bash "$SCRIPT_DIR/cbt-android.sh" build "$@" ;;
esac

# Deteksi runtime container (Docker rootful/rootless atau Podman rootful/rootless)
# dan provider compose secara malas agar perintah offline (help/android) tetap instan.
CONTAINER_CLI=""
declare -a COMPOSE_ARR=()

detect_container_runtime() {
    [ -n "$CONTAINER_CLI" ] && return 0
    if [ -n "${CBT_CONTAINER_CLI:-}" ]; then
        CONTAINER_CLI="$CBT_CONTAINER_CLI"
    elif command -v docker >/dev/null 2>&1; then
        if ! command -v podman >/dev/null 2>&1 || docker info >/dev/null 2>&1; then
            CONTAINER_CLI="docker"
        elif podman info >/dev/null 2>&1; then
            CONTAINER_CLI="podman"
        else
            CONTAINER_CLI="docker"
        fi
    elif command -v podman >/dev/null 2>&1; then
        CONTAINER_CLI="podman"
    else
        CONTAINER_CLI="docker"
    fi
}

# Cek daemon ringan untuk pemanggil yang memang akan menjalankan kontainer.
# Sengaja fungsi terpisah, bukan bagian dari detect_container_runtime: beberapa
# pemanggil (mis. config show, cbt_check_env_sync_drift) hanya menampilkan
# status dan harus tetap jalan meski daemon mati.
container_daemon_ok() {
    case "$CONTAINER_CLI" in
        docker) docker info >/dev/null 2>&1 ;;
        podman) podman info >/dev/null 2>&1 ;;
        *)      return 1 ;;
    esac
}

podman_socket_path() {
    local user_sock="${XDG_RUNTIME_DIR:-/run/user/${UID}}/podman/podman.sock"
    if [ -S "$user_sock" ] && [ -r "$user_sock" ] && [ -w "$user_sock" ]; then
        printf '%s\n' "$user_sock"
    elif [ -S "/run/podman/podman.sock" ] && [ -r "/run/podman/podman.sock" ] && [ -w "/run/podman/podman.sock" ]; then
        printf '%s\n' "/run/podman/podman.sock"
    fi
}

detect_compose_cmd() {
    [ "${#COMPOSE_ARR[@]}" -gt 0 ] && return 0
    # CBT_COMPOSE_CMD boleh berisi multi-kata (mis. 'podman compose'), tapi
    # nilai kosong atau berisi spasi saja menghasilkan COMPOSE_ARR=() dan
    # "${COMPOSE_ARR[0]}" melempar "unbound variable" pada pemanggil.
    # Pola *[![:space:]]* = minimal satu karakter non-spasi.
    case "${CBT_COMPOSE_CMD:-}" in
        *[![:space:]]*)
            read -r -a COMPOSE_ARR <<< "$CBT_COMPOSE_CMD"
            return 0
            ;;
    esac
    detect_container_runtime
    if [ "$CONTAINER_CLI" = "podman" ]; then
        if podman compose version >/dev/null 2>&1; then
            COMPOSE_ARR=(podman compose)
        elif command -v docker-compose >/dev/null 2>&1 && { [ -n "${DOCKER_HOST:-}" ] || [ -n "$(podman_socket_path)" ]; }; then
            COMPOSE_ARR=(docker-compose)
        elif command -v podman-compose >/dev/null 2>&1; then
            COMPOSE_ARR=(podman-compose)
        else
            return 1
        fi
    else
        if docker compose version >/dev/null 2>&1; then
            COMPOSE_ARR=(docker compose)
        elif command -v docker-compose >/dev/null 2>&1; then
            COMPOSE_ARR=(docker-compose)
        else
            return 1
        fi
    fi
}

require_compose_provider() {
    detect_container_runtime
    command -v "$CONTAINER_CLI" >/dev/null 2>&1 \
        || die "Runtime container ('$CONTAINER_CLI') tidak ditemukan. Pasang Docker atau Podman terlebih dahulu."
    container_daemon_ok \
        || die "Daemon $CONTAINER_CLI tidak terjangkau untuk user saat ini (cek service docker, grup 'docker', rootless socket, atau gunakan Podman)."
    if ! detect_compose_cmd || ! command -v "${COMPOSE_ARR[0]}" >/dev/null 2>&1; then
        if [ "$CONTAINER_CLI" = "podman" ]; then
            die "Provider Compose untuk Podman belum terpasang ('docker-compose' maupun 'podman-compose' tidak ditemukan).
Disarankan memakai docker-compose v2 lewat socket Podman (menghindari bug dependency graph pada podman-compose):
  systemctl --user enable --now podman.socket
  # lalu pasang binary docker-compose v2 di PATH
Atau sebagai alternatif, pasang podman-compose:
  sudo apt-get update && sudo apt-get install -y podman-compose
Lalu jalankan ulang perintah ini."
        else
            die "Docker Compose belum terpasang ('docker compose' v2 maupun 'docker-compose' tidak ditemukan).
Pasang 'docker-compose-plugin' / 'docker-compose-v2', lalu jalankan ulang perintah ini."
        fi
    fi
}

require_container_and_compose() {
    require_compose_provider
    if [ "$CONTAINER_CLI" = "podman" ]; then
        podman info >/dev/null 2>&1 \
            || die "Podman terpasang, tetapi gagal dijalankan untuk user saat ini (cek 'podman info' dan /etc/subuid)."
    else
        docker info >/dev/null 2>&1 \
            || die "Daemon Docker tidak terjangkau untuk user saat ini (cek service docker, grup 'docker', rootless socket, atau gunakan Podman)."
    fi
}

cbt_ctl() {
    detect_container_runtime
    command -v "$CONTAINER_CLI" >/dev/null 2>&1 \
        || die "Runtime container '$CONTAINER_CLI' tidak ditemukan. Pasang Docker atau Podman terlebih dahulu."
    "$CONTAINER_CLI" "$@"
}

cf_tunnel_is_active() {
    local token paused
    token="${CF_TUNNEL_TOKEN:-}"
    if [ -z "$token" ] && [ -f "$PROJECT_DIR/.env" ]; then
        token=$(env_get "$PROJECT_DIR/.env" CF_TUNNEL_TOKEN)
    fi
    [ -n "$token" ] || return 1
    paused="${CF_TUNNEL_PAUSED:-}"
    if [ -z "$paused" ] && [ -f "$PROJECT_DIR/.env" ]; then
        paused=$(env_get "$PROJECT_DIR/.env" CF_TUNNEL_PAUSED)
    fi
    case "$paused" in
        true|TRUE|1|yes|YES) return 1 ;;
    esac
    return 0
}

compose_project_name() {
    local proj="${COMPOSE_PROJECT_NAME:-}"
    if [ -z "$proj" ] && [ -f "$PROJECT_DIR/.env" ]; then
        proj=$(env_get "$PROJECT_DIR/.env" COMPOSE_PROJECT_NAME)
    fi
    if [ -n "$proj" ]; then
        printf '%s' "$proj"
        return 0
    fi
    # Kompatibilitas upgrade: .env lama pra-multi-instance tetap memakai 'cbt-mf'
    # agar 8 named volume produksi lama tidak terputus saat pembaruan.
    if [ -f "$PROJECT_DIR/.env" ]; then
        printf '%s' "cbt-mf"
    fi
}

cbt_compose() {
    require_compose_provider
    local proj host_port_file="$PROJECT_DIR/docker-compose.host-port.yml"
    local -a compose_flags=()
    proj=$(compose_project_name)
    if [ -n "$proj" ]; then
        compose_flags+=(-p "$proj")
    fi
    compose_flags+=(-f "$PROJECT_DIR/docker-compose.yml")
    if ! cf_tunnel_is_active && [ -f "$host_port_file" ]; then
        compose_flags+=(-f "$host_port_file")
        if [ -z "${APP_PORT:-}" ]; then
            local env_port=""
            [ -f "$PROJECT_DIR/.env" ] && env_port=$(env_get "$PROJECT_DIR/.env" APP_PORT)
            export APP_PORT="${env_port:-8080}"
        fi
    fi
    if [ "$CONTAINER_CLI" = "podman" ] && [ "${COMPOSE_ARR[0]}" = "docker-compose" ] && [ -z "${DOCKER_HOST:-}" ]; then
        local sock
        sock=$(podman_socket_path)
        if [ -n "$sock" ]; then
            DOCKER_HOST="unix://$sock" "${COMPOSE_ARR[@]}" "${compose_flags[@]}" "$@"
            return $?
        fi
    fi
    "${COMPOSE_ARR[@]}" "${compose_flags[@]}" "$@"
}

ensure_host_mountpoints() {
    # 'mkdir -p' bisa gagal karena izin atau berkas non-direktori dengan nama
    # sama; tanpa penanganan ini compose up melaporkan error bind-mount yang
    # jauh lebih sulit dilacak.
    mkdir -p \
        "$PROJECT_DIR/src/vendor" \
        "$PROJECT_DIR/src/public/static" \
        "$PROJECT_DIR/src/public/ui-bundle" \
        "$PROJECT_DIR/.runtime/nginx/html" \
        "$PROJECT_DIR/docker/mariadb/init" \
        || die "Gagal membuat direktori mount-point di bawah $PROJECT_DIR (cek izin tulis / kepemilikan user)."
}

cbt_sync_app_env() {
    local c
    c=$(php_container 2>/dev/null || true)
    container_is_running "$c" || return 1
    if [ -f "$PROJECT_DIR/src/.env" ]; then
        sed -E 's/^[[:space:]]*INSTALLER_LOCKED[[:space:]]*=[[:space:]]*(['\''"]?)([Tt][Rr][Uu][Ee]|1)(['\''"]?)[[:space:]]*(#.*)?$/INSTALLER_LOCKED=true/' "$PROJECT_DIR/src/.env" \
            | cbt_ctl exec -i "$c" sh -c 'umask 077 && cat > /var/www/cbt-config/.env.tmp && chown 0:33 /var/www/cbt-config/.env.tmp && chmod 640 /var/www/cbt-config/.env.tmp && mv -f /var/www/cbt-config/.env.tmp /var/www/cbt-config/.env'
        cbt_ctl exec --user 33:33 "$c" test -r /var/www/cbt-config/.env
    else
        cbt_ctl exec "$c" rm -f /var/www/cbt-config/.env
    fi
}

cbt_stream_dir_to_volume() {
    local c="$1" src="$2" dst="$3" extra_flags="${4:-}"
    [ -d "$src" ] || return 0
    tar -C "$src" -cf - . \
        | cbt_ctl exec -i "$c" sh -c "tar -C '$dst' ${extra_flags} -xf - && find '$dst' \\( ! -user 33 -o ! -group 33 \\) -exec chown 33:33 {} +"
}

cbt_migrate_legacy_bindmounts() {
    local c dir has_legacy=0
    c=$(php_container 2>/dev/null || true)
    container_is_running "$c" || return 0

    if [ -f "$PROJECT_DIR/src/vendor/autoload.php" ] \
        && ! cbt_ctl exec "$c" test -f /var/www/html/vendor/autoload.php 2>/dev/null; then
        info "Memigrasi dependensi host (src/vendor) ke volume vendor_data..."
        cbt_stream_dir_to_volume "$c" "$PROJECT_DIR/src/vendor" "/var/www/html/vendor" \
            || warn "Migrasi src/vendor gagal; jalankan 'composer install' bila perlu."
    fi

    if [ -f "$PROJECT_DIR/src/public/ui-bundle/manifest.json" ] \
        && ! cbt_ctl exec "$c" test -f /var/www/html/public/ui-bundle/manifest.json 2>/dev/null; then
        info "Memigrasi UI bundle host (src/public/ui-bundle) ke volume ui_bundle_data..."
        cbt_stream_dir_to_volume "$c" "$PROJECT_DIR/src/public/ui-bundle" "/var/www/html/public/ui-bundle" \
            || warn "Migrasi src/public/ui-bundle gagal; jalankan './scripts/cbt.sh bundle build' bila perlu."
    fi

    if [ -d "$PROJECT_DIR/src/public/static" ] \
        && [ -n "$(find "$PROJECT_DIR/src/public/static" -mindepth 1 -maxdepth 1 -print -quit 2>/dev/null)" ] \
        && ! cbt_ctl exec "$c" sh -c 'ls -A /var/www/html/public/static | grep -q .' 2>/dev/null; then
        info "Memigrasi halaman statis host (src/public/static) ke volume static_data..."
        cbt_stream_dir_to_volume "$c" "$PROJECT_DIR/src/public/static" "/var/www/html/public/static" \
            || warn "Migrasi src/public/static gagal."
    fi

    if ! cbt_ctl exec "$c" test -f /var/www/html/writable/.cbt-host-migrated 2>/dev/null; then
        for dir in "$PROJECT_DIR/src/public/uploads/questions" "$PROJECT_DIR/src/public/uploads/kiosk" "$PROJECT_DIR/src/writable/logs" "$PROJECT_DIR/src/writable/imports/jobs"; do
            if [ -d "$dir" ] && [ -n "$(find "$dir" -mindepth 1 ! -name '.gitkeep' ! -name 'index.html' -print -quit 2>/dev/null)" ]; then
                has_legacy=1
                break
            fi
        done
        if [ "$has_legacy" = "1" ]; then
            info "Memigrasi data unggahan & writable host lama ke named volumes..."
            if [ -d "$PROJECT_DIR/src/public/uploads" ]; then
                cbt_stream_dir_to_volume "$c" "$PROJECT_DIR/src/public/uploads" "/var/www/html/public/uploads" "--skip-old-files" \
                    || warn "Sebagian src/public/uploads gagal dimigrasi; lihat Troubleshooting.md untuk salin manual."
            fi
            if [ -d "$PROJECT_DIR/src/writable" ]; then
                cbt_stream_dir_to_volume "$c" "$PROJECT_DIR/src/writable" "/var/www/html/writable" "--skip-old-files" \
                    || warn "Sebagian src/writable gagal dimigrasi (mis. izin 0700 dari instalasi sudo lama); lihat Troubleshooting.md."
                cbt_ctl exec "$c" chmod 700 /var/www/html/writable/imports /var/www/html/writable/imports/jobs /var/www/html/writable/imports/uploads 2>/dev/null || true
            fi
        fi
        cbt_ctl exec --user 33:33 "$c" touch /var/www/html/writable/.cbt-host-migrated 2>/dev/null || true
    fi
}

# Pembaca .env yang tidak mengeksekusi isinya. 'source' akan menjalankan
# backtick di dalam .env sebagai perintah; ini hanya membaca pasangan
# key=value, melepas kutip pembungkus, dan melewati kunci yang bukan
# identifier shell (mis. 'app.baseURL' di src/.env).
#
# Batasan parser (disengaja, jangan anggap ini bug):
#   * Parser ini FLAT per baris. Nilai multi-baris (kutip yang dibuka dan
#     ditutup di baris berbeda) terpotong di baris pertama; sisa barisnya
#     dibuang. .env proyek ini tidak memakai nilai multi-baris.
#   * Komentar inline ('KEY=value # catatan') ikut menjadi bagian nilai
#     kecuali kuncinya dikutip. Kunci .env proyek ini tanpa kutip, jadi
#     tulis komentar di baris tersendiri.
#   * Kunci duplikat: yang TERAKHIR menang (semantik sama dengan
#     docker-compose), tanpa peringatan. Perilaku ini dijaga agar cocok
#     dengan cara docker-compose membaca berkas yang sama.
load_env() {
    local file="$1" line key value
    [ -f "$file" ] || return 1
    while IFS= read -r line || [ -n "$line" ]; do
        case "$line" in ''|'#'*) continue ;; esac
        case "$line" in *=*) ;; *) continue ;; esac
        key=${line%%=*}
        value=${line#*=}
        key=$(printf '%s' "$key" | tr -d '[:space:]')
        value=$(printf '%s' "$value" | sed 's/^[[:space:]]*//; s/[[:space:]]*$//')
        case "$key" in
            ''|*[!A-Za-z0-9_]*) continue ;;
        esac
        case "$value" in
            \"*\") value=${value#\"}; value=${value%\"} ;;
            \'*\') value=${value#\'}; value=${value%\'} ;;
        esac
        export "$key=$value"
    done < "$file"
    return 0
}

# Membaca satu kunci dari berkas env tanpa mengekspornya ke shell. Dipakai
# installer untuk membawa maju nilai yang TIDAK ditanyakan saat instalasi
# (setelan kapasitas dari 'tune set', token, rahasia opsional). Tanpa ini,
# penulisan berkas secara utuh akan menghapusnya diam-diam setiap kali
# installer dijalankan ulang.
env_get() {
    local file="$1" key="$2" line lhs value
    [ -f "$file" ] || return 0
    while IFS= read -r line || [ -n "$line" ]; do
        case "$line" in *=*) ;; *) continue ;; esac
        lhs=${line%%=*}
        lhs=$(printf '%s' "$lhs" | tr -d '[:space:]')
        [ "$lhs" = "$key" ] || continue

        value=${line#*=}
        value=$(printf '%s' "$value" | sed 's/^[[:space:]]*//; s/[[:space:]]*$//')
        case "$value" in
            \"*\") value=${value#\"}; value=${value%\"} ;;
            \'*\') value=${value#\'}; value=${value%\'} ;;
        esac
        printf '%s' "$value"
        return 0
    done < "$file"
    return 0
}

# Tidak ada default environment: jangan pernah memuat nilai contoh dari .env.example.
# Perintah 'install' dan 'help' tetap berjalan pada klon segar tanpa .env.
if ! load_env "$PROJECT_DIR/.env"; then
    case "${1:-}" in
        install|help|-h|--help|'') ;;
        *)
            warn "Peringatan: .env tidak ditemukan di $PROJECT_DIR (tidak ada konfigurasi default)."
            warn "Jalankan installer terlebih dahulu:  ./install.sh  (atau ./scripts/cbt.sh install)"
            ;;
    esac
fi

# Resolusi container sengaja MALAS. Kalau ini gagal-keras saat berkas
# dimuat, 'install' ikut terkunci justru pada saat paling dibutuhkan.
need_env() {
    local name="$1" value="${!1:-}"
    [ -n "$value" ] || die "$name belum ada di .env.
Jalankan installer dulu:  ./scripts/cbt.sh install"
    printf '%s' "$value"
}

php_container()   { need_env CONTAINER_PHP; }
db_container()    { need_env CONTAINER_DB; }
redis_container() { need_env CONTAINER_REDIS; }

container_is_running() {
    local name="$1" names
    [ -n "$name" ] || return 1
    detect_container_runtime
    command -v "$CONTAINER_CLI" >/dev/null 2>&1 || return 1
    names=$("$CONTAINER_CLI" ps --format '{{.Names}}' 2>/dev/null) || return 1
    printf '%s\n' "$names" | grep -Fqx -- "$name"
}

require_container() {
    local name="$1"
    detect_container_runtime
    command -v "$CONTAINER_CLI" >/dev/null 2>&1 \
        || die "Runtime container '$CONTAINER_CLI' tidak ditemukan. Pasang Docker atau Podman terlebih dahulu."
    container_daemon_ok \
        || die "Daemon $CONTAINER_CLI tidak terjangkau untuk user saat ini (cek service docker, grup 'docker', rootless socket, atau gunakan Podman)."
    container_is_running "$name" \
        || die "Container '$name' tidak berjalan.
Nyalakan dulu:  ./scripts/cbt.sh docker up"
}

# --- Helper Functions ---
print_rule() {
    printf '%b\n' "${DIM}  ────────────────────────────────────────────────────────────────────${NC}"
}

print_header() {
    if [ -t 1 ] && command -v clear >/dev/null 2>&1; then
        clear
    fi

    local setup_state setup_color
    if [ -f "$PROJECT_DIR/.env" ] && [ -f "$PROJECT_DIR/src/.env" ]; then
        setup_state="SIAP DIGUNAKAN"
        setup_color="$GREEN"
    else
        setup_state="BELUM DIKONFIGURASI"
        setup_color="$YELLOW"
    fi

    printf '%b\n' "${CYAN}  ╭────────────────────────────────────────────────────────────────────╮${NC}"
    printf '  %b│%b  %bCBT–MF CONTROL CENTER%b%*s%b│%b\n' \
        "$CYAN" "$NC" "$BOLD" "$NC" 45 "" "$CYAN" "$NC"
    printf '  %b│%b  %bKelola layanan, data, keamanan, dan konfigurasi deployment%b%*s%b│%b\n' \
        "$CYAN" "$NC" "$DIM" "$NC" 8 "" "$CYAN" "$NC"
    printf '%b\n' "${CYAN}  ╰────────────────────────────────────────────────────────────────────╯${NC}"
    printf '  Status  %b● %s%b    Project  %b%s%b\n' \
        "$setup_color" "$setup_state" "$NC" "$DIM" "$(basename "$PROJECT_DIR")" "$NC"
}

pause() {
    echo ""
    read -r -p "Tekan [Enter] untuk kembali..."
}

menu_group_label() {
    case "$1" in
        docker)  printf 'Docker & Layanan' ;;
        config)  printf 'Konfigurasi' ;;
        app)     printf 'Aplikasi' ;;
        db)      printf 'Database' ;;
        redis)   printf 'Redis' ;;
        bundle)  printf 'Bundle Kiosk' ;;
        android) printf 'Build Android' ;;
        data)    printf 'Pemeliharaan Data' ;;
        migrate) printf 'Migrasi' ;;
        tune)    printf 'Performa' ;;
        *)       printf '%s' "$1" ;;
    esac
}

menu_group_hint() {
    case "$1" in
        docker)  printf 'Kontrol container dan pantau kesehatan layanan' ;;
        config)  printf 'Ubah deployment tanpa menjalankan ulang installer' ;;
        app)     printf 'Akses shell, PHP, dan Composer di container' ;;
        db)      printf 'Operasi database, ekspor, impor, dan akun admin' ;;
        redis)   printf 'Kelola cache dan sesi aplikasi' ;;
        bundle)  printf 'Bangun dan periksa bundle UI kiosk' ;;
        android) printf 'Nama/icon sendiri, dependensi, dan APK rilis bertanda tangan' ;;
        data)    printf 'Rawat data ujian dan cache aplikasi' ;;
        migrate) printf 'Kelola skema database CodeIgniter' ;;
        tune)    printf 'Sesuaikan kapasitas PHP-FPM dan MariaDB' ;;
        *)       printf 'Perintah operasional CBT-MF' ;;
    esac
}

# ── Senarai perintah ────────────────────────────────────────
# Format: grup|nama|fungsi|bahaya|deskripsi
# grup kosong = perintah tingkat atas (tanpa subperintah).
# bahaya=1 memaksa ketik ulang nama perintah sebelum jalan.
declare -a CMD=()
reg() { CMD+=("$1|$2|$3|$4|$5"); }

reg docker  up          do_docker_up        0 "Nyalakan semua layanan"
reg docker  down        do_docker_down      0 "Matikan semua layanan"
reg docker  restart     do_docker_restart   0 "Nyalakan ulang semua layanan"
reg docker  logs        do_docker_logs      0 "Ikuti log semua layanan"
reg docker  status      do_docker_status    0 "Status container"

reg config  show        do_config_show       0 "Ringkasan konfigurasi aktif"
reg config  cloudflare  do_config_cloudflare 0 "Atur atau nonaktifkan Cloudflare Tunnel"
reg config  base-url    do_config_base_url   0 "Ubah URL publik aplikasi"
reg config  cors        do_config_cors       0 "Atur origin tambahan yang diizinkan"
reg config  kiosk-secret do_config_kiosk_secret 0 "Atur atau matikan KIOSK_APP_SECRET (rollout APK)"
reg config  sync        do_config_sync       0 "Sinkronkan src/.env ke volume container"

reg app     shell       do_app_shell        0 "Buka bash di container PHP"
reg app     php         do_app_php          0 "Jalankan perintah php di container"
reg app     composer    do_app_composer     0 "Jalankan composer di container"

reg db      shell       do_db_shell         0 "Buka MariaDB sebagai user aplikasi"
reg db      root        do_db_root          0 "Buka MariaDB sebagai root"
reg db      export      do_db_export        0 "Ekspor database ke berkas .sql"
reg db      import      do_db_import        1 "Impor berkas .sql (menimpa data)"
reg db      reset-password do_db_reset_pw   0 "Setel ulang password admin"
reg db      unban-admin do_db_unban_admin   0 "Buka ban atau kunci akun admin"
reg db      rename-admin do_db_rename_admin 0 "Ubah username superadmin default (hanya admin utama)"

reg redis   shell       do_redis_shell      0 "Buka redis-cli"
reg redis   flush       do_redis_flush      1 "Hapus seluruh isi Redis"

reg bundle  build       do_bundle_build     0 "Bangun ulang bundle UI kiosk"
reg bundle  status      do_bundle_status    0 "Bandingkan versi bundle lokal, server, dan zip publik"

reg android doctor      do_android_doctor   0 "Periksa dependensi build Android"
reg android setup       do_android_setup    0 "Pasang dependensi build yang kurang"
reg android build       do_android_build    0 "Bangun APK dengan nama dan icon sendiri"

reg data    images      do_data_images      0 "Keluarkan gambar base64 dari teks soal"
reg data    optimize    do_data_optimize    1 "OPTIMIZE TABLE (mengunci tabel)"
reg data    cache-clear do_data_cache_clear 0 "Bersihkan cache aplikasi"
reg data    finalize    do_data_finalize    0 "Tutup attempt yang lewat batas waktu"
reg data    prune-kiosk do_data_prune_kiosk 0 "Bersihkan kunci kiosk_live basi"

reg migrate up          do_migrate_up       0 "Jalankan migrasi yang belum diterapkan"
reg migrate status      do_migrate_status   0 "Daftar migrasi dan statusnya"
reg migrate rollback    do_migrate_rollback 1 "Mundurkan batch migrasi terakhir"

reg tune    show        do_tune_show        0 "Tampilkan setelan kapasitas yang berlaku"
reg tune    set         do_tune_set         0 "Setel parameter kapasitas PHP-FPM atau MariaDB"

reg ""      build-app   do_android_build    0 "Build App Android — nama/icon sendiri, APK rilis"
reg ""      backup      run_backup          0 "Backup database dan Redis"
reg ""      log-rotate  run_log_rotate      0 "Rotasi log aplikasi"
reg ""      reset-install run_reset         1 "Reset instalasi (hapus semua data)"
reg ""      test-k6     do_test_k6          0 "Uji beban k6"
reg ""      install     run_install         0 "Installer cepat/otomatis (--auto, --custom, --help)"
reg ""      help        do_help             0 "Tampilkan bantuan"

find_cmd() {
    local entry g n fn danger desc
    for entry in "${CMD[@]}"; do
        IFS='|' read -r g n fn danger desc <<< "$entry"
        if [ "$g" = "$1" ] && [ "$n" = "$2" ]; then
            printf '%s|%s' "$fn" "$danger"
            return 0
        fi
    done
    return 1
}

groups() {
    local entry g rest
    for entry in "${CMD[@]}"; do
        g=${entry%%|*}
        [ -n "$g" ] && printf '%s\n' "$g"
    done | awk '!seen[$0]++'
    # Entry grup kosong terakhir membuat pipeline berstatus 1 di bawah
    # 'set -o pipefail'; normalkan agar pemanggil mendatang di bawah 'set -e'
    # tidak mati tanpa pesan.
    return 0
}

confirm_typed() {
    local label="$1" answer
    printf '%b\n' "${RED}${BOLD}BAHAYA:${NC} ${RED}perintah ini merusak data.${NC}"
    printf 'Ketik ulang persis "%s" untuk melanjutkan: ' "$label"
    read -r answer
    [ "$answer" = "$label" ]
}

run_entry() {
    local fn="$1" danger="$2" label="$3"; shift 3
    if [ "$danger" = "1" ]; then
        confirm_typed "$label" || { warn "Dibatalkan."; return 0; }
    fi
    "$fn" "$@"
}

# --- Command Functions ---

do_android_doctor() { bash "$SCRIPT_DIR/cbt-android.sh" doctor "$@"; }
do_android_setup() { bash "$SCRIPT_DIR/cbt-android.sh" setup "$@"; }
do_android_build() {
    if [ -z "${KIOSK_APP_SECRET:-}" ] && [ -r "$PROJECT_DIR/src/.env" ]; then
        local env_secret
        env_secret=$(env_get "$PROJECT_DIR/src/.env" KIOSK_APP_SECRET 2>/dev/null || true)
        [ -z "$env_secret" ] || export KIOSK_APP_SECRET="$env_secret"
    fi
    bash "$SCRIPT_DIR/cbt-android.sh" build "$@"
}

# 1. Docker
# Compose tetap mendefinisikan cloudflared agar instalasi lama kompatibel.
# Sesudah up/restart, tunnel tanpa token segera dihentikan supaya tidak masuk
# restart-loop dan memenuhi kontrak README: aktif hanya ketika token diisi.
ensure_cloudflare_state() {
    local container
    if cf_tunnel_is_active; then
        return 0
    fi
    container="${CONTAINER_CLOUDFLARED:-}"
    [ -n "$container" ] || return 0
    container_is_running "$container" || return 0
    # Coba lewat compose dulu; bila layanan sudah di-rename/dihapus dari
    # compose (atau provider bermasalah), hentikan langsung per nama
    # container. Dulu kegagalan 'compose stop cloudflared' membuat
    # 'docker up' dilaporkan gagal padahal semua layanan lain nyala.
    (cd "$PROJECT_DIR" && cbt_compose stop cloudflared >/dev/null) 2>/dev/null || true
    container_is_running "$container" && cbt_ctl stop "$container" >/dev/null 2>&1 || true
    if container_is_running "$container"; then
        warn "Cloudflare Tunnel nonaktif/dijeda, tetapi container gagal dihentikan."
        return 1
    fi
    info "Cloudflare Tunnel tidak diaktifkan (port host dibuka pada ${APP_PORT:-8080})."
}

# Health gate sederhana: tunggu sampai tidak ada lagi layanan berstatus
# '(health: starting)' atau '(unhealthy)' menurut 'compose ps'. Layanan tanpa
# healthcheck diabaikan; tujuannya supaya MariaDB boot pertama tidak
# dilaporkan siap sebelum benar-benar menerima koneksi.
wait_services_healthy() {
    local timeout="${CBT_HEALTH_TIMEOUT:-120}"
    local deadline=$(( $(date +%s) + timeout )) out
    while [ "$(date +%s)" -lt "$deadline" ]; do
        out=$(cd "$PROJECT_DIR" && cbt_compose ps 2>/dev/null || true)
        case "$out" in
            *"health: starting"*|*"unhealthy"*) sleep 2 ;;
            *) return 0 ;;
        esac
    done
    return 1
}

do_docker_up() {
    local base
    ensure_host_mountpoints
    cd "$PROJECT_DIR" && cbt_compose up -d --build
    if ! wait_services_healthy; then
        warn "Beberapa layanan belum sehat setelah menunggu; periksa './scripts/cbt.sh docker status'."
    fi
    cbt_sync_app_env 2>/dev/null || true
    cbt_migrate_legacy_bindmounts
    ensure_cloudflare_state
    base=$(app_base_url || true)
    if cf_tunnel_is_active; then
        ok "Layanan siap (Cloudflare Tunnel aktif; port host tertutup): ${base:-(via Cloudflare Tunnel)}"
    else
        ok "Layanan siap: ${base:-http://localhost:${APP_PORT:-8080}}"
    fi
}
do_docker_down()    { cd "$PROJECT_DIR" && cbt_compose down; }
do_docker_restart() {
    # 'compose restart' hanya menyalakan ulang container yang sudah ada. Server hasil
    # upgrade belum punya import-worker, padahal tanpanya impor selalu antre selamanya.
    ensure_host_mountpoints
    cd "$PROJECT_DIR" && cbt_compose restart
    # Nama layanan hardcode membuat compose lama tanpa layanan itu membatalkan
    # sync/migrasi di bawah; cek dulu layanannya ada di compose.
    if cbt_compose config --services 2>/dev/null | grep -Fxq import-worker; then
        cbt_compose up -d --no-recreate import-worker
    else
        info "Layanan import-worker tidak ada di compose; lewati."
    fi
    if ! wait_services_healthy; then
        warn "Beberapa layanan belum sehat setelah menunggu; periksa './scripts/cbt.sh docker status'."
    fi
    cbt_sync_app_env 2>/dev/null || true
    cbt_migrate_legacy_bindmounts
    ensure_cloudflare_state
}
do_docker_logs()    { cd "$PROJECT_DIR" && cbt_compose logs -f; }
do_docker_status() {
    cd "$PROJECT_DIR" && cbt_compose ps
    cbt_check_env_sync_drift
}

cbt_check_env_sync_drift() {
    local c host_hash cont_hash
    c=$(php_container 2>/dev/null || true)
    container_is_running "$c" || return 0
    if [ -f "$PROJECT_DIR/src/.env" ]; then
        # sha256sum tidak selalu ada di host non-GNU; jalankan hash di dalam
        # container (pasti ada) agar 'docker status' tidak mati di tengah.
        host_hash=$(sed -E 's/^[[:space:]]*INSTALLER_LOCKED[[:space:]]*=[[:space:]]*(['\''"]?)([Tt][Rr][Uu][Ee]|1)(['\''"]?)[[:space:]]*(#.*)?$/INSTALLER_LOCKED=true/' "$PROJECT_DIR/src/.env" \
            | cbt_ctl exec -i --user 33:33 "$c" sh -c 'sha256sum >/dev/null 2>&1 && sha256sum || md5sum' 2>/dev/null | awk '{print $1}') || host_hash=""
        cont_hash=$(cbt_ctl exec --user 33:33 "$c" sh -c '[ -r /var/www/cbt-config/.env ] && sha256sum /var/www/cbt-config/.env | cut -d" " -f1' 2>/dev/null || true)
        if [ -z "$cont_hash" ]; then
            warn "PERINGATAN: /var/www/cbt-config/.env belum ada di container '$c'. Jalankan './scripts/cbt.sh config sync'."
        elif [ "$host_hash" != "$cont_hash" ]; then
            warn "PERINGATAN: src/.env berbeda dengan /var/www/cbt-config/.env di container '$c'. Jalankan './scripts/cbt.sh config sync'."
        fi
    fi
}

# exec -it selalu gagal di cron/CI ("the input device is not a TTY") padahal
# perintah semantiknya non-interaktif. Tambahkan -t hanya bila stdin adalah
# TTY; interaktif di terminal, tetap jalan di cron/CI.
cbt_exec_tty() {
    local tty_flags=""
    [ -t 0 ] && tty_flags="-t"
    cbt_ctl exec $tty_flags "$@"
}

# 2. App Services (PHP/Composer)
do_app_shell()    { local c; c=$(php_container); require_container "$c"; cbt_exec_tty "$c" bash; }
do_app_php()      { local c; c=$(php_container); require_container "$c"; cbt_exec_tty --user 33:33 "$c" php "$@"; }
do_app_composer() { local c; c=$(php_container); require_container "$c"; cbt_exec_tty --user 33:33 -e COMPOSER_HOME=/tmp/.composer "$c" composer "$@"; }

# 3. Database Operations
# Password TIDAK PERNAH lewat argumen: -p"$pass" terbaca siapa pun di
# 'ps'. MYSQL_PWD adalah pola yang sudah dipakai run_backup di berkas ini.
# Helper umum: "$@" sengaja disiapkan untuk pemanggil mendatang meski
# do_db_reset_pw belum memakainya.
# Kredensial kosong/placeholder membuat MariaDB menjawab "Access denied"
# yang menyesatkan; gagal lebih awal dengan pesan yang jelas.
require_db_creds() {
    [ -n "${DB_USERNAME:-}" ] && [ -n "${DB_PASSWORD:-}" ] && [ -n "${DB_DATABASE:-}" ] \
        || die "DB_USERNAME/DB_PASSWORD/DB_DATABASE kosong di .env. Lengkapi kredensial (jangan placeholder .env.example) lalu jalankan './scripts/cbt.sh config sync'."
}

require_db_root_creds() {
    [ -n "${MYSQL_ROOT_PASSWORD:-}" ] \
        || die "MYSQL_ROOT_PASSWORD kosong di .env. Lengkapi kredensial root (jangan placeholder .env.example) lalu jalankan './scripts/cbt.sh config sync'."
}

# shellcheck disable=SC2119,SC2120
db_exec() {
    local c; c=$(db_container); require_container "$c"
    require_db_creds
    cbt_ctl exec -i -e MYSQL_PWD="$DB_PASSWORD" "$c" \
        mariadb -u"$DB_USERNAME" "$DB_DATABASE" "$@"
}

db_exec_root() {
    local c; c=$(db_container); require_container "$c"
    require_db_root_creds
    cbt_ctl exec -i -e MYSQL_PWD="$MYSQL_ROOT_PASSWORD" "$c" mariadb -uroot "$@"
}

do_db_shell() {
    local c; c=$(db_container); require_container "$c"
    require_db_creds
    cbt_exec_tty -e MYSQL_PWD="$DB_PASSWORD" "$c" \
        mariadb -u"$DB_USERNAME" "$DB_DATABASE"
}

do_db_root() {
    local c; c=$(db_container); require_container "$c"
    require_db_root_creds
    cbt_exec_tty -e MYSQL_PWD="$MYSQL_ROOT_PASSWORD" "$c" mariadb -uroot
}

do_db_export() {
    local c file dest tmp
    c=$(db_container); require_container "$c"
    require_db_root_creds
    file="${1:-backup_$(date +%Y%m%d_%H%M%S).sql}"
    # Path absolut dipakai apa adanya; relatif ditujukan ke PROJECT_DIR.
    # Dulu path absolut menjadi "$PROJECT_DIR//tmp/...".
    case "$file" in
        /*) dest="$file" ;;
        *)  dest="$PROJECT_DIR/$file" ;;
    esac
    # Redirect langsung men-truncate backup lama SEBELUM status dump
    # diketahui; tulis ke tempfile lalu rename atomik seperti env_set.
    tmp=$(mktemp "$dest.tmp.XXXXXX") || die "Gagal membuat temporary file ekspor."
    if cbt_ctl exec -e MYSQL_PWD="$MYSQL_ROOT_PASSWORD" "$c" \
        mariadb-dump -uroot --single-transaction "$DB_DATABASE" > "$tmp" && [ -s "$tmp" ]; then
        mv -f "$tmp" "$dest" || { rm -f "$tmp"; die "Gagal memasang berkas ekspor ke $dest."; }
        ok "Diekspor ke $dest"
    else
        rm -f "$tmp"
        die "Dump database gagal; berkas lama di $dest tidak diubah."
    fi
}

do_db_import() {
    local c file="${1:-}" dest
    [ -n "$file" ] || die "Berkas SQL belum disebut. Contoh: ./scripts/cbt.sh db import dump.sql"
    case "$file" in
        /*) dest="$file" ;;
        *)  dest="$PROJECT_DIR/$file" ;;
    esac
    [ -f "$dest" ] || die "Berkas tidak ditemukan: $dest"
    c=$(db_container); require_container "$c"
    require_db_root_creds
    cbt_ctl exec -i -e MYSQL_PWD="$MYSQL_ROOT_PASSWORD" "$c" \
        mariadb -uroot "$DB_DATABASE" < "$dest"
    ok "Impor $file selesai."
}

# Kutip nilai untuk MariaDB: gandakan kutip tunggal, bungkus.
# MariaDB memperlakukan backslash sebagai karakter escape di dalam string,
# jadi menggandakan kutip saja belum cukup: nama berakhiran "\\" membuat
# kutip penutupnya ikut ter-escape dan kuerinya rusak.
sql_quote() { printf "'%s'" "$(printf '%s' "$1" | sed -e 's/\\/\\\\/g' -e "s/'/''/g")"; }

# chown/chmod --reference hanya ada di GNU coreutils; BSD/macOS tidak
# memilikinya. Baca owner/mode dengan stat (portabel cukup di Linux/macOS),
# lalu jatuh ke bentuk chown/chmod biasa.
stat_owner() { stat -c '%u:%g' "$1" 2>/dev/null || stat -f '%u:%g' "$1" 2>/dev/null || printf ''; }
stat_mode()  { stat -c '%a' "$1" 2>/dev/null || stat -f '%Lp' "$1" 2>/dev/null || printf ''; }
copy_file_owner() {
    local o
    if chown --reference="$1" "$2" >/dev/null 2>&1; then
        return 0
    fi
    o=$(stat_owner "$1")
    [ -n "$o" ] && chown "$o" "$2" >/dev/null 2>&1
}
copy_file_mode() {
    local m
    if chmod --reference="$1" "$2" >/dev/null 2>&1; then
        return 0
    fi
    m=$(stat_mode "$1")
    [ -n "$m" ] && chmod "$m" "$2" >/dev/null 2>&1
}

# Penulis key=value yang tidak memakai sed. Temporary file dibuat pada
# filesystem yang sama, lalu di-rename secara atomik agar .env tidak pernah
# terlihat kosong/parsial. Owner lama dipertahankan, sedangkan mode selalu 0600
# karena berkas akar memuat password database, Redis, dan token tunnel.
env_set() {
    local key="$1" value="$2" file="$PROJECT_DIR/.env" tmp line lhs found=0
    case "$value" in
        *\'*) die "Nilai $key tidak boleh memuat kutip tunggal." ;;
        *$'\n'*|*$'\r'*) die "Nilai $key tidak boleh memuat baris baru." ;;
    esac
    tmp=$(mktemp "$PROJECT_DIR/.env.tmp.XXXXXX") \
        || die "Gagal membuat temporary file konfigurasi."
    if [ -f "$file" ]; then
        if [ "$EUID" -eq 0 ]; then
            copy_file_owner "$file" "$tmp" \
                || { rm -f "$tmp"; die "Gagal mempertahankan owner $file."; }
        fi
        while IFS= read -r line || [ -n "$line" ]; do
            lhs=${line%%=*}
            lhs=$(printf '%s' "$lhs" | tr -d '[:space:]')
            if [ "$lhs" = "$key" ] && [ "$line" != "${line%%=*}" ]; then
                printf "%s='%s'\n" "$key" "$value" >> "$tmp"
                found=1
            else
                printf '%s\n' "$line" >> "$tmp"
            fi
        done < "$file"
    fi
    [ "$found" = "1" ] || printf "%s='%s'\n" "$key" "$value" >> "$tmp"
    chmod 600 "$tmp" || { rm -f "$tmp"; die "Gagal mengamankan temporary .env."; }
    mv -f "$tmp" "$file" || { rm -f "$tmp"; die "Gagal memasang konfigurasi baru ke $file."; }
}

# Penulis generik untuk .env CodeIgniter. Perbandingan dilakukan pada sisi
# kiri '=' setelah spasi dibuang, sehingga "app.baseURL = ..." diperbarui dan
# tidak ditambahkan sebagai kunci duplikat. Mode quoted melindungi spasi dan #.
env_file_set() {
    local file="$1" key="$2" value="$3" mode="${4:-plain}"
    local tmp line lhs replacement found=0
    [ -f "$file" ] || die "Berkas konfigurasi tidak ditemukan: $file
Jalankan installer lebih dulu."
    case "$value" in
        *$'\n'*|*$'\r'*) die "Nilai konfigurasi tidak boleh memuat baris baru." ;;
    esac
    if [ "$mode" = "quoted" ]; then
        case "$value" in *\'*) die "Nilai konfigurasi tidak boleh memuat kutip tunggal." ;; esac
        replacement="$key = '$value'"
    else
        replacement="$key=$value"
    fi

    tmp=$(mktemp "${file}.tmp.XXXXXX") \
        || die "Gagal membuat temporary file konfigurasi."
    if [ "$EUID" -eq 0 ]; then
        copy_file_owner "$file" "$tmp" \
            || { rm -f "$tmp"; die "Gagal mempertahankan owner $file."; }
    fi
    if [ "$file" = "$PROJECT_DIR/src/.env" ]; then
        chmod 600 "$tmp" \
            || { rm -f "$tmp"; die "Gagal mengamankan izin $file ke mode 0600."; }
    else
        copy_file_mode "$file" "$tmp" \
            || { rm -f "$tmp"; die "Gagal mempertahankan izin $file."; }
    fi
    while IFS= read -r line || [ -n "$line" ]; do
        lhs=${line%%=*}
        lhs=$(printf '%s' "$lhs" | tr -d '[:space:]')
        if [ "$lhs" = "$key" ] && [ "$line" != "${line%%=*}" ]; then
            if [ "$found" = "0" ]; then
                printf '%s\n' "$replacement" >> "$tmp"
                found=1
            fi
        else
            printf '%s\n' "$line" >> "$tmp"
        fi
    done < "$file"
    [ "$found" = "1" ] || printf '%s\n' "$replacement" >> "$tmp"
    mv -f "$tmp" "$file" || { rm -f "$tmp"; die "Gagal memasang konfigurasi baru ke $file."; }
}

config_require_installed() {
    [ -f "$PROJECT_DIR/.env" ] && [ -f "$PROJECT_DIR/src/.env" ] \
        || die "Konfigurasi belum tersedia. Jalankan: ./scripts/cbt.sh install"
}

ask_yes_no() {
    local prompt="$1" default="${2:-y}" answer suffix
    [ "$default" = "y" ] && suffix="[Y/n]" || suffix="[y/N]"
    # stdin tertutup: read gagal dan answer kosong — dulu default diam-diam
    # dipilih (berbahaya untuk default 'y' di cron/CI). Gagal keras di sini
    # supaya konteks non-interaktif tidak pernah menjawab atas nama user.
    if ! read -r -p "$prompt $suffix " answer || [ -z "$answer" ]; then
        if [ ! -t 0 ]; then
            warn "Tidak ada stdin interaktif untuk pertanyaan: $prompt"
            return 1
        fi
    fi
    answer=${answer:-$default}
    case "$answer" in y|Y|yes|YES|Ya|ya) return 0 ;; *) return 1 ;; esac
}

config_row() {
    local label="$1" value="$2" color="${3:-$WHITE}"
    printf '  %b%-20s%b %b%s%b\n' "$DIM" "$label" "$NC" "$color" "$value" "$NC"
}

print_cloudflare_origin_guide() {
    local nginx_c="${1:-${CONTAINER_NGINX:-}}" proj="${2:-$(compose_project_name)}"
    [ -n "$nginx_c" ] || return 0
    local net_name="${proj:+${proj}_}ujian_network"
    printf '\n%b\n' "${BOLD}=== ☁️ PANDUAN ENDPOINT CLOUDFLARE TUNNEL ===${NC}"
    printf 'Atur di Cloudflare Zero Trust → Tunnels → Public Hostname → Service:\n'
    printf '  Type : %bHTTP%b\n' "$BOLD" "$NC"
    printf '  URL  : %bhttp://%s:80%b  %b(siap copy — unik untuk instance ini)%b\n' "$CYAN$BOLD" "$nginx_c" "$NC" "$DIM" "$NC"
    printf '  %bDocker Network : %s  (alias internal: http://nginx:80)%b\n' "$DIM" "$net_name" "$NC"
    printf '  %bPENTING: JANGAN arahkan ke localhost:8080 / IP host karena port host ditutup saat Cloudflare aktif.%b\n' "$YELLOW" "$NC"
}

do_config_show() {
    config_require_installed
    local base token paused cors secret tunnel_state tunnel_color host_port_state host_port_color container proj app_port nginx_c
    base=$(app_base_url || true)
    token=$(env_get "$PROJECT_DIR/.env" CF_TUNNEL_TOKEN)
    paused=$(env_get "$PROJECT_DIR/.env" CF_TUNNEL_PAUSED)
    proj=$(compose_project_name)
    app_port=$(env_get "$PROJECT_DIR/.env" APP_PORT)
    nginx_c="${CONTAINER_NGINX:-$(env_get "$PROJECT_DIR/.env" CONTAINER_NGINX)}"
    cors=$(env_get "$PROJECT_DIR/src/.env" CORS_ALLOWED_ORIGINS)
    secret=$(env_get "$PROJECT_DIR/src/.env" KIOSK_APP_SECRET)
    container="${CONTAINER_CLOUDFLARED:-}"

    if [ -z "$token" ]; then
        tunnel_state="Nonaktif — token belum diisi"
        tunnel_color="$DIM"
        host_port_state="${app_port:-8080} (terbuka ke host)"
        host_port_color="$YELLOW"
    elif [ "$paused" = "true" ] || [ "$paused" = "1" ]; then
        tunnel_state="Dijeda sementara — token tersimpan"
        tunnel_color="$YELLOW"
        host_port_state="${app_port:-8080} (terbuka sementara ke host)"
        host_port_color="$YELLOW"
    elif [ -n "$container" ] && container_is_running "$container"; then
        tunnel_state="Aktif — container berjalan"
        tunnel_color="$GREEN"
        host_port_state="Tertutup (0 port host; via Cloudflare Tunnel)"
        host_port_color="$GREEN"
    else
        tunnel_state="Dikonfigurasi — container tidak berjalan"
        tunnel_color="$YELLOW"
        host_port_state="Tertutup (via Cloudflare Tunnel)"
        host_port_color="$GREEN"
    fi

    printf '\n%b\n' "${BOLD}  RINGKASAN DEPLOYMENT${NC}"
    print_rule
    config_row "Instance / Project" "${proj:-(belum diatur)}" "$CYAN"
    config_row "Base URL" "${base:-(belum diatur)}" "$CYAN"
    config_row "Port Host" "$host_port_state" "$host_port_color"
    config_row "Cloudflare Tunnel" "$tunnel_state" "$tunnel_color"
    if [ -n "$token" ] && [ -n "$nginx_c" ]; then
        config_row "CF Origin URL" "http://${nginx_c}:80 (net: ${proj:-cbt-mf}_ujian_network)" "$CYAN"
    fi
    config_row "CORS tambahan" "${cors:-(tidak ada)}"
    config_row "Secret kiosk" "$([ -n "$secret" ] && printf 'terpasang' || printf 'tidak terpasang')" "$([ -n "$secret" ] && printf '%s' "$GREEN" || printf '%s' "$DIM")"
    config_row "PHP-FPM worker" "${PHP_FPM_MAX_CHILDREN:-(otomatis, 4x core)}"
    config_row "DB buffer pool" "${DB_BUFFER_POOL:-(default, 512M)}"
    printf '\n%b\n' "${DIM}  Nilai token dan secret sengaja tidak pernah ditampilkan.${NC}"
}

do_config_cloudflare() {
    config_require_installed
    local action="" value="" apply=1 interactive=0 arg token_state existing_token existing_paused
    existing_token=$(env_get "$PROJECT_DIR/.env" CF_TUNNEL_TOKEN)
    existing_paused=$(env_get "$PROJECT_DIR/.env" CF_TUNNEL_PAUSED)

    if [ $# -eq 0 ]; then
        interactive=1
        if [ -n "$existing_token" ] && { [ "$existing_paused" = "true" ] || [ "$existing_paused" = "1" ]; }; then
            token_state="tersimpan (sedang dijeda sementara)"
        elif [ -n "$existing_token" ]; then
            token_state="sudah terpasang & aktif"
        else
            token_state="belum diisi"
        fi
        printf '%b\n' "${BOLD}Cloudflare Tunnel${NC} — token $token_state."
        printf '%b\n' "${DIM}Token tidak akan ditampilkan atau dicatat ke layar.${NC}"
        read -r -s -p "Token baru, 'pause' (jeda sementara), 'resume', 'off' (hapus), kosong untuk batal: " value
        printf '\n'
        if [ -z "$value" ]; then
            info "Tidak ada perubahan."
            return 0
        fi
        case "$(lc "$value")" in
            off|disable|disabled|none) action="off"; value="" ;;
            pause|temp-off)            action="pause"; value="" ;;
            resume|on|enable)          action="resume"; value="" ;;
            *)                         action="set" ;;
        esac
        apply=1
    else
        case "$1" in
            off|disable|disabled|none)
                action="off"
                shift
                ;;
            pause|temp-off)
                action="pause"
                shift
                ;;
            resume|on|enable)
                action="resume"
                shift
                ;;
            --token-stdin)
                action="set"
                shift
                IFS= read -r value || die "Token tidak terbaca dari stdin."
                [ -n "$value" ] || die "Token dari stdin tidak boleh kosong."
                ;;
            *)
                die "Demi keamanan, token tidak boleh dikirim sebagai argumen proses.
Jalankan tanpa argumen untuk prompt tersembunyi, atau gunakan:
  --token-stdin | pause | resume | off" ;;
        esac
        for arg in "$@"; do
            case "$arg" in
                --apply) apply=1 ;;
                --no-apply) apply=0 ;;
                *) die "Opsi tidak dikenal: $arg
Pilihan yang didukung: --apply, --no-apply" ;;
            esac
        done
    fi

    local new_token="$existing_token" new_paused="false" new_compose_file="docker-compose.yml"
    local active_port=""
    case "$action" in
        set)
            [ "${#value}" -ge 20 ] || die "Token Cloudflare tampak terlalu pendek. Periksa kembali token Anda."
            case "$value" in
                *[!A-Za-z0-9._=+/-]*) die "Token Cloudflare memuat karakter yang tidak valid." ;;
            esac
            new_token="$value"
            new_paused="false"
            new_compose_file="docker-compose.yml"
            ;;
        resume)
            [ -n "$existing_token" ] || die "Tidak ada token Cloudflare tersimpan untuk dilanjutkan. Pasang token dulu."
            new_token="$existing_token"
            new_paused="false"
            new_compose_file="docker-compose.yml"
            ;;
        pause)
            [ -n "$existing_token" ] || die "Cloudflare Tunnel belum memiliki token (gunakan 'off' atau pasang token dulu)."
            new_token="$existing_token"
            new_paused="true"
            new_compose_file="docker-compose.yml:docker-compose.host-port.yml"
            ;;
        off)
            new_token=""
            new_paused="false"
            new_compose_file="docker-compose.yml:docker-compose.host-port.yml"
            ;;
    esac

    if [ "$new_compose_file" = "docker-compose.yml:docker-compose.host-port.yml" ]; then
        active_port=$(env_get "$PROJECT_DIR/.env" APP_PORT)
        if [ -z "$active_port" ] || is_host_port_in_use "$active_port" "${CONTAINER_NGINX:-}"; then
            active_port=$(allocate_free_port "${active_port:-8080}" 8999)
        fi
        env_set APP_PORT "$active_port"
        export APP_PORT="$active_port"
    fi

    env_set CF_TUNNEL_TOKEN "$new_token"
    env_set CF_TUNNEL_PAUSED "$new_paused"
    env_set COMPOSE_FILE "$new_compose_file"
    chmod 600 "$PROJECT_DIR/.env" \
        || die "Konfigurasi tersimpan, tetapi izin .env gagal diamankan ke mode 0600."
    export CF_TUNNEL_TOKEN="$new_token"
    export CF_TUNNEL_PAUSED="$new_paused"
    export COMPOSE_FILE="$new_compose_file"

    case "$action" in
        set)    ok "Token Cloudflare Tunnel disimpan; port host akan ditutup (mode 0600)." ;;
        resume) ok "Cloudflare Tunnel diaktifkan kembali; port host akan ditutup." ;;
        pause)  ok "Cloudflare Tunnel dijeda sementara; port host dialokasikan ke ${active_port}." ;;
        off)    ok "Cloudflare Tunnel dinonaktifkan; port host dialokasikan ke ${active_port}." ;;
    esac

    if [ "$interactive" = "1" ] && [ "$apply" = "1" ]; then
        # Bila stdin bukan TTY, jangan biarkan default 'y' menjawab atas
        # nama user dan langsung me-recreate tunnel; minta --apply eksplisit.
        if [ -t 0 ]; then
            ask_yes_no "Terapkan perubahan sekarang?" y || apply=0
        else
            info "Stdin non-interaktif; konfigurasi disimpan tanpa diterapkan. Jalankan ulang dengan --apply bila ingin langsung diterapkan."
            apply=0
        fi
    fi
    if [ "$apply" != "1" ]; then
        info "Konfigurasi disimpan tanpa diterapkan (--no-apply)."
        return 0
    fi

    detect_container_runtime
    if ! command -v "$CONTAINER_CLI" >/dev/null 2>&1 || ! cbt_ctl info >/dev/null 2>&1; then
        warn "Konfigurasi tersimpan, tetapi runtime container ($CONTAINER_CLI) tidak tersedia untuk menerapkannya."
        return 0
    fi

    cd "$PROJECT_DIR"
    if cf_tunnel_is_active; then
        cbt_compose up -d --no-deps --force-recreate nginx cloudflared
        ok "Cloudflare Tunnel aktif dan Nginx di-recreate tanpa port host (0 port terbuka ke host)."
        print_cloudflare_origin_guide "${CONTAINER_NGINX:-$(env_get "$PROJECT_DIR/.env" CONTAINER_NGINX)}" "$(compose_project_name)"
    else
        if ! cbt_compose stop cloudflared >/dev/null 2>&1; then
            warn "Container tunnel tidak berjalan atau gagal dihentikan."
        fi
        cbt_compose rm -sf cloudflared >/dev/null 2>&1 || true
        cbt_compose up -d --no-deps --force-recreate nginx
        ok "Cloudflare Tunnel dihentikan; Nginx dibuka kembali pada port host ${active_port}."
    fi
}

# ${var,,} butuh bash 4; macOS masih memakai bash 3.2. Turunkan huruf besar
# dengan tr agar kompatibel bash 3.2+.
lc() { printf '%s' "$1" | tr '[:upper:]' '[:lower:]'; }

validate_url_authority() {
    if [[ "$authority" =~ ^\[([0-9A-Fa-f:.]+)\](:([0-9]{1,5}))?$ ]]; then
        port="${BASH_REMATCH[3]:-}"
        # Dulu regex menerima apa pun berisi hex/titik/dvikoma; IPv6 asli
        # membutuhkan minimal satu ':' DAN satu digit (menolak "[]" kosong
        # maupun kumpulan titik saja).
        local addr="${BASH_REMATCH[1]}"
        case "$addr" in
            *:*) ;;
            *) return 1 ;;
        esac
        case "$addr" in
            *[0-9A-Fa-f]*) ;;
            *) return 1 ;;
        esac
        [ "$(printf '%s' "$addr" | awk -F: '{print NF}')" -ge 3 ] || return 1
    elif [[ "$authority" =~ ^[A-Za-z0-9.-]+(:([0-9]{1,5}))?$ ]]; then
        port="${BASH_REMATCH[2]:-}"
        host=${authority%%:*}
        [ "${#host}" -le 253 ] || return 1
        IFS='.' read -r -a labels <<< "$host"
        for label in "${labels[@]}"; do
            [ -n "$label" ] && [ "${#label}" -le 63 ] || return 1
            case "$label" in -*|*-) return 1 ;; esac
        done
    else
        return 1
    fi
    if [ -n "$port" ] && { [ "$port" -lt 1 ] || [ "$port" -gt 65535 ]; }; then
        return 1
    fi
    return 0
}

validate_base_url() {
    local value="$1" rest authority
    case "$value" in http://*|https://*) ;; *) return 1 ;; esac
    case "$value" in *[[:space:]\'\"]*|*\?*|*\#*|*@*) return 1 ;; esac
    rest=${value#*://}
    authority=${rest%%/*}
    validate_url_authority "$authority"
}

do_config_base_url() {
    config_require_installed
    local value="${1:-}" current
    [ $# -le 1 ] || die "Pemakaian: ./scripts/cbt.sh config base-url https://ujian.example.sch.id/"
    current=$(app_base_url || true)
    if [ -z "$value" ]; then
        printf 'Base URL saat ini: %s\n' "${current:-(belum diatur)}"
        read -r -p "Base URL baru (kosong untuk batal): " value
        [ -n "$value" ] || { info "Tidak ada perubahan."; return 0; }
    fi
    validate_base_url "$value" || die "Base URL harus berupa URL http:// atau https:// yang valid tanpa spasi."
    # Dulu hanya SATU slash yang dihapus ("https://x.com//" jadi "...///").
    # Hapus semua trailing slash, lalu tambahkan tepat satu.
    while [ "${value%/}" != "$value" ]; do value=${value%/}; done
    value="$value/"
    env_file_set "$PROJECT_DIR/src/.env" app.baseURL "$value" quoted
    ok "Base URL diubah menjadi $value"
    if cbt_sync_app_env 2>/dev/null; then
        info "Perubahan disinkronkan ke volume container; berlaku pada request aplikasi berikutnya."
    else
        info "Container tidak berjalan; perubahan akan disinkronkan saat layanan dinyalakan."
    fi
}

normalize_cors_origins() {
    local raw="$1" item rest normalized=""
    local -a origins=()
    IFS=',' read -r -a origins <<< "$raw"
    for item in "${origins[@]}"; do
        item=$(printf '%s' "$item" | sed 's/^[[:space:]]*//;s/[[:space:]]*$//')
        [ -n "$item" ] || continue
        case "$item" in http://*|https://*) ;; *) return 1 ;; esac
        rest=${item#*://}
        case "$rest" in */*|*\?*|*\#*|*@*|'') return 1 ;; esac
        case "$item" in *\**) return 1 ;; esac
        validate_url_authority "$rest" || return 1
        if [ -n "$normalized" ]; then normalized="$normalized,$item"; else normalized="$item"; fi
    done
    printf '%s' "$normalized"
}

do_config_cors() {
    config_require_installed
    local value="${1:-}" current normalized
    [ $# -le 1 ] || die "Pemakaian: ./scripts/cbt.sh config cors https://panel.example.id,https://admin.example.id"
    current=$(env_get "$PROJECT_DIR/src/.env" CORS_ALLOWED_ORIGINS)
    if [ -z "$value" ]; then
        printf 'Origin tambahan saat ini: %s\n' "${current:-(tidak ada)}"
        printf '%b\n' "${DIM}Base URL dan origin WebView kiosk selalu diizinkan otomatis.${NC}"
        read -r -p "Origin tambahan (pisahkan dengan koma, 'off' untuk kosong): " value
        [ -n "$value" ] || { info "Tidak ada perubahan."; return 0; }
    fi
    case "$(lc "$value")" in off|none|default) normalized="" ;;
        *) normalized=$(normalize_cors_origins "$value") \
            || die "Setiap origin harus berbentuk http(s)://host[:port], tanpa path, query, atau wildcard." ;;
    esac
    env_file_set "$PROJECT_DIR/src/.env" CORS_ALLOWED_ORIGINS "$normalized" plain
    if cbt_sync_app_env 2>/dev/null; then
        ok "Origin CORS tambahan diperbarui: $normalized"
    else
        warn "Origin CORS tersimpan di src/.env, tetapi sinkronisasi ke volume container gagal; berlaku setelah './scripts/cbt.sh config sync' atau layanan dinyalakan."
    fi
}

do_config_kiosk_secret() {
    config_require_installed
    local value="${1:-}" current normalized=""
    [ $# -le 1 ] || die "Pemakaian: ./scripts/cbt.sh config kiosk-secret [generate|off|<secret>]"
    current=$(env_get "$PROJECT_DIR/src/.env" KIOSK_APP_SECRET)
    if [ -z "$value" ]; then
        printf 'Status KIOSK_APP_SECRET saat ini: %s\n' "$([ -n "$current" ] && printf 'terpasang' || printf 'kosong (nonaktif — kompatibel APK lama)')"
        warn "Peringatan rollout A7: aktifkan secret server HANYA setelah APK baru di-build ulang dengan secret sama dan terpasang di semua perangkat; APK lama akan ditolak HTTP 403 di /api/kiosk/verify-exit."
        read -r -p "Masukkan 'generate', 'off' (kosongkan), atau nilai secret: " value
        [ -n "$value" ] || { info "Tidak ada perubahan."; return 0; }
    fi

    case "$(lc "$value")" in
        off|none|disable|disabled)
            normalized=""
            ;;
        generate|auto|random)
            if command -v openssl >/dev/null 2>&1; then
                normalized=$(openssl rand -hex 32)
            else
                normalized=$(head -c 32 /dev/urandom | od -An -tx1 | tr -d ' \n')
            fi
            ;;
        *)
            case "$value" in
                *\'*) die "KIOSK_APP_SECRET tidak boleh mengandung kutip tunggal." ;;
                *$'\n'*|*$'\r'*) die "KIOSK_APP_SECRET tidak boleh mengandung baris baru." ;;
            esac
            [ ${#value} -ge 16 ] || die "KIOSK_APP_SECRET manual minimal 16 karakter (atau gunakan 'generate')."
            normalized="$value"
            ;;
    esac

    env_file_set "$PROJECT_DIR/src/.env" KIOSK_APP_SECRET "$normalized" plain
    if cbt_sync_app_env 2>/dev/null; then
        ok "KIOSK_APP_SECRET diperbarui di src/.env (nilai tidak ditampilkan; baca src/.env jika perlu salin)."
        warn "Langkah wajib berikutnya: jalankan './scripts/cbt.sh android build' dan distribusikan APK baru sebelum mengaktifkan penolakan pada perangkat lama."
    else
        warn "KIOSK_APP_SECRET tersimpan di src/.env, tetapi sinkronisasi ke volume container gagal; jalankan './scripts/cbt.sh config sync'."
    fi
}

do_config_sync() {
    config_require_installed
    local c
    c=$(php_container); require_container "$c"
    cbt_sync_app_env || die "Gagal menyinkronkan src/.env ke volume container '$c'."
    ok "src/.env disinkronkan ke volume container (/var/www/cbt-config/.env)."
}

do_db_reset_pw() {
    local user pass hash c default_admin
    # db_exec mengirim nama database dari .env; tanpa validasi ini, .env
    # setengah terisi membuat mariadb menerima nama database kosong lalu
    # mati dengan pesan SQL yang membingungkan.
    [ -n "${DB_DATABASE:-}" ] || die "DB_DATABASE belum ada di .env — jalankan installer dulu."
    default_admin=$(printf "SELECT username FROM users WHERE role = 'admin' AND deleted_at IS NULL ORDER BY id ASC LIMIT 1;\n" \
        | db_exec -N -B 2>/dev/null | head -n 1 || true)
    # read dilindungi: bila stdin EOF/pipetan (cron, echo | cbt.sh), set -e
    # tak boleh mematikan skrip sebelum pesan ramah di bawah sempat tampil.
    if [ -n "$default_admin" ]; then
        read -r -p "Username admin [$default_admin]: " user || true
        user=${user:-$default_admin}
    else
        read -r -p "Username admin: " user || true
    fi
    [ -n "$user" ] || die "Username admin tidak boleh kosong."
    read -r -s -p "Password baru: " pass || true
    echo ""
    [ -n "$pass" ] || die "Password tidak boleh kosong."

    c=$(php_container); require_container "$c"
    hash=$(printf '%s' "$pass" | cbt_ctl exec -i "$c" \
        php -r 'echo password_hash(stream_get_contents(STDIN), PASSWORD_BCRYPT);')
    [ -n "$hash" ] || die "Gagal membuat hash password."

    # Nilai dikirim lewat variabel sesi MariaDB, bukan disisipkan ke teks
    # SQL: username atau hash yang mengandung kutip tidak lagi bisa
    # merusak kuerinya.
    printf "SET @u := %s; SET @h := %s;\nUPDATE users SET password = @h WHERE username = @u AND role = 'admin';\nSELECT ROW_COUNT() AS diubah;\n" \
        "$(sql_quote "$user")" "$(sql_quote "$hash")" | db_exec
}

do_db_rename_admin() {
    case "${1:-}" in
        -h|--help)
            cat <<'EOF'
Pemakaian: ./scripts/cbt.sh db rename-admin [username_baru]

Mengubah username HANYA untuk akun superadmin default (admin utama dengan ID terkecil),
BUKAN untuk semua akun admin lainnya.
EOF
            return 0
            ;;
    esac
    [ $# -le 1 ] || die "Pemakaian: ./scripts/cbt.sh db rename-admin [username_baru]"
    [ -n "${DB_DATABASE:-}" ] || die "DB_DATABASE belum ada di .env — jalankan installer dulu."

    local row admin_id old_user new_user="${1:-}" conflict changed r
    row=$(printf "SELECT id, username FROM users WHERE role = 'admin' AND deleted_at IS NULL ORDER BY id ASC LIMIT 1;\n" \
        | db_exec -N -B 2>/dev/null | head -n 1 || true)
    [ -n "$row" ] || die "Akun superadmin default tidak ditemukan di database."
    admin_id=$(printf '%s' "$row" | awk -F'\t' '{print $1}')
    old_user=$(printf '%s' "$row" | awk -F'\t' '{print $2}')
    case "$admin_id" in
        ''|*[!0-9]*) die "Gagal membaca ID superadmin default dari database." ;;
    esac

    info "Superadmin default saat ini: ${BOLD}${old_user}${NC} (ID #${admin_id})"
    printf '%b\n' "${DIM}Catatan: perintah ini HANYA mengubah username superadmin default (#${admin_id}), bukan admin lain.${NC}"

    if [ -z "$new_user" ]; then
        read -r -p "Username superadmin baru: " new_user || true
    fi
    new_user=$(printf '%s' "$new_user" | sed 's/^[[:space:]]*//; s/[[:space:]]*$//')
    [ -n "$new_user" ] || die "Username baru tidak boleh kosong."
    [ "${#new_user}" -ge 3 ] || die "Username minimal 3 karakter."
    [ "${#new_user}" -le 100 ] || die "Username maksimal 100 karakter."
    case "$new_user" in
        [!a-zA-Z0-9]*|*[!a-zA-Z0-9_.-]*)
            die "Username harus diawali huruf/angka dan hanya memuat huruf, angka, _, . atau -." ;;
    esac
    if [ "$new_user" = "$old_user" ]; then
        info "Username baru sama dengan username saat ini ($old_user). Tidak ada perubahan."
        return 0
    fi

    conflict=$(printf "SET @new_u := %s;\nSELECT id FROM users WHERE username = @new_u AND id <> %s LIMIT 1;\n" \
        "$(sql_quote "$new_user")" "$admin_id" | db_exec -N -B 2>/dev/null | head -n 1 || true)
    [ -z "$conflict" ] || die "Username '$new_user' sudah digunakan oleh pengguna lain (ID #$conflict)."

    changed=$(printf "SET @new_u := %s;\nUPDATE users SET username = @new_u, auth_version = COALESCE(auth_version, 1) + 1 WHERE id = %s AND role = 'admin' LIMIT 1;\nSELECT ROW_COUNT();\n" \
        "$(sql_quote "$new_user")" "$admin_id" | db_exec -N -B 2>/dev/null | tail -n 1 || true)
    [ "$changed" = "1" ] || die "Gagal mengubah username superadmin default (ID #$admin_id)."

    # Bersihkan cache auth Redis milik superadmin default agar sesi lama segera diperbarui
    r="${CONTAINER_REDIS:-}"
    if [ -n "$r" ] && container_is_running "$r"; then
        local -a rcli_del=("$CONTAINER_CLI" exec)
        if [ -n "${REDIS_PASSWORD:-}" ]; then
            rcli_del+=(-e "REDISCLI_AUTH=$REDIS_PASSWORD")
        fi
        "${rcli_del[@]}" "$r" redis-cli DEL "user_auth_state:${admin_id}" "user_login_token:${admin_id}" >/dev/null 2>&1 || true
    fi

    ok "Username superadmin default (ID #${admin_id}) berhasil diubah: ${old_user} → ${new_user}"
    info "Silakan login ulang menggunakan username baru: ${new_user}"
}

do_db_unban_admin() {
    local c db target=""
    case "${1:-}" in
        -h|--help)
            printf 'Pemakaian: ./scripts/cbt.sh db unban-admin [username | --user <username> | --all | --list]\n'
            return 0
            ;;
    esac

    c=$(php_container); db=$(db_container)
    require_container "$c"
    require_container "$db"

    if [ $# -gt 0 ]; then
        case "$1" in
            --list|--all)
                [ $# -eq 1 ] || die "Pemakaian: ./scripts/cbt.sh db unban-admin $1"
                cbt_ctl exec --user 33:33 "$c" php spark auth:unban-admin "$1"
                return
                ;;
            --user)
                target="${2:-}"
                [ $# -eq 2 ] && [ -n "$target" ] || die "Pemakaian: ./scripts/cbt.sh db unban-admin --user <username>"
                case "$target" in -*) die "Username tidak boleh diawali '-'." ;; esac
                cbt_ctl exec --user 33:33 "$c" php spark auth:unban-admin --user "$target"
                return
                ;;
            -*)
                die "Opsi tidak dikenal: $1
Pilihan yang didukung: --user <username>, --all, --list"
                ;;
            *)
                [ $# -eq 1 ] || die "Pemakaian: ./scripts/cbt.sh db unban-admin [username | --user <username> | --all | --list]"
                cbt_ctl exec --user 33:33 "$c" php spark auth:unban-admin --user "$1"
                return
                ;;
        esac
    fi

    cbt_ctl exec --user 33:33 "$c" php spark auth:unban-admin --list
    printf '\n'
    if ! read -r -p "Username admin [admin] (ketik --all untuk semua, q untuk batal): " target; then
        [ -n "$target" ] || { printf '\n'; info "Dibatalkan."; return 0; }
    fi
    target=$(printf '%s' "$target" | sed 's/^[[:space:]]*//; s/[[:space:]]*$//')
    if [ "$target" = "q" ] || [ "$target" = "Q" ]; then
        info "Dibatalkan."
        return 0
    fi
    target=${target:-admin}
    if [ "$target" = "--all" ]; then
        cbt_ctl exec --user 33:33 "$c" php spark auth:unban-admin --all
    else
        case "$target" in -*) die "Username tidak boleh diawali '-'." ;; esac
        cbt_ctl exec --user 33:33 "$c" php spark auth:unban-admin --user "$target"
    fi
}

# 4. Redis Operations
do_redis_shell() {
    local c; c=$(redis_container); require_container "$c"
    if [ -n "${REDIS_PASSWORD:-}" ]; then
        cbt_exec_tty -e "REDISCLI_AUTH=$REDIS_PASSWORD" "$c" redis-cli
    else
        cbt_exec_tty "$c" redis-cli
    fi
}

# redis-cli menjawab "NOAUTH Authentication required." lalu tetap keluar
# dengan status 0, jadi status keluar tidak bisa dipercaya. Balasannya yang
# harus diperiksa: FLUSHALL yang berhasil selalu menjawab "OK".
redis_flushall() {
    local c="$1"
    if [ -n "${REDIS_PASSWORD:-}" ]; then
        cbt_ctl exec -i -e "REDISCLI_AUTH=$REDIS_PASSWORD" "$c" redis-cli FLUSHALL 2>&1
    else
        cbt_ctl exec -i "$c" redis-cli FLUSHALL 2>&1
    fi
}

do_redis_flush() {
    local c out; c=$(redis_container); require_container "$c"
    out=$(redis_flushall "$c")
    [ "$out" = "OK" ] || die "Redis gagal dikosongkan: $out"
    ok "Redis dikosongkan."
    warn "Sesi login ikut terhapus — semua orang harus login ulang."
}

# 4b. Bundle UI Kiosk
app_base_url() {
    local f="$PROJECT_DIR/src/.env" line
    [ -f "$f" ] || return 1
    # Batas akhir kunci wajib: tanpa '[[:space:]]=', baris app.baseURLX = ...
    # juga terbaca sebagai baseURL (pencocokan prefiks diam-diam).
    line=$(grep -E "^[# ]*app\.baseURL[[:space:]]*=" "$f" | grep -v '^[[:space:]]*#' | head -1) || return 1
    printf '%s' "$line" | sed -E "s/^[^=]*=[[:space:]]*['\"]?([^'\"]*)['\"]?.*/\1/" | sed 's:/*$::'
}

do_bundle_build() {
    local logo="" c
    while [ $# -gt 0 ]; do
        case "$1" in
            --logo) logo="${2:-}"; [ -n "$logo" ] || die "--logo butuh path berkas."; shift 2 ;;
            *) die "Opsi tidak dikenal: $1" ;;
        esac
    done

    c=$(php_container); require_container "$c"

    if [ -z "$logo" ]; then
        cbt_ctl exec --user 33:33 "$c" php spark cbt:build-ui-bundle
        return
    fi

    # Path yang diketik ada di host; spark jalan di container dan menulis ke
    # named volume uploads_data (/var/www/html/public/uploads).
    [ -f "$logo" ] || die "Berkas logo tidak ditemukan: $logo"
    # Alat host tidak boleh diasumsikan ada; kegagalannya juga tidak boleh
    # tertelan 2>/dev/null lalu diperlakukan sebagai bukan-gambar.
    command -v file >/dev/null 2>&1 || die "'file' tidak ditemukan di host. Pasang paket 'file'."
    command -v sha256sum >/dev/null 2>&1 || die "'sha256sum' tidak ditemukan di host."
    local mime ext hash dest bytes
    if mime=$(file -b --mime-type "$logo" 2>&1); then
        case "$mime" in
            image/png)  ext=png ;;
            image/jpeg) ext=jpg ;;
            image/webp) ext=webp ;;
            image/gif)  ext=gif ;;
            *) die "Bukan gambar yang didukung (terbaca: $mime). Pakai PNG, JPG, WebP, atau GIF." ;;
        esac
    else
        die "Gagal membaca tipe berkas dengan 'file': $mime"
    fi
    # 'stat -c' adalah ekstensi GNU (stat BSD/macOS tidak punya); jatuh ke wc.
    bytes=$(stat -c%s "$logo" 2>/dev/null) \
        || bytes=$(wc -c < "$logo" | tr -d '[:space:]') \
        || die "Gagal membaca ukuran berkas."
    [ -n "$bytes" ] || die "Gagal membaca ukuran berkas."
    [ "$bytes" -le 5242880 ] || die "Logo lebih dari 5 MB ($bytes byte)."

    hash=$(sha256sum "$logo" | cut -c1-32) || die "Gagal menghitung sha256 logo."
    dest="uploads/kiosk/logo_${hash}.${ext}"
    cbt_ctl exec --user 33:33 "$c" mkdir -p /var/www/html/public/uploads/kiosk \
        || die "Gagal menyiapkan direktori logo di container."
    cbt_ctl exec -i --user 33:33 "$c" sh -c 'cat > "$1" && chmod 644 "$1"' _ "/var/www/html/public/$dest" < "$logo" \
        || die "Gagal menyalin logo ke volume uploads di container."
    ok "Logo disalin ke volume container ($dest)"

    cbt_ctl exec --user 33:33 "$c" php spark cbt:build-ui-bundle --logo "$dest"
}

do_bundle_status() {
    local c base localVer serverVer zipVer zipUrl tmp
    c=$(php_container); require_container "$c"

    localVer=$(cbt_ctl exec --user 33:33 "$c" php -r \
        '$m = @json_decode(@file_get_contents("public/ui-bundle/manifest.json"), true); echo $m["version"] ?? "";')
    printf 'Bundle lokal di server : %s\n' "${localVer:-(tidak ada)}"

    base=$(app_base_url || true)
    if [ -z "$base" ]; then
        warn "app.baseURL tidak terbaca dari src/.env — pemeriksaan publik dilewati."
        return 0
    fi

    local cfg
    command -v curl >/dev/null 2>&1 \
        || die "'curl' tidak ditemukan di host. Pasang curl, lalu jalankan ulang bundle status."
    if ! cfg=$(curl -fsS --max-time 15 "$base/api/kiosk/config" 2>/dev/null); then
        warn "Server publik tidak terjangkau ($base) — dua pemeriksaan berikutnya dilewati."
        return 0
    fi
    # API tidak dijamin rapat tanpa spasi; pola dibuat toleran. grep yang tak
    # cocok tidak boleh memicu pipefail dan mematikan perintah ini diam-diam.
    serverVer=$(printf '%s' "$cfg" | grep -o '"version"[[:space:]]*:[[:space:]]*"[a-f0-9]*"' | head -1 | cut -d'"' -f4 || true)
    zipUrl=$(printf '%s' "$cfg" | grep -o '"url"[[:space:]]*:[[:space:]]*"[^"]*"' | head -1 | cut -d'"' -f4 || true)
    printf 'Dilaporkan config      : %s\n' "${serverVer:-(kosong)}"

    if ! command -v unzip >/dev/null 2>&1; then
        warn "unzip tidak terpasang — isi zip publik tidak diperiksa."
        return 0
    fi
    [ -n "$zipUrl" ] || { warn "URL zip tidak ada di config — isi zip publik dilewati."; return 0; }
    tmp=$(mktemp -d)
    if curl -fsS --max-time 60 "$zipUrl" -o "$tmp/b.zip" 2>/dev/null; then
        # Zip lama/korup bisa gagal diekstrak (unzip exit 1); '|| true' mencegah
        # pipefail mematikan skrip diam-diam, kegagalannya terlihat dari
        # zipVer kosong yang dilaporkan di baris berikutnya.
        zipVer=$(unzip -p "$tmp/b.zip" manifest.json 2>/dev/null \
            | grep -o '"version"[[:space:]]*:[[:space:]]*"[a-f0-9]*"' | head -1 | cut -d'"' -f4 || true)
        if [ -z "$zipVer" ]; then
            warn "manifest.json tidak terbaca dari zip publik (zip korup, versi lama, atau berbeda format)."
        fi
        printf 'Isi zip yang diunduh   : %s\n' "${zipVer:-(gagal dibaca)}"
    else
        warn "Zip publik tidak dapat diunduh."
    fi
    rm -rf "$tmp"

    if [ -n "${zipVer:-}" ] && [ "$zipVer" != "$serverVer" ]; then
        warn "Zip publik BEDA dengan versi yang dilaporkan config."
        warn "Cache CDN kemungkinan masih menahan berkas lama."
    elif [ -n "$localVer" ] && [ "$localVer" = "$serverVer" ]; then
        ok "Ketiganya cocok."
    fi
}

# 4c. Data Maintenance
do_data_images() {
    local c; c=$(php_container); require_container "$c"
    if [ "${1:-}" = "--commit" ]; then
        confirm_typed "data images --commit" || { warn "Dibatalkan."; return 0; }
        cbt_ctl exec --user 33:33 "$c" php spark cbt:extract-inline-images --commit
        cbt_ctl exec --user 33:33 "$c" php spark cache:clear
        warn "Jalankan 'data optimize' untuk mengembalikan ruang disk."
    else
        cbt_ctl exec --user 33:33 "$c" php spark cbt:extract-inline-images
        info "Ini modus laporan. Tambahkan --commit untuk menerapkan."
    fi
}

do_data_optimize() {
    # Instalasi baru sebelum 'migrate' belum memiliki tabelnya; tanpa
    # validasi ini, SQL error yang membingungkan muncul lalu set -e mematikan
    # perintah ini.
    local db="${DB_DATABASE:-}"
    [ -n "$db" ] || die "DB_DATABASE belum ada di .env — jalankan installer dulu."
    warn "OPTIMIZE mengunci tabel selama berjalan. Jangan lakukan saat ujian berlangsung."
    db_exec_root "$db" -e \
        "OPTIMIZE TABLE test_logs, test_log_answers, questions, answers"
}

do_data_cache_clear() {
    local c; c=$(php_container); require_container "$c"
    cbt_ctl exec --user 33:33 "$c" php spark cache:clear
}

do_data_finalize() {
    local c; c=$(php_container); require_container "$c"
    cbt_ctl exec --user 33:33 "$c" php spark finalize:expired
}

do_data_prune_kiosk() {
    local c; c=$(php_container); require_container "$c"
    cbt_ctl exec --user 33:33 "$c" php spark kiosk:prune
}

# 4d. Migrate
do_migrate_up()       { local c; c=$(php_container); require_container "$c"; cbt_ctl exec --user 33:33 "$c" php spark migrate; }
do_migrate_status()   { local c; c=$(php_container); require_container "$c"; cbt_ctl exec --user 33:33 "$c" php spark migrate:status; }
do_migrate_rollback() { local c; c=$(php_container); require_container "$c"; cbt_ctl exec --user 33:33 "$c" php spark migrate:rollback; }

# 4e. Tune
validate_tune_kv() {
    local key="$1" value="$2" ctx="${3:-}"
    case "$key" in
        PHP_FPM_MAX_CHILDREN|PHP_FPM_START_SERVERS|PHP_FPM_MIN_SPARE_SERVERS|PHP_FPM_MAX_SPARE_SERVERS|DB_MAX_CONNECTIONS)
            [[ "$value" =~ ^[1-9][0-9]*$ ]] \
                || die "${key}${ctx} harus berupa bilangan bulat positif." ;;
        PHP_FPM_MAX_REQUESTS)
            [[ "$value" =~ ^(0|[1-9][0-9]*)$ ]] \
                || die "${key}${ctx} harus berupa bilangan bulat >= 0." ;;
        PHP_FPM_REQUEST_TERMINATE_TIMEOUT)
            [[ "$value" =~ ^(0|[1-9][0-9]*)[smhd]?$ ]] \
                || die "${key}${ctx} harus berupa durasi seperti 60s atau 0." ;;
        DB_BUFFER_POOL)
            [[ "$value" =~ ^[1-9][0-9]*[KkMmGg]?$ ]] \
                || die "${key}${ctx} harus berupa ukuran seperti 512M atau 2G." ;;
        *)
            return 1 ;;
    esac
}

do_tune_show() {
    local p d
    p=$(php_container); d=$(db_container)
    require_container "$p"; require_container "$d"

    printf '%b\n' "${BOLD}Nilai yang benar-benar berlaku${NC}"
    printf 'Core CPU             : %s\n' "$(nproc)"
    cbt_ctl exec "$p" sh -c 'php-fpm -tt 2>&1 | grep -E "pm\.(max_children|start_servers|min_spare_servers|max_spare_servers|max_requests)|request_terminate_timeout" | sed "s/^.*NOTICE:[[:space:]]*/php-fpm : /"'
    db_exec_root -N -B -e "SELECT CONCAT('buffer pool          : ', ROUND(@@innodb_buffer_pool_size/1024/1024), ' MB'); SELECT CONCAT('max_connections      : ', @@max_connections);"
    # Tanpa 'sh -c': lapisan escaping ganda (bash lalu sh) meluruhkan '\$'
    # jadi '$' polos, dan grep -P membaca '$' sebagai jangkar akhir-baris
    # sehingga polanya tidak pernah cocok. Panggil grep langsung saja.
    printf 'Handler cache        : %s\n' "$(cbt_ctl exec "$p" grep -oP 'public string \$handler = .\K[a-z]+' app/Config/Cache.php)"

    printf '\n%b\n' "${BOLD}Nilai di .env${NC}"
    printf 'PHP_FPM_MAX_CHILDREN              : %s\n' "${PHP_FPM_MAX_CHILDREN:-(kosong, otomatis 4x core)}"
    printf 'PHP_FPM_START_SERVERS             : %s\n' "${PHP_FPM_START_SERVERS:-(kosong, otomatis dari max_children)}"
    printf 'PHP_FPM_MIN_SPARE_SERVERS         : %s\n' "${PHP_FPM_MIN_SPARE_SERVERS:-(kosong, otomatis 2-4)}"
    printf 'PHP_FPM_MAX_SPARE_SERVERS         : %s\n' "${PHP_FPM_MAX_SPARE_SERVERS:-(kosong, otomatis 50% max_children)}"
    printf 'PHP_FPM_MAX_REQUESTS              : %s\n' "${PHP_FPM_MAX_REQUESTS:-(kosong, default 500)}"
    printf 'PHP_FPM_REQUEST_TERMINATE_TIMEOUT : %s\n' "${PHP_FPM_REQUEST_TERMINATE_TIMEOUT:-(kosong, default 0s)}"
    printf 'DB_BUFFER_POOL                    : %s\n' "${DB_BUFFER_POOL:-(kosong, default 512M)}"
    printf 'DB_MAX_CONNECTIONS                : %s\n' "${DB_MAX_CONNECTIONS:-(kosong, default 500)}"
}

do_tune_set() {
    local key="${1:-}" value="${2:-}"
    case "$key" in
        PHP_FPM_MAX_CHILDREN|PHP_FPM_START_SERVERS|PHP_FPM_MIN_SPARE_SERVERS|PHP_FPM_MAX_SPARE_SERVERS|PHP_FPM_MAX_REQUESTS|PHP_FPM_REQUEST_TERMINATE_TIMEOUT|DB_BUFFER_POOL|DB_MAX_CONNECTIONS) ;;
        *) die "Kunci yang didukung: PHP_FPM_MAX_CHILDREN, PHP_FPM_START_SERVERS, PHP_FPM_MIN_SPARE_SERVERS, PHP_FPM_MAX_SPARE_SERVERS, PHP_FPM_MAX_REQUESTS, PHP_FPM_REQUEST_TERMINATE_TIMEOUT, DB_BUFFER_POOL, DB_MAX_CONNECTIONS
Contoh: ./scripts/cbt.sh tune set DB_BUFFER_POOL 1G" ;;
    esac
    [ -n "$value" ] || die "Nilai belum disebut. Contoh: tune set $key 1G"
    validate_tune_kv "$key" "$value"

    env_set "$key" "$value"
    export "$key=$value"
    ok "$key=$value disimpan ke .env"

    # Sengaja tidak diterapkan sendiri: menyalakan ulang layanan di tengah
    # ujian harus keputusan sadar. Pakai 'cbt.sh docker up' agar named volume
    # (vendor_data, static_data, ui_bundle_data) tetap terisi saat recreate.
    local compose_hint
    if detect_compose_cmd; then
        compose_hint="${COMPOSE_ARR[*]}"
    else
        compose_hint="$CONTAINER_CLI compose"
    fi
    case "$key" in
        PHP_FPM_*)
            info "Terapkan dengan:  cd $PROJECT_DIR && ./scripts/cbt.sh docker up  (atau $compose_hint build php && $compose_hint up -d php)" ;;
        DB_*)
            info "Terapkan dengan:  cd $PROJECT_DIR && ./scripts/cbt.sh docker up  (atau $compose_hint up -d mariadb)" ;;
    esac
}

# 5. Maintenance (Backup, Log rotate, Reset)
run_backup() {
    # Jalur cron dengan set -u: kunci .env yang hilang tidak boleh mematikan
    # backup dengan "unbound variable" yang membingungkan — divalidasi
    # eksplisit agar pesannya jelas.
    local db="${DB_DATABASE:-}" dbpass="${DB_PASSWORD:-}" dbuser="${DB_USERNAME:-}"
    local cont_db="${CONTAINER_DB:-}" cont_redis="${CONTAINER_REDIS:-}"
    if [ -z "$db" ] || [ -z "$dbpass" ] || [ -z "$dbuser" ]; then
        echo -e "${RED}[$(date '+%Y-%m-%d %H:%M:%S')] ERROR: DB_DATABASE/DB_USERNAME/DB_PASSWORD belum lengkap di .env — backup database dilewati.${NC}" >&2
        return 1
    fi
    if [ -z "$cont_db" ] || [ -z "$cont_redis" ]; then
        echo -e "${RED}[$(date '+%Y-%m-%d %H:%M:%S')] ERROR: CONTAINER_DB/CONTAINER_REDIS belum ada di .env — jalankan installer dulu.${NC}" >&2
        return 1
    fi
    BACKUP_DIR="$PROJECT_DIR/backups"
    TIMESTAMP=$(date +%Y%m%d_%H%M%S)
    DB_BACKUP="$BACKUP_DIR/db_${db}_${TIMESTAMP}.sql.gz"
    KEEP_DAYS=7

    mkdir -p "$BACKUP_DIR"
    echo -e "${YELLOW}[$(date '+%Y-%m-%d %H:%M:%S')] Starting automated backup...${NC}"

    if cbt_ctl exec -e MYSQL_PWD="$dbpass" "$cont_db" \
        mariadb-dump -u"$dbuser" --single-transaction --routines --triggers --databases "$db" \
        | gzip > "$DB_BACKUP" && [ -s "$DB_BACKUP" ]; then
        size=$(du -h "$DB_BACKUP" | cut -f1)
        echo -e "${GREEN}[$(date '+%Y-%m-%d %H:%M:%S')] Database backup complete: $DB_BACKUP ($size)${NC}"
    else
        echo -e "${RED}[$(date '+%Y-%m-%d %H:%M:%S')] ERROR: Database backup failed!${NC}"
        rm -f "$DB_BACKUP"
    fi

    REDIS_BACKUP="$BACKUP_DIR/redis_${TIMESTAMP}.rdb"
    detect_container_runtime
    local -a rcli_cmd=("$CONTAINER_CLI" exec)
    if [ -n "${REDIS_PASSWORD:-}" ]; then
        rcli_cmd+=(-e "REDISCLI_AUTH=$REDIS_PASSWORD")
    fi
    rcli_cmd+=("$cont_redis" redis-cli)

    local last_before="" last_after="" elapsed=0 bgsave_ok=0
    last_before=$("${rcli_cmd[@]}" LASTSAVE 2>/dev/null | tr -dc '0-9')
    if "${rcli_cmd[@]}" BGSAVE >/dev/null 2>&1; then
        while [ "$elapsed" -lt 60 ]; do
            sleep 1
            elapsed=$((elapsed + 1))
            last_after=$("${rcli_cmd[@]}" LASTSAVE 2>/dev/null | tr -dc '0-9')
            if [ -n "$last_before" ] && [ -n "$last_after" ] && [ "$last_after" != "$last_before" ]; then
                bgsave_ok=1
                break
            fi
        done
    fi

    if [ "$bgsave_ok" -eq 1 ] && cbt_ctl cp "$cont_redis:/data/dump.rdb" "$REDIS_BACKUP" 2>/dev/null; then
        echo -e "${GREEN}[$(date '+%Y-%m-%d %H:%M:%S')] Redis backup complete: $REDIS_BACKUP${NC}"
    else
        rm -f "$REDIS_BACKUP"
        echo -e "${YELLOW}[$(date '+%Y-%m-%d %H:%M:%S')] Redis backup skipped (BGSAVE/LASTSAVE timed out or dump.rdb inaccessible)${NC}"
    fi

    deleted=$(find "$BACKUP_DIR" -name "db_*.sql.gz" -mtime +$KEEP_DAYS -print -delete 2>/dev/null | wc -l || true)
    find "$BACKUP_DIR" -name "redis_*.rdb" -mtime +$KEEP_DAYS -delete 2>/dev/null || true

    if [ -n "$deleted" ] && [ "$deleted" -gt 0 ]; then
        echo -e "${CYAN}[$(date '+%Y-%m-%d %H:%M:%S')] Cleaned $deleted backup(s) older than ${KEEP_DAYS} days${NC}"
    fi
}

run_log_rotate() {
    local c
    c=$(php_container); require_container "$c"
    cbt_ctl exec --user 33:33 "$c" sh -eu -c '
        LOG_DIR="/var/www/html/writable/logs"
        ARC_DIR="$LOG_DIR/archive"
        MAX_DAYS=30
        MAX_SIZE_MB=50

        mkdir -p "$ARC_DIR"
        rotated=0
        skipped=0

        printf "[%s] Starting log rotation...\n" "$(date "+%Y-%m-%d %H:%M:%S")"

        for logfile in "$LOG_DIR"/*.log; do
            [ -f "$logfile" ] || continue
            size_mb=$(du -m "$logfile" 2>/dev/null | cut -f1)
            size_mb=${size_mb:-0}

            if [ "$size_mb" -lt "$MAX_SIZE_MB" ]; then
                skipped=$((skipped + 1))
                continue
            fi

            base=$(basename "$logfile" .log)
            ts=$(date +%Y%m%d_%H%M%S)
            archive_name="${base}_${ts}.log.gz"

            cp "$logfile" "$ARC_DIR/$archive_name.tmp"
            : > "$logfile"
            gzip -c "$ARC_DIR/$archive_name.tmp" > "$ARC_DIR/$archive_name"
            rm -f "$ARC_DIR/$archive_name.tmp"
            rotated=$((rotated + 1))
        done

        find "$ARC_DIR" -name "*.log.gz" -mtime +$MAX_DAYS -delete 2>/dev/null || true
        printf "[%s] Rotated: %s, Skipped: %s, Cleaned archives > %sd\n" "$(date "+%Y-%m-%d %H:%M:%S")" "$rotated" "$skipped" "$MAX_DAYS"
    '
}

run_reset() {
    # run_entry sudah meminta ketik ulang "reset-install", jadi tidak ada
    # konfirmasi kedua di sini.
    local d r out db
    d=$(db_container); require_container "$d"
    r=$(redis_container); require_container "$r"
    db="${DB_DATABASE:-}"
    [ -n "$db" ] || die "DB_DATABASE belum ada di .env; menolak menebak nama database."
    case "$db" in
        [!A-Za-z]*|*[!A-Za-z0-9_+@^-]*)
            die "DB_DATABASE tidak valid untuk reset. Perbaiki identifier di .env terlebih dahulu." ;;
    esac
    [ "${#db}" -le 54 ] || die "DB_DATABASE melebihi batas 54 karakter."

    info "Memulai proses reset..."
    # Uji kelayakan kredensial root SEBELUM penghapusan pertama: tanpa ini
    # kegagalan db_exec_root meninggalkan reset setengah jadi (src/.env sudah
    # terhapus, database masih utuh).
    if ! db_exec_root -e "SELECT 1;" >/dev/null 2>&1; then
        die "Kredensial MYSQL_ROOT_PASSWORD gagal dipakai ke container '$d'. Reset dibatalkan sebelum ada yang dihapus."
    fi
    if [ -f "$PROJECT_DIR/src/.env" ]; then
        echo "Menghapus src/.env..."
        rm -f "$PROJECT_DIR/src/.env"
    fi

    local p
    # need_env memanggil die() yang mengirim TERM ke skrip induk; dengan
    # 2>/dev/null pesannya hilang dan skrip mati tanpa sebab. Nilainya diambil
    # manual agar kegagalannya bisa dijelaskan.
    p="${CONTAINER_PHP:-}"
    if [ -n "$p" ] && container_is_running "$p"; then
        cbt_ctl exec "$p" rm -f /var/www/cbt-config/.env
    fi

    echo "Menghapus dan membuat ulang database..."
    db_exec_root -e "DROP DATABASE IF EXISTS \`$db\`; CREATE DATABASE \`$db\`;"

    echo "Mengosongkan Redis..."
    out=$(redis_flushall "$r")
    [ "$out" = "OK" ] || die "Redis gagal dikosongkan: $out"

    echo "Membersihkan unggahan dan cache..."
    if [ -n "$p" ] && container_is_running "$p"; then
        cbt_ctl exec --user 33:33 "$p" sh -c 'rm -rf /var/www/html/public/uploads/questions/* /var/www/html/writable/session/* /var/www/html/writable/cache/*' 2>/dev/null || true
    fi
    rm -rf "$PROJECT_DIR/src/public/uploads/questions/"* 2>/dev/null || true
    rm -rf "$PROJECT_DIR/src/writable/session/"* 2>/dev/null || true
    rm -rf "$PROJECT_DIR/src/writable/cache/"* 2>/dev/null || true

    ok "RESET SELESAI. Sistem kembali ke kondisi belum diinstall."
}

rand_chars() {
    local charset="$1" count="$2" out="" chunk
    while [ "${#out}" -lt "$count" ]; do
        chunk=$(dd if=/dev/urandom bs=64 count=4 2>/dev/null | LC_ALL=C tr -dc "$charset" || true)
        out="${out}${chunk}"
    done
    printf '%s' "${out:0:$count}"
}

generate_strong_secret() {
    local bytes="${1:-24}"
    if command -v openssl >/dev/null 2>&1; then
        openssl rand -hex "$bytes"
    else
        rand_chars 'a-f0-9' $((bytes * 2))
    fi
}

generate_instance_id() {
    generate_strong_secret 5
}

generate_random_db_name() {
    # 22 karakter acak (<= 54 agar <DB>__staging di backup-service <= 64 batas MariaDB).
    # Diawali huruf [A-Za-z] (tidak pernah dianggap flag CLI) dan dijamin memuat:
    # huruf besar, huruf kecil, angka, serta simbol lintas-layer aman (- _ + @ ^).
    # Mengecualikan $, ', ", \, `, #, /, ., %, spasi, dan glob shell.
    local first upper lower digit sym rest body
    first=$(rand_chars 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz' 1)
    upper=$(rand_chars 'ABCDEFGHJKLMNPQRSTUVWXYZ' 3)
    lower=$(rand_chars 'abcdefghijkmnopqrstuvwxyz' 3)
    digit=$(rand_chars '23456789' 3)
    sym=$(rand_chars '_+@^-_' 4)
    rest=$(rand_chars 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789_+@^-' 8)
    body="${upper}${lower}${digit}${sym}${rest}"
    if command -v shuf >/dev/null 2>&1; then
        body=$(printf '%s' "$body" | fold -w1 | shuf | tr -d '\n')
    fi
    printf '%s%s' "$first" "$body"
}

generate_random_db_user() {
    printf 'u_%s' "$(rand_chars 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789' 14)"
}

generate_random_admin_user() {
    printf 'adm_%s' "$(rand_chars 'abcdefghijkmnopqrstuvwxyz23456789' 8)"
}

generate_human_password() {
    # 16 karakter acak kriptografis tanpa karakter ambigu (0/O/1/l/I) dan tanpa kutip/spasi/$,
    # dijamin memuat huruf besar, huruf kecil, angka, dan simbol aman (- _ + @ ^).
    local upper lower digit sym rest raw
    upper=$(rand_chars 'ABCDEFGHJKLMNPQRSTUVWXYZ' 3)
    lower=$(rand_chars 'abcdefghijkmnopqrstuvwxyz' 3)
    digit=$(rand_chars '23456789' 3)
    sym=$(rand_chars '_+@^-_' 2)
    rest=$(rand_chars 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789_+@^-' 5)
    raw="${upper}${lower}${digit}${sym}${rest}"
    if command -v shuf >/dev/null 2>&1; then
        printf '%s' "$raw" | fold -w1 | shuf | tr -d '\n'
    else
        printf '%s' "$raw"
    fi
}

validate_port_number() {
    local port="$1"
    case "$port" in
        ''|*[!0-9]*) return 1 ;;
    esac
    [ "$port" -ge 1 ] && [ "$port" -le 65535 ]
}

is_host_port_in_use() {
    local port="$1" ignore_container="${2:-}" hex_port line cname cports

    # Hook deterministik opsional untuk pengujian otomatis
    if [ -n "${CBT_PORT_BUSY_LIST:-}" ]; then
        case ",${CBT_PORT_BUSY_LIST}," in
            *,"${port}",*) return 0 ;;
        esac
    fi

    # Cek publikasi port container yang sedang berjalan
    detect_container_runtime
    if command -v "$CONTAINER_CLI" >/dev/null 2>&1 && container_daemon_ok; then
        local ps_out
        ps_out=$("$CONTAINER_CLI" ps --format '{{.Names}}|{{.Ports}}' 2>/dev/null || true)
        if [ -n "$ps_out" ]; then
            while IFS='|' read -r cname cports; do
                [ -n "$cports" ] || continue
                if printf '%s' "$cports" | grep -Eq "(:|^)${port}->"; then
                    if [ -n "$ignore_container" ] && [ "$cname" = "$ignore_container" ]; then
                        # Port memang sedang dipakai container Nginx milik instance ini sendiri
                        return 1
                    fi
                    return 0
                fi
            done <<< "$ps_out"
        fi
    fi

    # Cek soket LISTEN via ss
    if command -v ss >/dev/null 2>&1; then
        if ss -H -ltn 2>/dev/null | awk '{print $4}' | grep -Eq "(:|\\])${port}$"; then
            return 0
        fi
    fi

    # Cek tabel kernel Linux (/proc/net/tcp & tcp6, state 0A = LISTEN)
    hex_port=$(printf '%04X' "$port")
    for proc_net in /proc/net/tcp /proc/net/tcp6; do
        if [ -r "$proc_net" ]; then
            if awk -v hp=":$hex_port" 'NR>1 && $4=="0A" && index($2, hp) > 0 { found=1; exit } END { exit !found }' "$proc_net" 2>/dev/null; then
                return 0
            fi
        fi
    done

    # Uji bind TCP langsung via python3 bila tersedia
    if command -v python3 >/dev/null 2>&1; then
        if ! python3 -c "import socket, sys
s = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
try:
    s.bind(('0.0.0.0', int(sys.argv[1])))
except OSError:
    sys.exit(1)
finally:
    s.close()
" "$port" 2>/dev/null; then
            return 0
        fi
    fi

    return 1
}

allocate_free_port() {
    local start_port="${1:-8080}" max_port="${2:-8999}" ignore_container="${3:-}" p
    validate_port_number "$start_port" || start_port=8080
    validate_port_number "$max_port" || max_port=8999
    p="$start_port"
    while [ "$p" -le "$max_port" ]; do
        if ! is_host_port_in_use "$p" "$ignore_container"; then
            printf '%s' "$p"
            return 0
        fi
        p=$((p + 1))
    done
    die "Tidak ditemukan port TCP host kosong pada rentang ${start_port}-${max_port}."
}

validate_admin_password_strength() {
    local pass="$1" user="$2" lower_pass lower_user
    if [ -z "$pass" ]; then
        printf 'Password Admin tidak boleh kosong.'
        return 1
    fi
    if [ "${#pass}" -lt 8 ]; then
        printf 'Password Admin minimal 8 karakter (agar tidak mudah ditebak).'
        return 1
    fi
    lower_pass=$(printf '%s' "$pass" | tr '[:upper:]' '[:lower:]')
    lower_user=$(printf '%s' "$user" | tr '[:upper:]' '[:lower:]')
    if [ "$lower_pass" = "$lower_user" ]; then
        printf 'Password Admin tidak boleh sama dengan username.'
        return 1
    fi
    case "$lower_pass" in
        admin|admin123|admin1234|administrator|password|password123|12345678|123456789|1234567890|qwerty123|cbt12345|cbtmf123|ujian123|sekolah123)
            printf 'Password Admin terlalu umum/lemah. Gunakan kombinasi yang lebih unik atau tekan Enter untuk generate otomatis.'
            return 1
            ;;
    esac
    return 0
}

detect_default_base_url() {
    local port="${1:-8080}" existing_url ip_addr
    existing_url=$(env_get "$PROJECT_DIR/src/.env" app.baseURL)
    if [ -n "$existing_url" ]; then
        printf '%s' "$existing_url"
        return 0
    fi
    ip_addr=""
    if command -v ip >/dev/null 2>&1; then
        ip_addr=$(ip -4 route get 1.1.1.1 2>/dev/null | awk '{for(i=1;i<=NF;i++) if($i=="src") {print $(i+1); exit}}')
    fi
    if [ -z "$ip_addr" ] && command -v hostname >/dev/null 2>&1; then
        ip_addr=$(hostname -I 2>/dev/null | awk '{print $1}')
    fi
    if printf '%s' "$ip_addr" | grep -Eq '^[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+$' && [[ "$ip_addr" != 127.* ]]; then
        printf 'http://%s:%s/' "$ip_addr" "$port"
    else
        printf 'http://localhost:%s/' "$port"
    fi
}

normalize_base_url() {
    local url="$1"
    url="${url#"${url%%[![:space:]]*}"}"
    url="${url%"${url##*[![:space:]]}"}"
    case "$url" in
        http://*|https://*) ;;
        *) url="http://${url}" ;;
    esac
    case "$url" in
        */) ;;
        *) url="${url}/" ;;
    esac
    printf '%s' "$url"
}

print_install_usage() {
    cat <<'EOF'
Pemakaian: ./scripts/cbt.sh install [opsi]
           ./install.sh [opsi]

Mode:
  (tanpa flag)       Mode cepat: seluruh identitas instance, nama/user/sandi DB,
                     Redis, token, & port host dibangkitkan otomatis tanpa default;
                     hanya menanyakan Base URL, akun Admin, dan Cloudflare Tunnel.
  --auto, --quick, -y
                     Mode otomatis penuh (0 prompt): bangkitkan seluruh kredensial
                     & identitas acak, alokasikan port kosong (atau tutup port bila
                     Cloudflare aktif), jalankan container, migrasi DB, dan cetak
                     info login Admin.
  --custom           Mode kustom penuh (atur manual nama DB, user DB, prefix, port, dll.).

Opsi tambahan:
  --url <URL>        Set Base URL aplikasi (mis. https://cbt.sekolah.sch.id/)
  --admin-user <U>   Set username Admin awal (kosong = generate acak otomatis)
  --admin-pass <P>   Set password Admin awal (min 8 karakter; kosong = generate otomatis)
  --cf-token <TOK>   Set Cloudflare Tunnel Token (otomatis menutup port host Nginx)
  --port <PORT>      Set port HTTP host secara eksplisit (default: auto-allocate >= 8080)
  --project <NAME>   Set COMPOSE_PROJECT_NAME (default: acak unik per instance)
  --prefix <PFX>     Set prefix nama container (default: acak unik per instance)
  --dbname <NAME>    Set nama database (default: acak huruf+angka+simbol)
  --dbuser <USER>    Set username database (default: acak unik)
  -h, --help         Tampilkan bantuan ini
EOF
}

run_install() {
    # Installer berjalan dengan aturan lama: isinya belum diaudit untuk
    # mode ketat, dan satu-satunya cara mengujinya adalah instalasi dari
    # nol. Hapus dua baris ini bila nanti sudah diaudit.
    set +e +u +o pipefail

    local install_mode="quick"
    local opt_baseurl="" opt_admin_user="" opt_admin_pass="" opt_cf_token="" opt_cf_set=0
    local opt_prefix="" opt_dbname="" opt_dbuser="" opt_port="" opt_project=""

    while [ $# -gt 0 ]; do
        case "$1" in
            --auto|--quick|-y|--yes)
                install_mode="auto"
                shift
                ;;
            --custom|--advanced)
                install_mode="custom"
                shift
                ;;
            --url|--base-url)
                [ $# -ge 2 ] || die "Opsi $1 membutuhkan nilai URL."
                opt_baseurl="$2"
                shift 2
                ;;
            --url=*)
                opt_baseurl="${1#*=}"
                shift
                ;;
            --admin-user)
                [ $# -ge 2 ] || die "Opsi $1 membutuhkan username."
                opt_admin_user="$2"
                shift 2
                ;;
            --admin-user=*)
                opt_admin_user="${1#*=}"
                shift
                ;;
            --admin-pass)
                [ $# -ge 2 ] || die "Opsi $1 membutuhkan password."
                opt_admin_pass="$2"
                shift 2
                ;;
            --admin-pass=*)
                opt_admin_pass="${1#*=}"
                shift
                ;;
            --cf-token)
                [ $# -ge 2 ] || die "Opsi $1 membutuhkan token."
                opt_cf_token="$2"
                opt_cf_set=1
                shift 2
                ;;
            --cf-token=*)
                opt_cf_token="${1#*=}"
                opt_cf_set=1
                shift
                ;;
            --port)
                [ $# -ge 2 ] || die "Opsi $1 membutuhkan nomor port."
                opt_port="$2"
                shift 2
                ;;
            --port=*)
                opt_port="${1#*=}"
                shift
                ;;
            --project)
                [ $# -ge 2 ] || die "Opsi $1 membutuhkan nama project Compose."
                opt_project="$2"
                shift 2
                ;;
            --project=*)
                opt_project="${1#*=}"
                shift
                ;;
            --prefix)
                [ $# -ge 2 ] || die "Opsi $1 membutuhkan prefix."
                opt_prefix="$2"
                shift 2
                ;;
            --prefix=*)
                opt_prefix="${1#*=}"
                shift
                ;;
            --dbname)
                [ $# -ge 2 ] || die "Opsi $1 membutuhkan nama database."
                opt_dbname="$2"
                shift 2
                ;;
            --dbname=*)
                opt_dbname="${1#*=}"
                shift
                ;;
            --dbuser)
                [ $# -ge 2 ] || die "Opsi $1 membutuhkan username database."
                opt_dbuser="$2"
                shift 2
                ;;
            --dbuser=*)
                opt_dbuser="${1#*=}"
                shift
                ;;
            -h|--help)
                print_install_usage
                set -euo pipefail
                return 0
                ;;
            *)
                die "Opsi installer tidak dikenal: $1 (lihat './scripts/cbt.sh install --help')"
                ;;
        esac
    done

    # Installer sengaja tidak berhenti di kegagalan pertama supaya sisa
    # langkahnya tetap jalan dan pesannya terkumpul. Konsekuensinya status
    # keluar harus dilacak sendiri, kalau tidak instalasi yang gagal separuh
    # tetap terbaca "berhasil" oleh pemanggilnya.
    local install_failed=0

    require_container_and_compose

    # Baca nilai lama dari .env jika re-install agar volume & kredensial lama tidak menyimpang.
    # Pada instalasi baru (tanpa .env), TIDAK ADA nilai default statis: semua dibangkitkan acak.
    local existing_project existing_app_port existing_cf_paused existing_nginx
    local existing_dbname existing_dbuser existing_dbpass existing_prefix existing_cf_token default_baseurl
    existing_project=$(env_get "$PROJECT_DIR/.env" COMPOSE_PROJECT_NAME)
    if [ -z "$existing_project" ] && [ -f "$PROJECT_DIR/.env" ]; then
        existing_project="cbt-mf"
    fi
    existing_app_port=$(env_get "$PROJECT_DIR/.env" APP_PORT)
    existing_cf_paused=$(env_get "$PROJECT_DIR/.env" CF_TUNNEL_PAUSED)
    existing_nginx=$(env_get "$PROJECT_DIR/.env" CONTAINER_NGINX)
    existing_dbname=$(env_get "$PROJECT_DIR/.env" DB_DATABASE)
    existing_dbuser=$(env_get "$PROJECT_DIR/.env" DB_USERNAME)
    existing_dbpass=$(env_get "$PROJECT_DIR/.env" DB_PASSWORD)
    existing_cf_token=$(env_get "$PROJECT_DIR/.env" CF_TUNNEL_TOKEN)
    existing_prefix=$(env_get "$PROJECT_DIR/.env" CONTAINER_PHP)
    existing_prefix="${existing_prefix%_php}"

    local inst_id
    inst_id=$(generate_instance_id)

    local input_project="${opt_project:-${existing_project:-cbt-${inst_id}}}"
    local input_prefix="${opt_prefix:-${existing_prefix:-cbt_${inst_id}}}"
    local input_dbname="${opt_dbname:-${existing_dbname:-$(generate_random_db_name)}}"
    local input_dbuser="${opt_dbuser:-${existing_dbuser:-$(generate_random_db_user)}}"
    local input_cf_token="${existing_cf_token:-}"
    local input_cf_paused="${existing_cf_paused:-false}"
    if [ "$opt_cf_set" -eq 1 ]; then
        input_cf_token="$opt_cf_token"
        input_cf_paused="false"
    fi

    # Pra-alokasi port host bebas (mulai 8080 -> 8081 -> ...) bila belum disetel.
    local preview_port=""
    if [ -n "$opt_port" ]; then
        validate_port_number "$opt_port" || die "Port host tidak valid: '$opt_port' (harus angka 1-65535)."
        preview_port="$opt_port"
    elif [ -n "$existing_app_port" ]; then
        preview_port="$existing_app_port"
    else
        preview_port=$(allocate_free_port 8080 8999 "$existing_nginx")
    fi

    default_baseurl=$(detect_default_base_url "$preview_port")

    local input_baseurl="${opt_baseurl:-$default_baseurl}"
    local generated_admin_user=""
    generated_admin_user=$(generate_random_admin_user)
    local input_admin_user="${opt_admin_user:-$generated_admin_user}"
    local admin_user_generated=0
    [ -z "$opt_admin_user" ] && admin_user_generated=1
    local input_admin_pass="${opt_admin_pass:-}"
    local input_redispass=""
    local input_dbpass=""
    local admin_pass_generated=0
    local db_pass_generated=0

    print_header
    if [ "$install_mode" = "auto" ]; then
        echo -e "${CYAN}=== 🛠️ CBT-MF Automated Installer (--auto) ===${NC}"
        echo "Zero-default: seluruh identitas instance, nama/user/sandi DB, Redis, & token dibangkitkan acak ke .env (0600)."
        echo "------------------------------------------------------------"

        if [ -n "$input_admin_pass" ]; then
            local pw_err
            if ! pw_err=$(validate_admin_password_strength "$input_admin_pass" "$input_admin_user"); then
                die "$pw_err"
            fi
        else
            input_admin_pass=$(generate_human_password)
            admin_pass_generated=1
        fi
    elif [ "$install_mode" = "quick" ]; then
        echo -e "${CYAN}=== 🛠️ CBT-MF Quick Installer (Linux) ===${NC}"
        echo "Zero-default: seluruh identitas instance, DB (huruf+angka+simbol), Redis, & token dibangkitkan acak ke .env (0600)."
        echo "Gunakan '--custom' untuk setelan manual penuh, atau '--auto' tanpa prompt."
        echo "------------------------------------------------------------"

        if [ -z "$opt_baseurl" ]; then
            read -r -p "Base URL Aplikasi [$default_baseurl]: " input_baseurl \
                || die "Input berakhir (EOF) sebelum konfigurasi lengkap. Instalasi dibatalkan."
            input_baseurl=${input_baseurl:-"$default_baseurl"}
        fi

        if [ -z "$opt_admin_user" ]; then
            local raw_admin_user=""
            read -r -p "Username Admin Awal (Enter = acak otomatis: $generated_admin_user): " raw_admin_user \
                || die "Input berakhir (EOF) sebelum konfigurasi lengkap. Instalasi dibatalkan."
            if [ -n "$raw_admin_user" ]; then
                input_admin_user="$raw_admin_user"
                admin_user_generated=0
            else
                input_admin_user="$generated_admin_user"
                admin_user_generated=1
            fi
        fi

        if [ -z "$opt_admin_pass" ]; then
            while true; do
                read -r -sp "Password Admin (Tekan Enter untuk generate sandi kuat otomatis): " input_admin_pass \
                    || die "Input berakhir (EOF) sebelum konfigurasi lengkap. Instalasi dibatalkan."
                echo ""
                if [ -z "$input_admin_pass" ]; then
                    input_admin_pass=$(generate_human_password)
                    admin_pass_generated=1
                    info "Password Admin kuat di-generate otomatis (akan ditampilkan di akhir instalasi)."
                    break
                fi

                local pw_err
                if ! pw_err=$(validate_admin_password_strength "$input_admin_pass" "$input_admin_user"); then
                    echo -e "${RED}Error: ${pw_err}${NC}"
                    continue
                fi

                read -r -sp "Verifikasi Password Admin: " input_admin_pass_verify \
                    || die "Input berakhir (EOF) sebelum konfigurasi lengkap. Instalasi dibatalkan."
                echo ""
                if [ "$input_admin_pass" != "$input_admin_pass_verify" ]; then
                    echo -e "${RED}Error: Password Admin tidak cocok! Silakan ulangi.${NC}"
                else
                    break
                fi
            done
        else
            local pw_err
            if ! pw_err=$(validate_admin_password_strength "$input_admin_pass" "$input_admin_user"); then
                die "$pw_err"
            fi
        fi

        if [ "$opt_cf_set" -eq 0 ]; then
            echo -e "${DIM}Info CF Tunnel: bila diisi, arahkan Public Hostname Service URL di Cloudflare ke: http://${input_prefix}_nginx:80${NC}"
            read -r -sp "Cloudflare Tunnel Token (Opsional; jika diisi port host ditutup total): " input_cf_token \
                || die "Input berakhir (EOF) sebelum konfigurasi lengkap. Instalasi dibatalkan."
            echo ""
            if [ -z "$input_cf_token" ] && [ -n "$existing_cf_token" ]; then
                input_cf_token="$existing_cf_token"
            elif [ -n "$input_cf_token" ]; then
                input_cf_paused="false"
            fi
        fi
    else
        echo -e "${CYAN}=== 🛠️ CBT-MF Custom Installer (--custom) ===${NC}"
        echo "Mode kustom penuh (seluruh saran nilai awal sudah dibangkitkan acak per instance)."
        echo "------------------------------------------------------------"

        read -r -p "Masukkan nama database [$input_dbname]: " tmp_in \
            || die "Input berakhir (EOF) sebelum konfigurasi lengkap. Instalasi dibatalkan."
        input_dbname=${tmp_in:-$input_dbname}

        read -r -p "Masukkan username database [$input_dbuser]: " tmp_in \
            || die "Input berakhir (EOF) sebelum konfigurasi lengkap. Instalasi dibatalkan."
        input_dbuser=${tmp_in:-$input_dbuser}

        read -r -p "Masukkan Prefix Nama Container [$input_prefix]: " tmp_in \
            || die "Input berakhir (EOF) sebelum konfigurasi lengkap. Instalasi dibatalkan."
        input_prefix=${tmp_in:-$input_prefix}

        read -r -sp "Masukkan Cloudflare Tunnel Token (Kosongkan jika tidak pakai): " tmp_in \
            || die "Input berakhir (EOF) sebelum konfigurasi lengkap. Instalasi dibatalkan."
        echo ""
        if [ -n "$tmp_in" ]; then
            input_cf_token="$tmp_in"
            input_cf_paused="false"
        fi

        read -r -p "Masukkan Base URL Aplikasi [$input_baseurl]: " tmp_in \
            || die "Input berakhir (EOF) sebelum konfigurasi lengkap. Instalasi dibatalkan."
        input_baseurl=${tmp_in:-"$input_baseurl"}

        read -r -p "Masukkan Username Admin Baru [$input_admin_user]: " tmp_in \
            || die "Input berakhir (EOF) sebelum konfigurasi lengkap. Instalasi dibatalkan."
        if [ -n "$tmp_in" ]; then
            input_admin_user="$tmp_in"
            admin_user_generated=0
        fi

        echo "---"
        read -r -sp "Masukkan password Redis (Enter = generate otomatis): " input_redispass \
            || die "Input berakhir (EOF) sebelum konfigurasi lengkap. Instalasi dibatalkan."
        echo ""

        while true; do
            read -r -sp "Masukkan password database (Enter = generate otomatis): " input_dbpass \
                || die "Input berakhir (EOF) sebelum konfigurasi lengkap. Instalasi dibatalkan."
            echo ""
            if [ -z "$input_dbpass" ]; then
                break
            fi
            if [ "${#input_dbpass}" -lt 12 ]; then
                echo -e "${RED}Error: Password database manual minimal 12 karakter (atau tekan Enter untuk generate otomatis).${NC}"
                continue
            fi
            read -r -sp "Verifikasi password database: " input_dbpass_verify \
                || die "Input berakhir (EOF) sebelum konfigurasi lengkap. Instalasi dibatalkan."
            echo ""
            if [ "$input_dbpass" != "$input_dbpass_verify" ]; then
                echo -e "${RED}Error: Password database tidak cocok! Silakan ulangi.${NC}"
            else
                break
            fi
        done

        while true; do
            read -r -sp "Masukkan password untuk Admin (Enter = generate otomatis): " input_admin_pass \
                || die "Input berakhir (EOF) sebelum konfigurasi lengkap. Instalasi dibatalkan."
            echo ""
            if [ -z "$input_admin_pass" ]; then
                input_admin_pass=$(generate_human_password)
                admin_pass_generated=1
                info "Password Admin kuat di-generate otomatis."
                break
            fi
            local pw_err
            if ! pw_err=$(validate_admin_password_strength "$input_admin_pass" "$input_admin_user"); then
                echo -e "${RED}Error: ${pw_err}${NC}"
                continue
            fi
            read -r -sp "Verifikasi password Admin: " input_admin_pass_verify \
                || die "Input berakhir (EOF) sebelum konfigurasi lengkap. Instalasi dibatalkan."
            echo ""
            if [ "$input_admin_pass" != "$input_admin_pass_verify" ]; then
                echo -e "${RED}Error: Password Admin tidak cocok! Silakan ulangi.${NC}"
            else
                break
            fi
        done
    fi

    input_baseurl=$(normalize_base_url "$input_baseurl")

    # Tentukan status port host berdasarkan Cloudflare Tunnel:
    # - Jika Cloudflare aktif: port host Nginx TIDAK dibuka (COMPOSE_FILE='docker-compose.yml')
    # - Jika Cloudflare nonaktif / dijeda: port host dibuka memakai port bebas hasil alokasi
    local cf_active_install=0 input_port="" compose_file_val=""
    if [ -n "$input_cf_token" ] && [ "$input_cf_paused" != "true" ] && [ "$input_cf_paused" != "1" ]; then
        cf_active_install=1
        compose_file_val="docker-compose.yml"
        input_port="${opt_port:-${existing_app_port:-}}"
    else
        compose_file_val="docker-compose.yml:docker-compose.host-port.yml"
        if [ -n "$opt_port" ]; then
            if is_host_port_in_use "$opt_port" "$existing_nginx"; then
                die "Port host $opt_port sudah dipakai proses/instance lain. Pilih port lain atau kosongkan --port untuk auto-allocation."
            fi
            input_port="$opt_port"
        elif [ -n "$existing_app_port" ] && ! is_host_port_in_use "$existing_app_port" "$existing_nginx"; then
            input_port="$existing_app_port"
        else
            input_port="$preview_port"
            if is_host_port_in_use "$input_port" "$existing_nginx"; then
                input_port=$(allocate_free_port 8080 8999 "$existing_nginx")
            fi
        fi
    fi

    # Auto-generate atau pertahankan DB_PASSWORD agar tidak pernah memakai sandi default/lemah
    if [ -z "$input_dbpass" ]; then
        if [ -n "$existing_dbpass" ]; then
            input_dbpass="$existing_dbpass"
        else
            input_dbpass=$(generate_strong_secret 24)
            db_pass_generated=1
        fi
    fi

    echo -e "\n${YELLOW}Menyimpan konfigurasi...${NC}"
    
    # Validasi ketat identifier proyek, database, user, dan container.
    case "$input_project" in
        ''|[!a-z0-9]*|*[!a-z0-9_-]*)
            die "COMPOSE_PROJECT_NAME harus diawali huruf kecil/angka dan hanya memuat huruf kecil, angka, _ atau -." ;;
    esac
    [ "${#input_project}" -le 50 ] || die "COMPOSE_PROJECT_NAME maksimal 50 karakter."
    case "$input_dbname" in
        ''|[!A-Za-z]*|*[!A-Za-z0-9_+@^-]*)
            die "Nama database harus diawali huruf dan hanya memuat huruf, angka, atau simbol (- _ + @ ^)." ;;
    esac
    [ "${#input_dbname}" -le 54 ] || die "Nama database maksimal 54 karakter (menyisakan ruang <DB>__staging untuk backup)."
    case "$input_dbuser" in
        ''|[!A-Za-z_]*|*[!A-Za-z0-9_]*)
            die "Username database harus berupa identifier (huruf/angka/underscore)." ;;
    esac
    [ "${#input_dbuser}" -le 32 ] || die "Username database maksimal 32 karakter."
    case "$input_prefix" in
        ''|[!A-Za-z0-9]*|*[!A-Za-z0-9_-]*)
            die "Prefix container harus diawali huruf/angka dan hanya memuat huruf, angka, _ atau -." ;;
    esac
    [ "${#input_prefix}" -le 40 ] || die "Prefix container maksimal 40 karakter."
    # Username Admin ikut divalidasi: nilainya disuntikkan ke SQL installer,
    # sedangkan password Admin sudah aman karena di-hash dulu oleh PHP dan
    # tidak pernah dipakai sebagai literal SQL.
    case "$input_admin_user" in
        ''|[!a-zA-Z0-9]*|*[!a-zA-Z0-9_.-]*)
            die "Username Admin harus diawali huruf/angka dan hanya memuat huruf, angka, _, . atau -." ;;
    esac
    [ "${#input_admin_user}" -le 100 ] || die "Username Admin maksimal 100 karakter (batas kolom users.username)."

    # Nilai ditulis sebagai dotenv single-quoted supaya $, spasi, dan # tetap
    # literal dan konsisten dengan nilai yang dibaca CodeIgniter. Kutip tunggal
    # dan baris baru ditolak karena keduanya memutus serialisasi tersebut.
    local nilai
    for nilai in "$input_project" "$input_port" "$input_dbname" "$input_dbuser" "$input_dbpass" \
                 "$input_redispass" "$input_baseurl" "$input_cf_token" \
                 "$input_prefix"; do
        case "$nilai" in
            *\'*) die "Jawaban instalasi memuat kutip tunggal, yang merusak berkas env. Ulangi tanpa karakter itu." ;;
            *$'\n'*|*$'\r'*) die "Jawaban instalasi memuat baris baru, yang merusak berkas env." ;;
        esac
    done

    # Nilai yang tidak ditanyakan installer dibawa maju dari berkas yang ada,
    # supaya menjalankan ulang installer tidak menghapus setelan kapasitas
    # ('tune set') atau rahasia yang sudah dipasang sendiri oleh operator.
    local buffer_pool max_conn fpm_children fpm_start fpm_min_spare fpm_max_spare fpm_max_req fpm_term_timeout kiosk_secret cors_origins intruder_token mysql_root_pass
    buffer_pool=$(env_get "$PROJECT_DIR/.env" DB_BUFFER_POOL)
    max_conn=$(env_get "$PROJECT_DIR/.env" DB_MAX_CONNECTIONS)
    fpm_children=$(env_get "$PROJECT_DIR/.env" PHP_FPM_MAX_CHILDREN)
    fpm_start=$(env_get "$PROJECT_DIR/.env" PHP_FPM_START_SERVERS)
    fpm_min_spare=$(env_get "$PROJECT_DIR/.env" PHP_FPM_MIN_SPARE_SERVERS)
    fpm_max_spare=$(env_get "$PROJECT_DIR/.env" PHP_FPM_MAX_SPARE_SERVERS)
    fpm_max_req=$(env_get "$PROJECT_DIR/.env" PHP_FPM_MAX_REQUESTS)
    fpm_term_timeout=$(env_get "$PROJECT_DIR/.env" PHP_FPM_REQUEST_TERMINATE_TIMEOUT)
    if [ -z "$input_redispass" ]; then
        input_redispass=$(env_get "$PROJECT_DIR/.env" REDIS_PASSWORD)
        if [ -z "$input_redispass" ]; then
            if command -v openssl >/dev/null 2>&1; then
                input_redispass=$(openssl rand -hex 24)
            else
                input_redispass=$(tr -dc a-f0-9 </dev/urandom | head -c 48)
            fi
        fi
    fi

    mysql_root_pass=$(env_get "$PROJECT_DIR/.env" MYSQL_ROOT_PASSWORD)
    if [ -z "$mysql_root_pass" ]; then
        if command -v openssl >/dev/null 2>&1; then
            mysql_root_pass=$(openssl rand -hex 24)
        else
            mysql_root_pass=$(tr -dc a-f0-9 </dev/urandom | head -c 48)
        fi
        while [ "$mysql_root_pass" = "$input_dbpass" ]; do
            mysql_root_pass="${mysql_root_pass}r"
        done
    fi
    [ -z "$buffer_pool" ] || validate_tune_kv DB_BUFFER_POOL "$buffer_pool" " lama"
    [ -z "$max_conn" ] || validate_tune_kv DB_MAX_CONNECTIONS "$max_conn" " lama"
    [ -z "$fpm_children" ] || validate_tune_kv PHP_FPM_MAX_CHILDREN "$fpm_children" " lama"
    [ -z "$fpm_start" ] || validate_tune_kv PHP_FPM_START_SERVERS "$fpm_start" " lama"
    [ -z "$fpm_min_spare" ] || validate_tune_kv PHP_FPM_MIN_SPARE_SERVERS "$fpm_min_spare" " lama"
    [ -z "$fpm_max_spare" ] || validate_tune_kv PHP_FPM_MAX_SPARE_SERVERS "$fpm_max_spare" " lama"
    [ -z "$fpm_max_req" ] || validate_tune_kv PHP_FPM_MAX_REQUESTS "$fpm_max_req" " lama"
    [ -z "$fpm_term_timeout" ] || validate_tune_kv PHP_FPM_REQUEST_TERMINATE_TIMEOUT "$fpm_term_timeout" " lama"
    kiosk_secret=$(env_get "$PROJECT_DIR/src/.env" KIOSK_APP_SECRET)
    cors_origins=$(env_get "$PROJECT_DIR/src/.env" CORS_ALLOWED_ORIGINS)
    cors_origins=${cors_origins:-https://appassets.androidplatform.net}

    for nilai in "$buffer_pool" "$max_conn" "$fpm_children" "$fpm_start" "$fpm_min_spare" \
                 "$fpm_max_spare" "$fpm_max_req" "$fpm_term_timeout" \
                 "$kiosk_secret" "$cors_origins" "$mysql_root_pass" "$input_redispass"; do
        case "$nilai" in
            *\'*) die "Konfigurasi lama memuat kutip tunggal dan tidak dapat diserialisasi aman. Perbaiki berkas env lalu ulangi." ;;
            *$'\n'*|*$'\r'*) die "Konfigurasi lama memuat baris baru dan tidak dapat dipertahankan." ;;
        esac
    done

    # Token honeypot, unik per pemasangan. Nilai lama dipertahankan supaya
    # halaman 403/404 yang sudah disulih tidak berubah tanpa alasan.
    intruder_token=$(env_get "$PROJECT_DIR/src/.env" INTRUDER_TOKEN)
    if [ -z "$intruder_token" ]; then
        if command -v openssl >/dev/null 2>&1; then
            intruder_token=$(openssl rand -hex 32)
        else
            intruder_token=$(tr -dc a-f0-9 </dev/urandom | head -c 64)
        fi
    fi
    case "$intruder_token" in
        *\'*|*$'\n'*|*$'\r'*) die "INTRUDER_TOKEN lama tidak dapat diserialisasi aman." ;;
    esac

    backup_service_secret=$(env_get "$PROJECT_DIR/.env" BACKUP_SERVICE_SECRET)
    if [ -z "$backup_service_secret" ]; then
        if command -v openssl >/dev/null 2>&1; then
            backup_service_secret=$(openssl rand -hex 32)
        else
            backup_service_secret=$(tr -dc a-f0-9 </dev/urandom | head -c 64)
        fi
    fi
    case "$backup_service_secret" in
        *\'*|*$'\n'*|*$'\r'*) die "BACKUP_SERVICE_SECRET lama tidak dapat diserialisasi aman." ;;
    esac

    # ── Berkas env DITULIS UTUH, bukan disalin lalu ditambal sed ─────────
    # Pola lama menyalin .env.example dan src/env lalu menjalankan sed per
    # kunci. Itu punya dua mode gagal yang sama-sama diam:
    #
    #   1. src/env memuat enam kunci dua kali (cache.handler, cache.redis.*,
    #      redis.*). sed mengganti SETIAP baris yang cocok, jadi src/.env
    #      hasilnya memuat kunci yang sama dua kali dalam keadaan aktif, dan
    #      nilai mana yang menang bergantung urutan baris.
    #
    #   2. session.savePath ditulis eksplisit tanpa '?auth=', padahal
    #      Config/Session.php hanya merakit savePath berpassword ketika kunci
    #      itu TIDAK ada. Akibatnya RedisHandler menyambung lalu melewati
    #      auth(), dan permintaan pertama mati dengan 'NOAUTH Authentication
    #      required' yang tidak menyebut-nyebut installer.
    #
    # Kedua berkas dirakit di temporary file pada filesystem yang sama, lalu
    # di-rename secara atomik. Mount ./src adalah mount DIREKTORI, sehingga
    # container tetap melihat src/.env baru setelah rename.
    local root_env_tmp app_env_tmp
    root_env_tmp=$(mktemp "$PROJECT_DIR/.env.tmp.XXXXXX") \
        || die "Gagal membuat temporary file untuk .env akar."

    cat > "$root_env_tmp" <<EOF
# Dibuat oleh 'cbt.sh install'. Jangan diedit sambil container berjalan.
# Berkas ini dibaca docker-compose untuk interpolasi \${...}.
#
# Rahasia tingkat aplikasi TIDAK ditaruh di sini. docker-compose hanya
# menyuntikkan DB_* dan REDIS_* ke container php, jadi INTRUDER_TOKEN,
# CORS_ALLOWED_ORIGINS, dan KIOSK_APP_SECRET hanya berarti kalau ditulis di
# src/.env, tempat CodeIgniter membacanya.

# ── Identitas Instance & Port Host ──────────────────────────
COMPOSE_PROJECT_NAME='$input_project'
COMPOSE_FILE='$compose_file_val'
APP_PORT='$input_port'

# ── Database ────────────────────────────────────────────────
DB_HOST='${input_prefix}_mariadb'
DB_PORT=3306
DB_DATABASE='$input_dbname'
DB_USERNAME='$input_dbuser'
DB_PASSWORD='$input_dbpass'
MYSQL_ROOT_PASSWORD='$mysql_root_pass'

# Kosong = 512M buffer pool dan 500 koneksi.
DB_BUFFER_POOL='$buffer_pool'
DB_MAX_CONNECTIONS='$max_conn'

# ── Redis ───────────────────────────────────────────────────
# Nilai ini disuntikkan ke container php; Config/Cache.php dan
# Config/Session.php membacanya dari sana. JANGAN menulis ulang di src/.env:
# dua sumber untuk nilai yang sama akan menyimpang diam-diam.
REDIS_HOST='${input_prefix}_redis'
REDIS_PORT=6379
REDIS_PASSWORD='$input_redispass'

# Kosong = 4x jumlah core, dirender entrypoint saat container start.
PHP_FPM_MAX_CHILDREN='$fpm_children'
PHP_FPM_START_SERVERS='$fpm_start'
PHP_FPM_MIN_SPARE_SERVERS='$fpm_min_spare'
PHP_FPM_MAX_SPARE_SERVERS='$fpm_max_spare'
PHP_FPM_MAX_REQUESTS='$fpm_max_req'
PHP_FPM_REQUEST_TERMINATE_TIMEOUT='$fpm_term_timeout'

# ── Cloudflare Tunnel (opsional) ────────────────────────────
CF_TUNNEL_TOKEN='$input_cf_token'
CF_TUNNEL_PAUSED='$input_cf_paused'

# ── Backup Sidecar IPC Secret ───────────────────────────────
BACKUP_SERVICE_SECRET='$backup_service_secret'

# ── Nama container ──────────────────────────────────────────
CONTAINER_NGINX='${input_prefix}_nginx'
CONTAINER_PHP='${input_prefix}_php'
CONTAINER_WEBSOCKET='${input_prefix}_websocket'
CONTAINER_CLOUDFLARED='${input_prefix}_cloudflared'
CONTAINER_DB='${input_prefix}_mariadb'
CONTAINER_REDIS='${input_prefix}_redis'
EOF
    if [ -f "$PROJECT_DIR/.env" ] && [ "$EUID" -eq 0 ]; then
        chown --reference="$PROJECT_DIR/.env" "$root_env_tmp" \
            || { rm -f "$root_env_tmp"; die "Gagal mempertahankan owner .env akar."; }
    fi
    chmod 600 "$root_env_tmp" \
        || { rm -f "$root_env_tmp"; die "Gagal mengamankan izin .env ke mode 0600."; }
    mv -f "$root_env_tmp" "$PROJECT_DIR/.env" \
        || { rm -f "$root_env_tmp"; die "Gagal memasang .env akar."; }
    ok "✓ .env (akar) ditulis dengan izin 0600."

    app_env_tmp=$(mktemp "$PROJECT_DIR/src/.env.tmp.XXXXXX") \
        || die "Gagal membuat temporary file untuk src/.env."
    cat > "$app_env_tmp" <<EOF
# Dibuat oleh 'cbt.sh install'.
# Rujukan lengkap semua kunci yang dikenali aplikasi ada di src/env, yang
# seluruhnya berkomentar dan sengaja tidak dipakai sebagai bahan salinan.
#
# Kunci Redis SENGAJA tidak ada di sini. docker-compose menyuntikkan
# REDIS_HOST, REDIS_PORT, dan REDIS_PASSWORD ke container dari .env akar,
# lalu Config/Cache.php dan Config/Session.php membacanya dari sana.
# Menulis session.savePath di sini akan mematikan perakitan savePath
# berpassword di Config/Session.php dan membuat sesi gagal dengan NOAUTH.
#
# database.default.* HARUS ada: CodeIgniter tidak memetakan DB_HOST dan
# kawan-kawan ke kunci ini, jadi tanpa baris berikut aplikasi menyambung ke
# localhost.

app.baseURL = '$input_baseurl'

database.default.hostname = '${input_prefix}_mariadb'
database.default.port = 3306
database.default.database = '$input_dbname'
database.default.username = '$input_dbuser'
database.default.password = '$input_dbpass'

# Dibaca IntruderReportController lewat env(). Halaman honeypot 403/404
# disajikan nginx sebagai berkas statis dan tidak bisa membaca berkas ini,
# jadi nilainya disulihkan ke sana oleh installer.
INTRUDER_TOKEN='$intruder_token'

# Origin yang diizinkan untuk bundled UI kiosk (WebView lokal).
CORS_ALLOWED_ORIGINS='$cors_origins'

# Opsional. Kosong berarti lapisan ini dilewati, bukan galat.
KIOSK_APP_SECRET='$kiosk_secret'

INSTALLER_LOCKED=true
EOF
    if [ -f "$PROJECT_DIR/src/.env" ] && [ "$EUID" -eq 0 ]; then
        chown --reference="$PROJECT_DIR/src/.env" "$app_env_tmp" \
            || { rm -f "$app_env_tmp"; die "Gagal mempertahankan owner src/.env."; }
    fi
    chmod 600 "$app_env_tmp" \
        || { rm -f "$app_env_tmp"; die "Gagal mengamankan izin src/.env ke mode 0600."; }
    mv -f "$app_env_tmp" "$PROJECT_DIR/src/.env" \
        || { rm -f "$app_env_tmp"; die "Gagal memasang src/.env."; }
    ok "✓ src/.env ditulis di host dengan izin 0600."

    # Template yang dilacak Git tidak boleh memuat state deployment. Buat salinan
    # runtime terabaikan lalu sulih token hanya di sana; docker-compose memasang
    # direktori ini sebagai document root nginx.
    local runtime_html berkas tmp_honeypot
    runtime_html="$PROJECT_DIR/.runtime/nginx/html"
    rm -rf "$runtime_html"
    mkdir -p "$runtime_html" \
        || die "Gagal membuat direktori runtime nginx."
    cp -a "$PROJECT_DIR/docker/nginx/html/." "$runtime_html/" \
        || die "Gagal menyalin template halaman nginx."
    for berkas in "$runtime_html/errors/403.html" "$runtime_html/errors/404.html"; do
        [ -f "$berkas" ] || continue
        tmp_honeypot=$(mktemp "${berkas}.tmp.XXXXXX") \
            || die "Gagal membuat temporary halaman honeypot."
        # & dan \ adalah metakarakter sisi pengganti sed; token yang ditulis
        # operator di env lama bisa memuat keduanya, jadi keduanya di-escape
        # sebelum interpolasi. Pencarian tidak perlu escape: '[' dan '\'''
        # berada di luar kelompok karaktermu.
        local sed_token
        sed_token=$(printf '%s' "$intruder_token" | sed -e 's/[\\&]/\\&/g')
        # Pattern dijepit ke baris 'var TOKEN = ...;' saja: '[^']*' polos
        # juga mencocokkan bagian lain berkas yang memuat kutip, dan bracket
        # expression '[^']' selalu bisa mencocokkan baris lain secara tidak
        # sengaja. Substitusi diverifikasi: token yang gagal disulih membuat
        # honeypot 403/404 diam-diam memakai token template yang salah.
        sed "/var TOKEN = /s|var TOKEN = '[^']*';|var TOKEN = '${sed_token}';|" "$berkas" > "$tmp_honeypot" \
            || { rm -f "$tmp_honeypot"; die "Gagal menyulih token honeypot."; }
        if ! grep -qF "var TOKEN = '${intruder_token}';" "$tmp_honeypot"; then
            rm -f "$tmp_honeypot"
            die "Pola 'var TOKEN' tidak ditemukan di $(basename "$berkas"); token honeypot tidak tersulih."
        fi
        mv -f "$tmp_honeypot" "$berkas" \
            || { rm -f "$tmp_honeypot"; die "Gagal memasang halaman honeypot runtime."; }
    done
    ok "✓ Halaman 403/404 runtime dibuat tanpa mengubah template Git."

    # Muat ulang .env supaya nama container yang baru ditulis dikenali skrip.
    # load_env dipakai, bukan 'export $(... | xargs)': xargs memecah kata dan
    # memproses kutip, jadi sandi yang memuat spasi terpotong diam-diam dan
    # sisa katanya berubah menjadi nama variabel yang ikut diekspor.
    load_env "$PROJECT_DIR/.env" || warn "Gagal memuat ulang .env sesudah ditulis."
    PHP_CONTAINER="${CONTAINER_PHP:-${input_prefix}_php}"
    DB_CONTAINER="${CONTAINER_DB:-${input_prefix}_mariadb}"
    NGINX_CONTAINER="${CONTAINER_NGINX:-${input_prefix}_nginx}"
    REDIS_CONTAINER="${CONTAINER_REDIS:-${input_prefix}_redis}"
    WEBSOCKET_CONTAINER="${CONTAINER_WEBSOCKET:-${input_prefix}_websocket}"
    IMPORT_WORKER_CONTAINER="${PHP_CONTAINER}_import_worker"
    
    echo -e "${GREEN}✓ Konfigurasi database berhasil disimpan.${NC}"
    
    echo -e "\n${YELLOW}Memulai Container Layanan (membangun ulang jika perlu)...${NC}"
    ensure_host_mountpoints
    cd "$PROJECT_DIR"
    if ! cbt_compose up -d --build --remove-orphans; then
        echo -e "${RED}Error: Compose gagal berjalan! Cek log di atas untuk detailnya.${NC}"
        install_failed=1
        # Jangan 'exit': ringkasan container, pesan status, dan lock installer
        # tetap harus dijalankan agar operator tidak menduga instalasi gagal
        # total saat sebenarnya hanya langkah 'compose up' ini yang gagal.
        warn "Langkah compose up gagal; langkah migrasi dilewati."
    fi
    if ! ensure_cloudflare_state; then
        install_failed=1
        warn "Instalasi dilanjutkan, tetapi status Cloudflare Tunnel perlu diperiksa manual."
    fi
    
    echo -e "\n${YELLOW}Menunggu Database siap...${NC}"
    # 'condition: service_healthy' tidak dijamin ditegakkan compose v1 /
    # podman-compose, jadi kesiapan database diverifikasi langsung di sini.
    # Tanpa ini, 'php spark migrate' atau INSERT admin berikutnya bisa gagal
    # dan menyalahkan langkah yang salah. Timeout 120 detik, lalu lanjut saja:
    # langkah migrasi punya pelaporan gagalnya sendiri.
    local db_ready=0 db_wait
    for db_wait in $(seq 1 24); do
        # Sandi lewat MYSQL_PWD, bukan -p: argumen proses terbaca lewat 'ps'
        # di dalam container (pola db_exec_root di berkas yang sama).
        if cbt_ctl exec -e MYSQL_PWD="$mysql_root_pass" "$DB_CONTAINER" \
            mariadb-admin --protocol=tcp -uroot ping >/dev/null 2>&1; then
            db_ready=1
            break
        fi
        sleep 5
    done
    if [ "$db_ready" -ne 1 ]; then
        warn "Database belum merespons setelah 120 detik; langkah migrasi mungkin gagal."
    else
        ok "Database siap."

        # Volume mariadb_data bertahan lintas 'compose up', tetapi entrypoint
        # MariaDB hanya menggenapi MYSQL_DATABASE/MYSQL_USER pada volume yang
        # KOSONG. Installer ulang dengan dbname/dbuser baru akan dibiarkan
        # menunjuk database lama yang tidak ada -> 'Unknown database' yang
        # keliru disalahkan pada akun Admin. Karena itu user & database
        # digenapi ulang di sini (idempoten), sementara penurunan versi
        # dbname/prefix memang di luar jangkauan installer.
        if ! db_exec_root -e "CREATE DATABASE IF NOT EXISTS \`$input_dbname\`;"; then
            echo -e "${RED}Error: Gagal memastikan database $input_dbname ada di volume lama!${NC}"
            install_failed=1
        fi
        local sql_dbpass="${input_dbpass//\\/\\\\}"
        local grant_db="${input_dbname//_/\\_}"
        if ! db_exec_root -e "CREATE USER IF NOT EXISTS '$input_dbuser'@'%'
            IDENTIFIED BY '$sql_dbpass';"; then
            echo -e "${RED}Error: Gagal memastikan user database $input_dbuser ada!${NC}"
            install_failed=1
        else
            db_exec_root -e "ALTER USER '$input_dbuser'@'%' IDENTIFIED BY '$sql_dbpass'; GRANT ALL PRIVILEGES ON \`$grant_db\`.* TO '$input_dbuser'@'%'; FLUSH PRIVILEGES;" \
                || { echo -e "${RED}Error: Gagal memberi hak akses $input_dbuser pada $input_dbname!${NC}"; install_failed=1; }
        fi

        # Data volume lama dengan nama database/prefix yang sudah diganti tidak
        # ikut pindah; nyatakan apa adanya supaya kegagalan langkah berikutnya
        # tidak dituduhkan pada akun Admin.
        if db_exec_root -e "USE \`$input_dbname\`; SHOW TABLES;" 2>/dev/null | grep -q .; then
            : # database lama masih berisi tabel; migrasi CodeIgniter akan menaikkan skemanya
        elif db_exec_root -e "SELECT 1 FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = $(sql_quote "$input_dbname");" 2>/dev/null | grep -q 1; then
            info "Database $input_dbname ada tetapi masih kosong; migrasi akan mengisinya."
        fi
    fi
    
    echo -e "\n${YELLOW}Memulai Migrasi Database...${NC}"
    # Dicocokkan utuh terhadap daftar nama, bukan substring terhadap seluruh
    # baris 'ps'. Container cron bernama "${CONTAINER_PHP}_cron", jadi
    # pencocokan substring tetap lolos meski container php justru gagal naik.
    if ! container_is_running "$PHP_CONTAINER"; then
        echo -e "${RED}Error fatal: Container $PHP_CONTAINER gagal berjalan! Cek log container.${NC}"
        install_failed=1
    else
        echo -e "\n${CYAN}🔒 Menyinkronkan .env ke volume container (mode 0640)...${NC}"
        if ! cbt_sync_app_env; then
            echo -e "${RED}Error: Gagal menyinkronkan src/.env ke /var/www/cbt-config/.env di container $PHP_CONTAINER!${NC}"
            install_failed=1
            # Jangan 'exit': EnvironmentGate di aplikasi memblokir boot ketika
            # INSTALLER_LOCKED aktif tapi salinan container tidak terbaca,
            # sehingga ringkasan akhir dengan petunjuk pemulihan wajib dicetak.
            warn "Sinkronisasi .env gagal. Jalankan './scripts/cbt.sh config sync' lalu 'docker restart' setelah penyebabnya diperbaiki."
        fi

        echo -e "${CYAN}Menginstall dependensi Composer dari lockfile...${NC}"
        # Installer harus reproducible: update dependency dilakukan terpisah,
        # direview, diuji, lalu lockfile-nya dikomit. Di deployment hanya install.
        # Tanpa '-i': perintah ini tidak membaca stdin, dan 'exec -i'
        # ikut melahap masukan yang tersisa di terminal.
        if ! cbt_ctl exec --user 33:33 -e COMPOSER_HOME=/tmp/.composer "$PHP_CONTAINER" composer install --no-dev --optimize-autoloader --no-interaction; then
            echo -e "${RED}Error: composer install gagal!${NC}"
            install_failed=1
        fi

        echo -e "${CYAN}Menjalankan 'php spark migrate'...${NC}"
        if ! cbt_ctl exec -e CI_ENVIRONMENT=development --user 33:33 "$PHP_CONTAINER" php spark migrate; then
            echo -e "${RED}Error: Migrasi database gagal!${NC}"
            install_failed=1
        else
            echo -e "${CYAN}Membuat akun Admin awal...${NC}"
            HASHED_ADMIN_PASS=$(echo -n "$input_admin_pass" | cbt_ctl exec -i "$PHP_CONTAINER" php -r "echo password_hash(file_get_contents('php://stdin'), PASSWORD_BCRYPT);")
            
            if [ -z "$HASHED_ADMIN_PASS" ]; then
                echo -e "${RED}Error: Gagal melakukan hash password Admin!${NC}"
                install_failed=1
            else
                # addslashes untuk kutip tunggal saja tidak cukup: MariaDB
                # memperlakukan backslash sebagai karakter escape, jadi
                # username berakhiran '\\' membuat kutip penutupnya ikut
                # ter-escape. Backslash digandakan dulu, baru kutipnya.
                SAFE_ADMIN_USER=$(echo -n "$input_admin_user" | cbt_ctl exec -i "$PHP_CONTAINER" php -r "echo addslashes(str_replace(chr(92), chr(92).chr(92), file_get_contents('php://stdin')));") \
                    || true
                if [ -z "$SAFE_ADMIN_USER" ]; then
                    echo -e "${RED}Error: Gagal menyiapkan username Admin (exec PHP gagal); akun Admin tidak dibuat.${NC}"
                    install_failed=1
                else
                    # Sandi lewat MYSQL_PWD, bukan -p"$pass": argumen proses
                    # terbaca siapa pun lewat 'ps'. Pola ini sudah dipakai
                    # db_exec_root dan run_backup di berkas yang sama.
                    #
                    # ON DUPLICATE KEY UPDATE dipakai karena users.username unik.
                    # Tanpa itu, installer yang dijalankan ulang mati di INSERT dan
                    # melaporkan instalasi gagal padahal seluruh langkah lain
                    # berhasil. Sandi yang baru diketik operator memang harus
                    # berlaku; kalau tidak, mereka mengetik sandi yang diam-diam
                    # tidak berpengaruh lalu gagal login.
                    if cbt_ctl exec -e MYSQL_PWD="$input_dbpass" "$DB_CONTAINER" \
                        mariadb -u "$input_dbuser" "$input_dbname" -e "
                        INSERT INTO users (username, password, role, firstname)
                        VALUES ('$SAFE_ADMIN_USER', '$HASHED_ADMIN_PASS', 'admin', 'Administrator')
                        ON DUPLICATE KEY UPDATE
                            password = '$HASHED_ADMIN_PASS',
                            role     = 'admin';
                    "; then
                        echo -e "\n${GREEN}✅ Migrasi dan Setup Selesai!${NC}"
                        echo -e "\n=== 🛠️ DAFTAR CONTAINER (Project: $input_project) ===\nPHP: $PHP_CONTAINER\nMariaDB: $DB_CONTAINER\nNginx: $NGINX_CONTAINER\nRedis: $REDIS_CONTAINER\nWebSocket: $WEBSOCKET_CONTAINER\nImport Worker: $IMPORT_WORKER_CONTAINER"
                        if [ "$cf_active_install" -eq 1 ]; then
                            echo -e "Port Host: ${GREEN}Tertutup (0 port host; Cloudflare Tunnel aktif)${NC}"
                            print_cloudflare_origin_guide "$NGINX_CONTAINER" "$input_project"
                        else
                            echo -e "Port Host: ${CYAN}${input_port}${NC} (terbuka ke host)"
                        fi
                        echo -e "\n=== 🔐 AKSES LOGIN ADMIN ==="
                        echo -e "URL      : ${CYAN}$input_baseurl${NC}"
                        if [ "$admin_user_generated" -eq 1 ]; then
                            echo -e "Username : ${YELLOW}${BOLD}$input_admin_user${NC}  ${DIM}(dibuat otomatis — simpan sekarang)${NC}"
                            echo -e "           ${DIM}Ingin ubah username superadmin default ini? Jalankan: ./scripts/cbt.sh db rename-admin <username_baru>${NC}"
                        else
                            echo -e "Username : ${BOLD}$input_admin_user${NC}"
                        fi
                        if [ "$admin_pass_generated" -eq 1 ]; then
                            echo -e "Password : ${YELLOW}${BOLD}$input_admin_pass${NC}  ${DIM}(dibuat otomatis — simpan sekarang)${NC}"
                        else
                            echo -e "Password : ${DIM}(sesuai sandi yang Anda masukkan)${NC}"
                        fi
                        if [ "$db_pass_generated" -eq 1 ]; then
                            echo -e "${DIM}Info: Identitas instance, nama DB (huruf+angka+simbol), user DB, Root MariaDB, Redis, & token keamanan dibangkitkan acak dan disimpan di .env (mode 0600).${NC}"
                        fi
                    else
                        echo -e "${RED}Error: Gagal membuat akun Admin di database!${NC}"
                        install_failed=1
                    fi
                fi
            fi
        fi
    fi
    if [ "$install_failed" -ne 0 ]; then
        echo -e "\n${RED}${BOLD}INSTALASI TIDAK SELESAI.${NC} ${RED}Baca pesan galat di atas sebelum memakai sistem ini.${NC}"
        # .env akar dan src/.env (berisi INSTALLER_LOCKED=true) sudah tertulis
        # sebelum titik-titik gagal di atas. Tanpa ini, instalasi separuh-
        # terpasang lolos 'need_env' (kunci CONTAINER_* memang sudah ada) dan
        # semua perintah lain ('docker status', 'app shell', dst.) memperlakukan
        # deployment itu sebagai "terkonfigurasi". Membuka lock memaksa
        # gerbang instalasi 503 di public/index.php tetap aktif sampai installer
        # dijalankan ulang sampai tuntas; installer yang berhasil menulis ulang
        # src/.env utuh dengan lock=true lagi.
        if [ -f "$PROJECT_DIR/src/.env" ]; then
            env_file_set "$PROJECT_DIR/src/.env" INSTALLER_LOCKED false plain \
                || warn "Gagal membuka INSTALLER_LOCKED di src/.env; perbaiki manual sebelum memakai sistem."
        fi
    fi
    if [ "$install_mode" != "auto" ] && [ -t 0 ]; then
        pause
    fi
    set -euo pipefail
    return "$install_failed"
}

# 6. Testing
do_test_k6() {
    local vus="${1:-50}" turl="${2:-http://localhost:8080}" tid="${3:-1}"
    cd "$PROJECT_DIR"
    if command -v k6 >/dev/null 2>&1; then
        BASE_URL="$turl" TEST_ID="$tid" k6 run --vus "$vus" --duration 2m scripts/k6_exam_simulation.js
    else
        # Jalur container ini hanya pengganti kasar: 'container run' TIDAK
        # menjamin k6 versi sama dengan k6 host, dan '--net=host' tidak
        # berarti apa-apa di rootless/podman tanpa slirp4netns passthrough.
        # Angka hasilnya bisa menyimpang antar platform; perlakukan sebagai
        # indikatif, bukan pembanding antar mesin.
        cbt_ctl run --rm -i --net=host -e BASE_URL="$turl" -e TEST_ID="$tid" \
            -v "$PROJECT_DIR/scripts:/scripts" docker.io/grafana/k6 run --vus "$vus" --duration 2m /scripts/k6_exam_simulation.js
    fi
}

# --- Main Interactive Menu ---
menu_group() {
    local group="$1" entry g n fn danger desc title hint
    title=$(menu_group_label "$group")
    hint=$(menu_group_hint "$group")
    while true; do
        print_header
        printf '\n  %b%s%b\n' "$BOLD" "$title" "$NC"
        printf '  %b%s%b\n' "$DIM" "$hint" "$NC"
        print_rule
        local -a names=() fns=() dangers=()
        local i=1
        for entry in "${CMD[@]}"; do
            IFS='|' read -r g n fn danger desc <<< "$entry"
            [ "$g" = "$group" ] || continue
            names+=("$n"); fns+=("$fn"); dangers+=("$danger")
            if [ "$danger" = "1" ]; then
                printf '  %b[%02d]  %-17s  %s%b\n' "$RED" "$i" "$n" "$desc" "$NC"
            else
                printf '  %b[%02d]%b  %b%-17s%b  %s\n' "$CYAN" "$i" "$NC" "$BOLD" "$n" "$NC" "$desc"
            fi
            i=$((i + 1))
        done
        print_rule
        printf '  %b[00]%b  Kembali ke menu utama\n\n' "$DIM" "$NC"
        read -r -p "  Pilih menu › " pick
        case "$pick" in 0|00) return 0 ;; esac
        if [[ "$pick" =~ ^[0-9]+$ ]] && [ "$pick" -ge 1 ] && [ "$pick" -lt "$i" ]; then
            local idx=$((pick - 1))
            printf '\n'
            run_entry "${fns[$idx]}" "${dangers[$idx]}" "$group ${names[$idx]}"
            pause
        else
            warn "Pilihan tidak valid."; sleep 1
        fi
    done
}

main_menu() {
    local entry g n fn danger desc display
    while true; do
        print_header
        local -a kinds=() labels=() fns=() dangers=()
        local i=1 grp
        printf '\n  %bMENU OPERASIONAL%b\n' "$BOLD" "$NC"
        print_rule
        while IFS= read -r grp; do
            kinds+=("group"); labels+=("$grp"); fns+=(""); dangers+=("0")
            display=$(menu_group_label "$grp")
            printf '  %b[%02d]%b  %b%-23s%b  %s\n' \
                "$CYAN" "$i" "$NC" "$BOLD" "$display" "$NC" "$(menu_group_hint "$grp")"
            i=$((i + 1))
        done < <(groups)

        printf '\n  %bAKSI CEPAT%b\n' "$BOLD" "$NC"
        print_rule
        for entry in "${CMD[@]}"; do
            IFS='|' read -r g n fn danger desc <<< "$entry"
            [ -z "$g" ] || continue
            kinds+=("cmd"); labels+=("$n"); fns+=("$fn"); dangers+=("$danger")
            if [ "$danger" = "1" ]; then
                printf '  %b[%02d]  %-23s  %s%b\n' "$RED" "$i" "$n" "$desc" "$NC"
            else
                printf '  %b[%02d]%b  %b%-23s%b  %s\n' "$MAGENTA" "$i" "$NC" "$BOLD" "$n" "$NC" "$desc"
            fi
            i=$((i + 1))
        done
        print_rule
        printf '  %b[00]%b  Keluar\n\n' "$DIM" "$NC"
        read -r -p "  Pilih menu › " pick
        case "$pick" in 0|00) ok "Selesai."; exit 0 ;; esac
        if [[ "$pick" =~ ^[0-9]+$ ]] && [ "$pick" -ge 1 ] && [ "$pick" -lt "$i" ]; then
            local idx=$((pick - 1))
            if [ "${kinds[$idx]}" = "group" ]; then
                menu_group "${labels[$idx]}"
            else
                printf '\n'
                # Jalankan langsung agar `set -e` tetap aktif di dalam handler.
                # Lebih aman menutup menu saat gagal daripada meneruskan langkah
                # berikutnya dan mencetak status sukses yang keliru.
                run_entry "${fns[$idx]}" "${dangers[$idx]}" "${labels[$idx]}"
                pause
            fi
        else
            warn "Pilihan tidak valid."; sleep 1
        fi
    done
}

# --- Argument Parser ---
do_help() {
    # Output dirakit dulu ke variabel, lalu dicetak SEKALI. `cbt.sh help | head -5`
    # menutup pipa lebih awal; printf bare yang kena EPIPE lalu mati karena
    # 'set -e' (status 141) akan memotong daftar di tengah. Menulisnya sekali
    # dari variabel membuat paling banyak satu tulisan yang gagal, dan
    # kegagalannya ditelan dengan sengaja karena pipa yang menutup lebih awal
    # bukan kesalahan help.
    local help_out=""
    help_out+=$(printf '%b\n' "${CYAN}${BOLD}CBT-MF CLI Helper${NC}")$'\n'
    help_out+="Pemakaian: ./scripts/cbt.sh [grup] <perintah> [argumen]"$'\n'
    help_out+="Tanpa argumen, menu interaktif akan terbuka."$'\n'$'\n'
    local entry g n fn danger desc last=""
    for entry in "${CMD[@]}"; do
        IFS='|' read -r g n fn danger desc <<< "$entry"
        if [ "$g" != "$last" ]; then
            help_out+=$'\n'
            if [ -n "$g" ]; then
                help_out+=$(printf '%b\n' "${BOLD}${g}${NC}")$'\n'
            else
                help_out+=$(printf '%b\n' "${BOLD}umum${NC}")$'\n'
            fi
            last="$g"
        fi
        if [ "$danger" = "1" ]; then
            help_out+=$(printf '  %b%-24s%b %s\n' "$RED" "$n" "$NC" "$desc")$'\n'
        else
            help_out+=$(printf '  %-24s %s\n' "$n" "$desc")$'\n'
        fi
    done
    # Tulisan tunggal terakhir. EPIPE (head -5) ditelan dengan sengaja:
    # pembaca yang menutup pipa lebih awal bukan kesalahan help.
    printf '%s' "$help_out" || return 0
}

dispatch() {
    local entry fn danger
    if [ $# -eq 0 ]; then main_menu; return; fi

    if entry=$(find_cmd "" "$1"); then
        IFS='|' read -r fn danger <<< "$entry"
        local label="$1"; shift
        run_entry "$fn" "$danger" "$label" "$@"
        return
    fi

    if [ $# -lt 2 ]; then
        die "Perintah '$1' butuh subperintah. Lihat: ./scripts/cbt.sh help"
    fi

    if entry=$(find_cmd "$1" "$2"); then
        IFS='|' read -r fn danger <<< "$entry"
        local label="$1 $2"; shift 2
        run_entry "$fn" "$danger" "$label" "$@"
        return
    fi

    die "Perintah tidak dikenal: $1 $2
Lihat daftar lengkap: ./scripts/cbt.sh help"
}

dispatch "$@"
