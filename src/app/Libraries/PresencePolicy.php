<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Single Source of Truth untuk seluruh konstanta presence, online window,
 * sinkronisasi aktivitas, dan ambang kesegaran heartbeat di backend.
 */
final class PresencePolicy
{
    /** Jendela waktu (detik) pengguna dianggap aktif/online di Redis & DB. */
    public const ONLINE_WINDOW_SECONDS = 300;

    /** Interval throttle (detik) pembaruan timestamp `active_sessions` di SessionGuardFilter. */
    public const SESSION_TOUCH_INTERVAL_SECONDS = 30;

    /** Interval write-behind (detik) sinkronisasi Redis `active_sessions` ke MariaDB `users.last_active_at`. */
    public const DB_SYNC_INTERVAL_SECONDS = 30;

    /** Batas umur (detik) presence WebSocket di `ws_presence:{testId}` dianggap segar. */
    public const WS_PRESENCE_FRESH_SECONDS = 90;

    /** Batas umur (detik) heartbeat Kiosk APK dianggap online penuh (heartbeat 5s). */
    public const KIOSK_ONLINE_FRESH_SECONDS = 15;

    /** Batas umur (detik) heartbeat Kiosk APK sebelum dianggap kedaluwarsa/offline. */
    public const KIOSK_STALE_FRESH_SECONDS = 45;

    /** Batas waktu (detik) tanpa ping sebelum anggota antrean login dianggap mati & dihapus. */
    public const QUEUE_DEAD_SECONDS = 45;
}
