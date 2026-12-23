#!/bin/sh
# Loop penjadwalan reset demo otomatis tiap DEMO_RESET_HOURS jam (default: 3 jam).
# Membaca writable/demo_reset_meta.json agar restart container tidak memicu reset mendadak.
set -u

APP=/var/www/html
META="$APP/writable/demo_reset_meta.json"

while true; do
    if [ "${DEMO_INSTANCE:-}" = "true" ] || [ "${DEMO_INSTANCE:-}" = "1" ] || \
       grep -Eq '^[[:space:]]*DEMO_INSTANCE[[:space:]]*=[[:space:]]*["'\'']?(true|1)["'\'']?' "$APP/.env" 2>/dev/null; then
        SHOULD_RESET=$(php -r '
$meta = "/var/www/html/writable/demo_reset_meta.json";
if (!is_file($meta)) { echo "0"; exit(0); }
$data = json_decode((string) @file_get_contents($meta), true);
$next = (int) ($data["next_reset_at"] ?? 0);
echo ($next > 0 && time() >= $next) ? "1" : "0";
' 2>/dev/null || echo "0")

        if [ "$SHOULD_RESET" = "1" ]; then
            if sh /demo/reset.sh; then
                echo "[demo-loop] Reset otomatis 3 jam berhasil."
            else
                echo "[demo-loop] Reset otomatis gagal, dicoba lagi 60 detik kemudian." >&2
            fi
        fi
    fi
    sleep 60
done
