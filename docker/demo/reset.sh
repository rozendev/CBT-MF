#!/bin/sh
# Mengembalikan instans DEMO ke kondisi bersih (fresh DB + migrate + DemoSeeder).
# Fail-closed: menolak berjalan bila DEMO_INSTANCE=true tidak aktif di src/.env.
set -eu

APP=/var/www/html
cd "$APP"

log() { echo "[demo-reset] $(date '+%F %T') $*"; }

if [ "${DEMO_INSTANCE:-}" != "true" ] && [ "${DEMO_INSTANCE:-}" != "1" ] && \
   ! grep -Eq '^[[:space:]]*DEMO_INSTANCE[[:space:]]*=[[:space:]]*["'\'']?(true|1)["'\'']?' "$APP/.env" 2>/dev/null; then
    echo "[demo-reset] DEMO_INSTANCE=true tidak aktif — dibatalkan demi keamanan." >&2
    exit 1
fi

log "menghapus seluruh tabel & view pada database ${DB_DATABASE}"
php -r '
$host = getenv("DB_HOST") ?: "127.0.0.1";
$port = (int) (getenv("DB_PORT") ?: 3306);
$user = getenv("DB_USERNAME") ?: "";
$pass = getenv("DB_PASSWORD") ?: "";
$db   = getenv("DB_DATABASE") ?: "";

$m = new mysqli($host, $user, $pass, $db, $port);
if ($m->connect_errno) {
    fwrite(STDERR, "[demo-reset] DB connect gagal: " . $m->connect_error . "\n");
    exit(1);
}
$m->query("SET FOREIGN_KEY_CHECKS = 0");
$res = $m->query("SHOW FULL TABLES");
if ($res) {
    while ($row = $res->fetch_row()) {
        $name = "`" . str_replace("`", "``", $row[0]) . "`";
        $type = strtoupper((string) ($row[1] ?? "BASE TABLE"));
        if ($type === "VIEW") {
            $m->query("DROP VIEW IF EXISTS $name");
        } else {
            $m->query("DROP TABLE IF EXISTS $name");
        }
    }
    $res->free();
}
$m->query("SET FOREIGN_KEY_CHECKS = 1");
$m->close();
'

log "membersihkan cache, sesi, unggahan sementara, dan static export"
for d in writable/cache writable/session writable/uploads writable/imports writable/debugbar public/static; do
    mkdir -p "$APP/$d"
    find "$APP/$d" -mindepth 1 ! -name index.html ! -name .htaccess ! -name .gitkeep -delete 2>/dev/null || true
done
mkdir -p "$APP/public/uploads/kiosk"
find "$APP/public/uploads" -mindepth 1 -maxdepth 1 -type f ! -name index.html ! -name .htaccess ! -name .gitkeep -delete 2>/dev/null || true
find "$APP/public/uploads/kiosk" -mindepth 1 -type f ! -name .gitkeep -delete 2>/dev/null || true

log "flush Redis"
php -r '
$host = getenv("REDIS_HOST") ?: "127.0.0.1";
$port = (int) (getenv("REDIS_PORT") ?: 6379);
$pass = (string) getenv("REDIS_PASSWORD");
$r = new Redis();
$r->connect($host, $port, 2.0);
if ($pass !== "") {
    $r->auth($pass);
}
$r->flushAll();
'

log "menjalankan migrate fresh"
CI_ENVIRONMENT=development php "$APP/spark" migrate --no-header

log "mengisi data awal DemoSeeder"
CI_ENVIRONMENT=development php "$APP/spark" db:seed DemoSeeder --no-header

log "reset demo selesai (jadwal berikutnya +${DEMO_RESET_HOURS:-3} jam)"
