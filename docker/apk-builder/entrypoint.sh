#!/bin/sh
set -eu

APK_ROOT="${CBT_APK_ROOT:-/var/www/html/writable/apk}"
STATE_DIR="${CBT_ANDROID_STATE_DIR:-/work/.android-build}"

if [ "$(id -u)" -eq 0 ]; then
    mkdir -p \
        "${APK_ROOT}" \
        "${APK_ROOT}/icons" \
        "${APK_ROOT}/jobs" \
        "${STATE_DIR}" \
        "${STATE_DIR}/.android/cache" \
        "${STATE_DIR}/.gradle"

    chown -R 33:33 "${APK_ROOT}"
    if [ "$(stat -c '%u:%g' "${STATE_DIR}" 2>/dev/null || echo '')" != "33:33" ]; then
        chown -R 33:33 "${STATE_DIR}"
    fi
    chown 33:33 "${STATE_DIR}" "${STATE_DIR}/.android" "${STATE_DIR}/.android/cache" "${STATE_DIR}/.gradle"
    chmod 700 "${APK_ROOT}" "${APK_ROOT}/icons" "${APK_ROOT}/jobs" "${STATE_DIR}"

    IPC_KEY_FILE="${APK_ROOT}/.ipc_secret"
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

    exec gosu 33:33 "$@"
fi

exec "$@"
