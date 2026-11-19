#!/usr/bin/env bash
set -euo pipefail

# ==============================================================================
# CBT-MF Windows x64 Portable Release Packager
#
# Menghasilkan 1 paket .zip portable Windows x64 di dist/ berisi:
#   - cbt-server.exe  (Go HTTP/FastCGI/WS Proxy + Supervisor + Localhost Panel)
#   - runtime/        (MariaDB Win64, Redis 7.x MSYS2, PHP 8.3 NTS + php_redis,
#                      opsional cloudflared.exe, dan salinan template errors/)
#   - src/            (Aplikasi CBT + vendor/ tanpa .env/data runtime)
#   - README-WINDOWS.txt
#
# Tanpa mengubah alur Linux Docker, Android APK, Railway, maupun kode src/.
# ==============================================================================

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
LAUNCHER_DIR="${ROOT_DIR}/windows-launcher"
DIST_DIR="${ROOT_DIR}/dist"
CACHE_DIR="${ROOT_DIR}/.windows-build/cache"
GO_DOCKER_IMAGE="${GO_DOCKER_IMAGE:-golang:1.23-alpine}"

# ── Pinned Windows Runtime Artifacts & Verified SHA-256 Checksums ─────────────
MARIADB_VERSION="${MARIADB_VERSION:-10.11.11}"
MARIADB_URL="${MARIADB_URL:-https://archive.mariadb.org/mariadb-${MARIADB_VERSION}/winx64-packages/mariadb-${MARIADB_VERSION}-winx64.zip}"
MARIADB_SHA256="${MARIADB_SHA256:-4022b09adebf016240590c5336eb4972288c205d2a120f33dc62bea342b4ddbf}"

REDIS_VERSION="${REDIS_VERSION:-7.4.11}"
REDIS_URL="${REDIS_URL:-https://github.com/redis-windows/redis-windows/releases/download/${REDIS_VERSION}/Redis-${REDIS_VERSION}-Windows-x64-msys2.zip}"
REDIS_SHA256="${REDIS_SHA256:-ec629971d76756dd040204297f1a92f43848e7a5f4862d39426beeafcca2a2a9}"

PHP_VERSION="${PHP_VERSION:-8.3.36-1}"
PHP_URL="${PHP_URL:-https://downloads.php.net/~windows/releases/archives/php-${PHP_VERSION}-nts-Win32-vs16-x64.zip}"
PHP_SHA256="${PHP_SHA256:-1a097d52b7a68622cdc723073b61cc70caf79c941218ff65b2d8441dbc6b10d4}"

PHPREDIS_VERSION="${PHPREDIS_VERSION:-6.3.0}"
PHPREDIS_URL="${PHPREDIS_URL:-https://downloads.php.net/~windows/pecl/releases/redis/${PHPREDIS_VERSION}/php_redis-${PHPREDIS_VERSION}-8.3-nts-vs16-x64.zip}"
PHPREDIS_SHA256="${PHPREDIS_SHA256:-519fc1bdf54323d3ab08443c66f77e783d314c13b532e27cc8b390def7f81b60}"

CLOUDFLARED_VERSION="${CLOUDFLARED_VERSION:-2026.11.1}"
CLOUDFLARED_URL="${CLOUDFLARED_URL:-https://github.com/cloudflare/cloudflared/releases/download/${CLOUDFLARED_VERSION}/cloudflared-windows-amd64.exe}"
CLOUDFLARED_SHA256="${CLOUDFLARED_SHA256:-341deda3db5ec498a0482254d6c38c0b7cf01a30c37bb5dd95d2216d08955e35}"

VERSION=""
OUT_ZIP=""
SKIP_RUNTIME=0
NO_CLOUDFLARED=0
ONLY_BINARY=0

usage() {
  cat <<'EOF'
Penggunaan:
  bash scripts/build-windows-release.sh [opsi]

Opsi:
  --version <ver>     Label versi rilis (default: git describe / tanggal)
  --out <file.zip>    Path output file .zip (default: dist/cbt-windows-portable-<ver>-x64.zip)
  --cache-dir <dir>   Folder cache unduhan runtime (default: .windows-build/cache)
  --no-cloudflared    Jangan sertakan cloudflared.exe opsional
  --skip-runtime      Lewati unduhan runtime/ (hanya untuk dry-run pengemasan)
  --only-binary       Hanya cross-compile dist/cbt-server.exe tanpa membuat .zip
  -h, --help          Tampilkan bantuan ini
EOF
}

while [[ $# -gt 0 ]]; do
  case "$1" in
    --version)        VERSION="${2:?}"; shift 2 ;;
    --out)            OUT_ZIP="${2:?}"; shift 2 ;;
    --cache-dir)      CACHE_DIR="${2:?}"; shift 2 ;;
    --no-cloudflared) NO_CLOUDFLARED=1; shift ;;
    --skip-runtime)   SKIP_RUNTIME=1; shift ;;
    --only-binary)    ONLY_BINARY=1; shift ;;
    -h|--help)        usage; exit 0 ;;
    *)                echo "Opsi tidak dikenal: $1" >&2; usage; exit 1 ;;
  esac
done

if [[ -z "$VERSION" ]]; then
  VERSION="$(git -C "$ROOT_DIR" describe --tags --always --dirty 2>/dev/null || date +%Y.%m.%d)"
fi
if [[ -z "$OUT_ZIP" ]]; then
  OUT_ZIP="${DIST_DIR}/cbt-windows-portable-${VERSION}-x64.zip"
fi

log() { printf '[build-win] %s\n' "$*"; }
die() { printf '[build-win] ERROR: %s\n' "$*" >&2; exit 1; }

require_cmd() {
  command -v "$1" >/dev/null 2>&1 || die "Perintah wajib tidak ditemukan: $1"
}

verify_sha256() {
  local file="$1"
  local expected="$2"
  local actual
  actual="$(sha256sum "$file" | awk '{print tolower($1)}')"
  expected="$(printf '%s' "$expected" | tr '[:upper:]' '[:lower:]')"
  if [[ "$actual" != "$expected" ]]; then
    die "SHA-256 tidak cocok untuk $(basename "$file")!
  expected: ${expected}
  actual:   ${actual}"
  fi
}

download_verified() {
  local url="$1"
  local expected_sha="$2"
  local dest="$3"
  local tmp="${dest}.part"

  mkdir -p "$(dirname "$dest")"
  if [[ -f "$dest" ]]; then
    local current_sha
    current_sha="$(sha256sum "$dest" | awk '{print tolower($1)}')"
    if [[ "$current_sha" == "$(printf '%s' "$expected_sha" | tr '[:upper:]' '[:lower:]')" ]]; then
      log "Cache valid (SHA-256 OK): $(basename "$dest")"
      return 0
    fi
    log "Cache korup/usang untuk $(basename "$dest"), mengunduh ulang..."
    rm -f "$dest"
  fi

  log "Mengunduh $(basename "$dest") ..."
  curl -fSL --retry 3 --retry-delay 2 -o "$tmp" "$url" || { rm -f "$tmp"; die "Gagal mengunduh $url"; }
  verify_sha256 "$tmp" "$expected_sha"
  mv -f "$tmp" "$dest"
  log "SHA-256 terverifikasi: $(basename "$dest")"
}

build_binary() {
  local out_exe="$1"
  mkdir -p "$(dirname "$out_exe")"
  local ldflags="-s -w -X main.BuildVersion=${VERSION}"

  if command -v go >/dev/null 2>&1; then
    log "Cross-compile cbt-server.exe menggunakan Go lokal ($(go version))..."
    (
      cd "$LAUNCHER_DIR"
      CGO_ENABLED=0 GOOS=windows GOARCH=amd64 \
        go build -trimpath -ldflags="$ldflags" -o "$out_exe" ./cmd/cbt-server
    )
  elif command -v docker >/dev/null 2>&1; then
    log "Cross-compile cbt-server.exe menggunakan container ${GO_DOCKER_IMAGE}..."
    local out_dir out_name
    out_dir="$(cd "$(dirname "$out_exe")" && pwd)"
    out_name="$(basename "$out_exe")"
    docker run --rm \
      -u "$(id -u):$(id -g)" \
      -e HOME=/tmp \
      -e GOCACHE=/tmp/gocache \
      -e CGO_ENABLED=0 \
      -e GOOS=windows \
      -e GOARCH=amd64 \
      -v "${LAUNCHER_DIR}:/src:ro" \
      -v "${out_dir}:/out" \
      -w /src \
      "$GO_DOCKER_IMAGE" \
      go build -trimpath -ldflags="$ldflags" -o "/out/${out_name}" ./cmd/cbt-server
  else
    die "Dibutuhkan 'go' lokal atau 'docker' untuk cross-compile cbt-server.exe."
  fi

  [[ -s "$out_exe" ]] || die "Output binary kosong: $out_exe"
  log "cbt-server.exe selesai ($(du -h "$out_exe" | awk '{print $1}'))"
}

# ── Step 1: Build cbt-server.exe ──────────────────────────────────────────────
mkdir -p "$DIST_DIR"

if [[ "$ONLY_BINARY" -eq 1 ]]; then
  build_binary "${DIST_DIR}/cbt-server.exe"
  sha256sum "${DIST_DIR}/cbt-server.exe" > "${DIST_DIR}/cbt-server.exe.sha256"
  log "Selesai (--only-binary): ${DIST_DIR}/cbt-server.exe"
  exit 0
fi

require_cmd zip
require_cmd unzip
require_cmd sha256sum
if [[ "$SKIP_RUNTIME" -eq 0 ]]; then
  require_cmd curl
fi

STAGE_DIR="$(mktemp -d "${ROOT_DIR}/.windows-build/stage.XXXXXX" 2>/dev/null || mktemp -d)"
cleanup() { rm -rf "$STAGE_DIR"; }
trap cleanup EXIT

PKG_ROOT="${STAGE_DIR}/cbt-windows-portable"
mkdir -p "${PKG_ROOT}/runtime/errors" "${PKG_ROOT}/src"

build_binary "${PKG_ROOT}/cbt-server.exe"

# ── Step 2: Copy Error Templates (read-only from docker/nginx/html/errors) ────
if [[ -d "${ROOT_DIR}/docker/nginx/html/errors" ]]; then
  cp -a "${ROOT_DIR}/docker/nginx/html/errors/." "${PKG_ROOT}/runtime/errors/"
fi

# ── Step 3: Download & Verify Pinned Windows Runtimes ─────────────────────────
if [[ "$SKIP_RUNTIME" -eq 0 ]]; then
  mkdir -p "$CACHE_DIR"

  mariadb_zip="${CACHE_DIR}/mariadb-${MARIADB_VERSION}-winx64.zip"
  redis_zip="${CACHE_DIR}/Redis-${REDIS_VERSION}-Windows-x64-msys2.zip"
  php_zip="${CACHE_DIR}/php-${PHP_VERSION}-nts-Win32-vs16-x64.zip"
  phpredis_zip="${CACHE_DIR}/php_redis-${PHPREDIS_VERSION}-8.3-nts-vs16-x64.zip"

  download_verified "$MARIADB_URL"  "$MARIADB_SHA256"  "$mariadb_zip"
  download_verified "$REDIS_URL"    "$REDIS_SHA256"    "$redis_zip"
  download_verified "$PHP_URL"      "$PHP_SHA256"      "$php_zip"
  download_verified "$PHPREDIS_URL" "$PHPREDIS_SHA256" "$phpredis_zip"

  # Extract MariaDB & prune dev/test bloat
  log "Mengekstrak MariaDB ${MARIADB_VERSION}..."
  mdb_tmp="${STAGE_DIR}/mdb"
  mkdir -p "$mdb_tmp" "${PKG_ROOT}/runtime/mariadb"
  unzip -q "$mariadb_zip" -d "$mdb_tmp"
  mdb_inner="$(find "$mdb_tmp" -mindepth 1 -maxdepth 1 -type d | head -n 1)"
  cp -a "${mdb_inner}/." "${PKG_ROOT}/runtime/mariadb/"
  rm -rf \
    "${PKG_ROOT}/runtime/mariadb/mysql-test" \
    "${PKG_ROOT}/runtime/mariadb/sql-bench" \
    "${PKG_ROOT}/runtime/mariadb/include"
  find "${PKG_ROOT}/runtime/mariadb" -type f \( -name '*.pdb' -o -name '*.lib' \) -delete

  # Extract Redis 7.x MSYS2
  log "Mengekstrak Redis ${REDIS_VERSION} (MSYS2)..."
  mkdir -p "${PKG_ROOT}/runtime/redis"
  unzip -q "$redis_zip" -d "${PKG_ROOT}/runtime/redis"
  # Flatten if zip contains a single nested directory
  if [[ ! -f "${PKG_ROOT}/runtime/redis/redis-server.exe" ]]; then
    redis_inner="$(find "${PKG_ROOT}/runtime/redis" -mindepth 1 -maxdepth 1 -type d | head -n 1)"
    if [[ -n "$redis_inner" && -f "${redis_inner}/redis-server.exe" ]]; then
      mv "${redis_inner}"/* "${PKG_ROOT}/runtime/redis/"
      rmdir "$redis_inner" 2>/dev/null || true
    fi
  fi
  [[ -f "${PKG_ROOT}/runtime/redis/redis-server.exe" ]] || die "redis-server.exe tidak ditemukan setelah ekstraksi"

  # Extract PHP 8.3 NTS + php_redis.dll
  log "Mengekstrak PHP ${PHP_VERSION} NTS + php_redis ${PHPREDIS_VERSION}..."
  mkdir -p "${PKG_ROOT}/runtime/php"
  unzip -q "$php_zip" -d "${PKG_ROOT}/runtime/php"
  redis_ext_tmp="${STAGE_DIR}/phpredis"
  mkdir -p "$redis_ext_tmp"
  unzip -q "$phpredis_zip" -d "$redis_ext_tmp"
  php_redis_dll="$(find "$redis_ext_tmp" -type f -iname 'php_redis.dll' | head -n 1)"
  [[ -n "$php_redis_dll" ]] || die "php_redis.dll tidak ditemukan di arsip phpredis"
  mkdir -p "${PKG_ROOT}/runtime/php/ext"
  cp -f "$php_redis_dll" "${PKG_ROOT}/runtime/php/ext/php_redis.dll"
  [[ -f "${PKG_ROOT}/runtime/php/php-cgi.exe" ]] || die "php-cgi.exe tidak ditemukan"

  # Optional cloudflared.exe
  if [[ "$NO_CLOUDFLARED" -eq 0 ]]; then
    cf_bin="${CACHE_DIR}/cloudflared-${CLOUDFLARED_VERSION}-windows-amd64.exe"
    download_verified "$CLOUDFLARED_URL" "$CLOUDFLARED_SHA256" "$cf_bin"
    mkdir -p "${PKG_ROOT}/runtime/cloudflared"
    cp -f "$cf_bin" "${PKG_ROOT}/runtime/cloudflared/cloudflared.exe"
  fi
else
  log "Peringatan: --skip-runtime aktif; folder runtime/ tidak diisi binary Windows."
fi

# ── Step 4: Stage Clean src/ + vendor/ ────────────────────────────────────────
log "Menyalin src/ bersih (tanpa .env, tanpa data runtime)..."
# Anchored './...' excludes are mandatory so GNU tar does NOT strip
# src/public/vendor/ (Bootstrap/Alpine/etc.) or src/app/Views/admin/tests/!
tar -C "${ROOT_DIR}/src" \
  --exclude='./.env' \
  --exclude='./.env.*' \
  --exclude='./writable' \
  --exclude='./public/uploads' \
  --exclude='./public/static' \
  --exclude='./public/ui-bundle' \
  --exclude='./vendor' \
  --exclude='./tests' \
  -cf - . | tar -C "${PKG_ROOT}/src" -xf -

# Integrity assertions on staged src/
[[ -d "${PKG_ROOT}/src/public/vendor/bootstrap" ]] || die "Aset frontend src/public/vendor/bootstrap hilang dari staging!"
[[ -d "${PKG_ROOT}/src/public/vendor/alpinejs" ]] || die "Aset frontend src/public/vendor/alpinejs hilang dari staging!"
[[ -f "${PKG_ROOT}/src/app/Views/admin/tests/index.php" ]] || die "View src/app/Views/admin/tests/index.php hilang dari staging!"
[[ ! -e "${PKG_ROOT}/src/.env" ]] || die "File rahasia src/.env tidak boleh masuk ke paket rilis!"

# Seed empty writable/ & public/uploads/ & static/ & ui-bundle/ skeletons
mkdir -p \
  "${PKG_ROOT}/src/writable/cache" \
  "${PKG_ROOT}/src/writable/session" \
  "${PKG_ROOT}/src/writable/debugbar" \
  "${PKG_ROOT}/src/writable/uploads" \
  "${PKG_ROOT}/src/writable/logs" \
  "${PKG_ROOT}/src/writable/imports/jobs" \
  "${PKG_ROOT}/src/writable/imports/uploads" \
  "${PKG_ROOT}/src/public/uploads/kiosk" \
  "${PKG_ROOT}/src/public/uploads/questions" \
  "${PKG_ROOT}/src/public/static" \
  "${PKG_ROOT}/src/public/ui-bundle"

if [[ -f "${ROOT_DIR}/src/writable/index.html" ]]; then
  cp -f "${ROOT_DIR}/src/writable/index.html" "${PKG_ROOT}/src/writable/index.html"
fi
if [[ -f "${ROOT_DIR}/src/writable/.htaccess" ]]; then
  cp -f "${ROOT_DIR}/src/writable/.htaccess" "${PKG_ROOT}/src/writable/.htaccess"
fi

# Include production vendor/
if [[ -f "${ROOT_DIR}/src/vendor/autoload.php" ]]; then
  log "Menyalin src/vendor/ dari workspace..."
  cp -a "${ROOT_DIR}/src/vendor" "${PKG_ROOT}/src/vendor"
elif command -v composer >/dev/null 2>&1; then
  log "Menjalankan composer install --no-dev di staging src/..."
  composer install --working-dir="${PKG_ROOT}/src" --no-dev --optimize-autoloader --no-interaction --prefer-dist
elif command -v docker >/dev/null 2>&1; then
  log "Menjalankan composer install --no-dev via container composer:2..."
  docker run --rm \
    -u "$(id -u):$(id -g)" \
    -v "${PKG_ROOT}/src:/app" \
    -w /app \
    composer:2 \
    install --no-dev --optimize-autoloader --no-interaction --prefer-dist
else
  die "src/vendor/ tidak ditemukan dan composer/docker tidak tersedia."
fi

# ── Step 5: Write Operator README inside .zip ─────────────────────────────────
cat > "${PKG_ROOT}/README-WINDOWS.txt" <<EOF
CBT-MF Windows Portable x64 (${VERSION})
========================================

Struktur folder:
  cbt-server.exe  - Launcher, Go HTTP/FastCGI/WS Proxy, Supervisor, & Control Panel
  runtime/        - Binary portable MariaDB, Redis 7.x, PHP 8.3 NTS (+ php_redis), opsional cloudflared
  src/            - Kode aplikasi CBT + vendor/ (terpisah dari data/)
  data/           - Dibuat otomatis saat setup (.env, mariadb/, redis/, writable/, uploads/, backups/)

Cara Menjalankan (Pemakaian Pertama):
  1. Ekstrak seluruh isi .zip ke folder permanen (mis. C:\CBT-Server\) — hindari spasi/OneDrive.
  2. Klik ganda cbt-server.exe.
  3. Browser lokal otomatis membuka Control Panel di http://127.0.0.1:9999/
     (Control Panel hanya dapat diakses dari localhost / mesin server ini).
  4. Lengkapi Setup Wizard (Port HTTP, Base URL, Akun Admin CBT, opsional Cloudflare Tunnel).
  5. Setelah setup selesai, CBT berjalan otomatis dan siap diakses melalui Base URL.

Menjalankan sebagai Windows Service (Auto-Start saat Windows menyala):
  Buka Command Prompt / PowerShell sebagai Administrator di folder ini:
    cbt-server.exe service install
    cbt-server.exe service start

  Menghentikan / menghapus service:
    cbt-server.exe service stop
    cbt-server.exe service uninstall

Backup Database Manual:
  Gunakan tombol "Backup Database (.sql)" di http://127.0.0.1:9999/
  atau jalankan: cbt-server.exe backup

Pembaruan Aplikasi (Upgrade src/):
  1. Stop CBT dari Control Panel (atau cbt-server.exe service stop).
  2. Ganti folder src/ (dan/atau cbt-server.exe) dari rilis baru.
  3. Folder data/ (database, redis, .env, writable, uploads) TIDAK tertimpa.
  4. Jalankan ulang cbt-server.exe.
EOF

# ── Step 6: Package .zip & SHA-256 ────────────────────────────────────────────
mkdir -p "$(dirname "$OUT_ZIP")"
rm -f "$OUT_ZIP"
log "Mengemas ${OUT_ZIP} ..."
(
  cd "$STAGE_DIR"
  zip -qr "$OUT_ZIP" "cbt-windows-portable"
)
sha256sum "$OUT_ZIP" > "${OUT_ZIP}.sha256"
log "Paket selesai: ${OUT_ZIP} ($(du -h "$OUT_ZIP" | awk '{print $1}'))"
log "Checksum:      $(cat "${OUT_ZIP}.sha256")"
