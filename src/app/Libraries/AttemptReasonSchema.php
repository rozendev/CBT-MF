<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Runtime guard for `test_attempts.pause_reason` and `completion_reason`.
 * Prevents SQL 1054 crashes on live containers before `php spark migrate` runs,
 * while immediately enabling explicit reason persistence once columns exist.
 */
final class AttemptReasonSchema
{
    /** @var array<int, bool> */
    private static array $cache = [];

    public static function hasColumns(?object $db = null): bool
    {
        $conn = $db ?? \Config\Database::connect();
        $oid  = spl_object_id($conn);
        if (array_key_exists($oid, self::$cache)) {
            return self::$cache[$oid];
        }

        try {
            if (method_exists($conn, 'query')) {
                $res = $conn->query('SHOW COLUMNS FROM `test_attempts`');
                if ($res && method_exists($res, 'getResultArray')) {
                    $fields        = array_column($res->getResultArray(), 'Field');
                    $hasPause      = in_array('pause_reason', $fields, true);
                    $hasCompletion = in_array('completion_reason', $fields, true);
                    return self::$cache[$oid] = ($hasPause && $hasCompletion);
                }
            }
            if (!method_exists($conn, 'fieldExists')) {
                return self::$cache[$oid] = false;
            }
            $hasPause      = (bool) $conn->fieldExists('pause_reason', 'test_attempts');
            $hasCompletion = (bool) $conn->fieldExists('completion_reason', 'test_attempts');

            return self::$cache[$oid] = ($hasPause && $hasCompletion);
        } catch (\Throwable $e) {
            return self::$cache[$oid] = false;
        }
    }

    public static function reset(): void
    {
        self::$cache = [];
    }
}
