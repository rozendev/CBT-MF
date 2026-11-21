#!/bin/sh
set -eu

SRC_CONF="${CBT_NGINX_SRC_CONF:-/etc/nginx/cbt/default.conf}"
DST_CONF="${CBT_NGINX_DST_CONF:-/etc/nginx/conf.d/default.conf}"
RESOLV_CONF="${CBT_RESOLV_CONF:-/etc/resolv.conf}"
IPV6_PROC="${CBT_IPV6_PROC:-/proc/net/if_inet6}"

[ -f "$SRC_CONF" ] || exit 0

resolver=""
if [ -r "$RESOLV_CONF" ]; then
    # Prefer IPv4 nameserver (Docker 127.0.0.11 / Podman aardvark-dns gateway)
    resolver=$(awk '$1 == "nameserver" && $2 ~ /^[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+$/ { print $2; exit }' "$RESOLV_CONF" || true)
    if [ -z "$resolver" ]; then
        raw_v6=$(awk '$1 == "nameserver" { sub(/%.*/, "", $2); print $2; exit }' "$RESOLV_CONF" || true)
        if [ -n "$raw_v6" ]; then
            case "$raw_v6" in
                *:*) resolver="[${raw_v6}]" ;;
                *) resolver="$raw_v6" ;;
            esac
        fi
    fi
fi

[ -n "$resolver" ] || resolver="127.0.0.11"

ipv6_available=0
if [ -r "$IPV6_PROC" ] && grep -q . "$IPV6_PROC" 2>/dev/null; then
    ipv6_available=1
fi

tmp_conf="${DST_CONF}.tmp.$$"
if [ "$ipv6_available" -eq 1 ]; then
    sed "s|resolver 127\.0\.0\.11 valid=30s;|resolver ${resolver} valid=30s;|g" "$SRC_CONF" > "$tmp_conf"
else
    # Disable IPv6 listen directive when host/container has no IPv6 stack
    # (prevents nginx emerg: socket() [::]:80 failed, errno 97).
    sed \
        -e "s|resolver 127\.0\.0\.11 valid=30s;|resolver ${resolver} valid=30s;|g" \
        -e '/^[[:space:]]*listen[[:space:]]*\[::\]:/d' \
        "$SRC_CONF" > "$tmp_conf"
fi
chmod 644 "$tmp_conf"
mv "$tmp_conf" "$DST_CONF"
echo "[entrypoint] nginx resolver=${resolver} ipv6=${ipv6_available}"
