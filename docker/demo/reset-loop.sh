#!/bin/sh
# Reset sekali saat container start, lalu tiap DEMO_RESET_HOURS jam.
# Kegagalan satu siklus dicatat lalu dicoba lagi 60 detik kemudian, supaya
# demo tidak tertinggal dalam keadaan setengah-reset sampai siklus berikutnya.
HOURS=${DEMO_RESET_HOURS:-3}
case "$HOURS" in
    ''|*[!0-9]*|0) echo "[demo-reset] DEMO_RESET_HOURS tidak valid: '$HOURS'" >&2; exit 1 ;;
esac
INTERVAL=$((HOURS * 3600))

while true; do
    if sh /demo/reset.sh; then
        echo "[demo-reset] berikutnya dalam ${HOURS} jam"
        sleep "$INTERVAL"
    else
        echo "[demo-reset] GAGAL, ulang dalam 60 detik" >&2
        sleep 60
    fi
done
