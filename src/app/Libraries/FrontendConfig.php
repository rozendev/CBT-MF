<?php

namespace App\Libraries;

use App\Models\SettingModel;
use App\Libraries\WebSocketUrl;

/**
 * FrontendConfig — satu sumber kebenaran konfigurasi yang dikonsumsi frontend JS.
 * Semua nilai ditentukan di backend; JS hanya membaca window.APP_CONFIG
 * (dengan fallback literal lama agar file statis yang belum digenerate tetap berfungsi).
 *
 * Tidak pernah memuat secret: ws_token, honeypot, kredensial DB, dsb.
 */
class FrontendConfig
{
    private static ?array $cache = null;

    public static function get(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $setting = new SettingModel();

        self::$cache = [
            'base_url'        => rtrim(base_url(), '/'),
            'app_name'        => $setting->getValue('app_name', 'CBT-MF'),
            'app_version'     => $setting->getValue('app_version', '2.0.0'),
            'app_description' => $setting->getValue('app_description', 'Aplikasi Ujian Berbasis Komputer (CBT)'),
            'site_author'     => $setting->getValue('site_author', 'Sekolah/Lembaga'),
            'websocket_url'   => WebSocketUrl::resolve($setting),

            'suspend_timer_seconds' => (int) $setting->getValue('suspend_timer_seconds', 30),

            // Key flat lama dipertahankan untuk kompatibilitas file HTML ujian statis lama
            'keep_alive_ms'         => self::pollingDefaults()['keep_alive_student_ms'],
            'queue_poll_ms'         => self::pollingDefaults()['queue_poll_ms'],
            'proctor_poll_ms'       => self::pollingDefaults()['proctor_live_fallback_ms'],
            'proctor_reconnect_ms'  => 3000,
            'warning_threshold_ms'  => 300000, // 5 menit sisa waktu
            'auto_sync_max_wait_ms' => 180000, // 3 menit tanpa server → auto sync
            'auto_sync_debounce_ms' => 12000,  // 12 detik debounce auto sync (Protobuf)
            'fetch_timeout_ms'      => 15000,
            'ws_reconnect_base_ms'  => 1000,
            'ws_reconnect_cap_ms'   => 30000,
            'grace_seconds'         => 60,

            'polling' => self::pollingDefaults(),

            'status' => self::statusCodes(),
        ];

        return self::$cache;
    }

    /**
     * Standarisasi interval polling & ambang staleness sesuai profil beban
     * (`window.APP_CONFIG.polling`).
     *
     * @return array<string, int>
     */
    public static function pollingDefaults(): array
    {
        return [
            // High fan-out (siswa — dipercepat berkat payload biner Protobuf tanpa gzip)
            'keep_alive_student_ms'       => PresencePolicy::SESSION_TOUCH_INTERVAL_SECONDS * 1000,
            'exam_fallback_status_ms'     => 4000,
            'exam_fallback_sync_ms'       => 12000,
            'queue_poll_ms'               => 2000,
            'access_request_poll_ms'      => 2500,
            'student_exams_poll_ms'       => 8000,

            // Low fan-out (admin/pengawas — Tier 1 live Protobuf)
            'keep_alive_staff_ms'         => PresencePolicy::SESSION_TOUCH_INTERVAL_SECONDS * 1000,
            'access_request_dashboard_ms' => 4000,
            'access_request_default_ms'   => 8000,
            'proctor_live_fallback_ms'    => 4000,
            'proctor_periodic_resync_ms'  => 20000,
            'kiosk_live_poll_ms'          => 4000,
            'kiosk_outage_poll_ms'        => 30000,

            // Ambang staleness & scheduler defaults
            'kiosk_online_fresh_ms'       => PresencePolicy::KIOSK_ONLINE_FRESH_SECONDS * 1000,
            'kiosk_stale_fresh_ms'        => PresencePolicy::KIOSK_STALE_FRESH_SECONDS * 1000,
            'hidden_ms'                   => 180000,
            'idle_after_ms'               => 120000,
        ];
    }

    /**
     * Status codes & explicit state vocabularies exposed to frontend JS (`APP_CONFIG.status`).
     *
     * @return array<string, mixed>
     */
    public static function statusCodes(): array
    {
        return [
            'created'             => AttemptStatus::CREATED->value,
            'active'              => AttemptStatus::ACTIVE->value,
            'paused'              => AttemptStatus::PAUSED->value,
            'completed'           => AttemptStatus::COMPLETED->value,
            'locked'              => AttemptStatus::LOCKED->value,
            // Legacy aliases retained for static HTML / existing JS compatibility
            'banned'              => AttemptStatus::PAUSED->value,
            'finished'            => AttemptStatus::COMPLETED->value,
            // Explicit states for Live EXAMBRO, KioskPresence & SEB integration
            'kiosk_presence'      => \App\Controllers\Admin\KioskLiveController::PRESENCE_STATES,
            'kiosk_modes'         => KioskPresence::MODES,
            'seb_states'          => SebService::CLIENT_STATES,
            'device_access_modes' => DeviceFlagService::ACCESS_MODES,
        ];
    }

    public static function value(string $key, $default = null)
    {
        return self::get()[$key] ?? $default;
    }

    public static function json(): string
    {
        return json_encode(
            self::get(),
            JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
    }
}
