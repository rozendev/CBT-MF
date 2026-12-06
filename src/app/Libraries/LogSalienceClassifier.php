<?php

namespace App\Libraries;

/**
 * Mengklasifikasikan tingkat kepentingan (salience) event log ala sistem memori otak:
 * - High-salience (1): audit keamanan, pelanggaran ujian, aksi proktor/admin destruktif
 *   -> dipertahankan jauh lebih lama dan tidak pernah di-coalesce saat tulis.
 * - Low-salience (0): aktivitas rutin / heartbeat / offline berulang
 *   -> diringkas ke `log_daily_rollups` lalu dipangkas lebih cepat.
 */
class LogSalienceClassifier
{
    public const SALIENCE_LOW  = 0;
    public const SALIENCE_HIGH = 1;

    /**
     * Prefix / token kata kunci pada `activity_logs.action` yang dianggap high-salience.
     *
     * @var list<string>
     */
    private const HIGH_ACTIVITY_TOKENS = [
        'cheat',
        'kiosk_bypass',
        'force_finish',
        'eject',
        'ban',
        'unban',
        'lock',
        'unlock',
        'suspend',
        'backup',
        'restore',
        'delete',
        'reset_attempt',
        'reset_all',
        'role',
        'security',
        'intruder',
        'device_ban',
        'device_unlock',
        'password',
        'admin_unban',
        'proctor_report',
    ];

    /**
     * Event type pada `exam_kiosk_events.event_type` yang dianggap high-salience.
     *
     * @var list<string>
     */
    private const HIGH_KIOSK_TOKENS = [
        'cheat',
        'bypass',
        'violation',
        'overlay',
        'floating',
        'unpin',
        'split_screen',
        'screenshot',
        'screen_record',
        'root',
        'tamper',
        'ban',
        'lock',
        'alarm',
        'siren',
        'exit_attempt',
        'dnd_disabled',
    ];

    public static function classifyActivityAction(string $action): int
    {
        $normalized = strtolower(trim($action));
        if ($normalized === '') {
            return self::SALIENCE_LOW;
        }

        foreach (self::HIGH_ACTIVITY_TOKENS as $token) {
            if (str_contains($normalized, $token)) {
                return self::SALIENCE_HIGH;
            }
        }

        return self::SALIENCE_LOW;
    }

    public static function classifyKioskEventType(string $eventType): int
    {
        $normalized = strtolower(trim($eventType));
        if ($normalized === '') {
            return self::SALIENCE_LOW;
        }

        foreach (self::HIGH_KIOSK_TOKENS as $token) {
            if (str_contains($normalized, $token)) {
                return self::SALIENCE_HIGH;
            }
        }

        return self::SALIENCE_LOW;
    }

    public static function isHighSalienceActivity(string $action): bool
    {
        return self::classifyActivityAction($action) === self::SALIENCE_HIGH;
    }

    public static function isHighSalienceKioskEvent(string $eventType): bool
    {
        return self::classifyKioskEventType($eventType) === self::SALIENCE_HIGH;
    }
}
