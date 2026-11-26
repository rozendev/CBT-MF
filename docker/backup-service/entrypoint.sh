#!/bin/sh
set -eu

BACKUP_ROOT="${CBT_BACKUP_ROOT:-/var/www/html/writable/backups}"

if [ "$(id -u)" -eq 0 ]; then
    mkdir -p \
        "${BACKUP_ROOT}/exports" \
        "${BACKUP_ROOT}/incoming" \
        "${BACKUP_ROOT}/jobs" \
        "${BACKUP_ROOT}/rollback" \
        "${BACKUP_ROOT}/work"

    chown -R 33:33 "${BACKUP_ROOT}"
    chmod 700 \
        "${BACKUP_ROOT}" \
        "${BACKUP_ROOT}/exports" \
        "${BACKUP_ROOT}/incoming" \
        "${BACKUP_ROOT}/jobs" \
        "${BACKUP_ROOT}/rollback" \
        "${BACKUP_ROOT}/work"

    IPC_KEY_FILE="${BACKUP_ROOT}/.ipc_secret"
    if [ ! -s "${IPC_KEY_FILE}" ]; then
        tmp_key="${IPC_KEY_FILE}.tmp.$$"
        python3 -c "import secrets; print(secrets.token_hex(32), end='')" > "${tmp_key}"
        chown 33:33 "${tmp_key}"
        chmod 600 "${tmp_key}"
        mv -f "${tmp_key}" "${IPC_KEY_FILE}"
    else
        chown 33:33 "${IPC_KEY_FILE}"
        chmod 600 "${IPC_KEY_FILE}"
    fi

    exec su-exec 33:33 "$@"
fi

exec "$@"
