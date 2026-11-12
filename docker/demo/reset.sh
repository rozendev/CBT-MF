#!/bin/sh
# Mengembalikan instans DEMO ke data awal. HANYA untuk container demo-reset:
# skrip ini men-DROP database yang ditunjuk DB_DATABASE.
set -eu

APP=/var/www/html
cd "$APP"

log() { echo "[demo-reset] $(date '+%F %T') $*"; }

# Pengaman: menolak berjalan bila tidak ada penanda demo di src/.env, sehingga
# salah-mount ke src produksi tidak berujung DROP DATABASE produksi.
if ! grep -q '^DEMO_INSTANCE=true' "$APP/.env" 2>/dev/null; then
    echo "[demo-reset] src/.env tanpa DEMO_INSTANCE=true, batal." >&2
    exit 1
fi

chown :33 "$APP/.env" && chmod 640 "$APP/.env"

if [ ! -f "$APP/vendor/autoload.php" ]; then
    log "composer install"
    COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction --no-progress
fi

log "drop + create database ${DB_DATABASE}"
php -r '
$db = getenv("DB_DATABASE");
$m = new mysqli(getenv("DB_HOST"), getenv("DB_USERNAME"), getenv("DB_PASSWORD"), "", (int) getenv("DB_PORT"));
$q = "`" . str_replace("`", "``", $db) . "`";
$m->query("DROP DATABASE IF EXISTS $q");
$m->query("CREATE DATABASE $q CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
'

log "bersihkan berkas unggahan, sesi, cache"
for d in writable/cache writable/session writable/uploads writable/imports writable/debugbar public/static; do
    mkdir -p "$APP/$d"
    find "$APP/$d" -mindepth 1 ! -name index.html ! -name .htaccess ! -name .gitkeep -delete
done
mkdir -p "$APP/public/uploads/kiosk"
find "$APP/public/uploads" -mindepth 1 -maxdepth 1 -type f ! -name '178*' ! -name index.html ! -name .htaccess ! -name .gitkeep -delete
find "$APP/public/uploads/kiosk" -mindepth 1 -type f ! -name .gitkeep -delete
mkdir -p "$APP/writable/logs"
find "$APP/writable/logs" -name '*.log' -mtime +2 -delete
chown -R 1000:33 "$APP/writable" "$APP/public/uploads" "$APP/public/static"
chmod -R u+rwX,g+rwX,o+rX "$APP/writable" "$APP/public/uploads" "$APP/public/static"

log "flush redis"
php -r '
$r = new Redis();
$r->connect(getenv("REDIS_HOST"), (int) getenv("REDIS_PORT"), 2.0);
if (getenv("REDIS_PASSWORD") !== "") { $r->auth(getenv("REDIS_PASSWORD")); }
$r->flushAll();
'

log "migrate"
runuser -u www-data -- env CI_ENVIRONMENT=development php spark migrate --no-header
log "seed DemoSeeder"
runuser -u www-data -- env CI_ENVIRONMENT=development php spark db:seed DemoSeeder --no-header
log "selesai"
