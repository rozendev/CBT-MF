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

            'keep_alive_ms'         => 30000,
            'queue_poll_ms'         => 5000,
            'proctor_poll_ms'       => 10000,
            'proctor_reconnect_ms'  => 3000,
            'warning_threshold_ms'  => 300000, // 5 menit sisa waktu
            'auto_sync_max_wait_ms' => 180000, // 3 menit tanpa server → auto sync
            'auto_sync_debounce_ms' => 60000,  // 60 detik debounce auto sync
            'fetch_timeout_ms'      => 15000,
            'ws_reconnect_base_ms'  => 1000,
            'ws_reconnect_cap_ms'   => 30000,
            'grace_seconds'         => 60,

            'status' => self::statusCodes(),
        ];

        return self::$cache;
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
