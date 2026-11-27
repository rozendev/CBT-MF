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
    /** @var array<string, bool> */
    private static array $cache = [];

    public static function hasColumns(?object $db = null): bool
    {
        return self::hasAttemptColumns($db, ['pause_reason', 'completion_reason']);
    }

    public static function hasAttemptWeightSnapshotColumns(?object $db = null): bool
    {
        return self::hasTableColumns($db, 'test_attempts', ['score_right', 'score_wrong', 'score_unanswered', 'max_score']);
    }

    public static function hasLogAnswerModeColumn(?object $db = null): bool
    {
        return self::hasTableColumns($db, 'test_logs', ['answer_mode']);
    }

    /**
     * @param list<string> $columns
     */
    private static function hasAttemptColumns(?object $db, array $columns): bool
    {
        return self::hasTableColumns($db, 'test_attempts', $columns);
    }

    /**
     * @param list<string> $columns
     */
    private static function hasTableColumns(?object $db, string $table, array $columns): bool
    {
        $conn = $db ?? \Config\Database::connect();
        $key  = spl_object_id($conn) . ':' . $table . ':' . implode(',', $columns);
        if (array_key_exists($key, self::$cache)) {
            return self::$cache[$key];
        }

        try {
            if (method_exists($conn, 'query')) {
                $res = $conn->query("SHOW COLUMNS FROM `{$table}`");
                if ($res && method_exists($res, 'getResultArray')) {
                    $fields = array_column($res->getResultArray(), 'Field');
                    foreach ($columns as $col) {
                        if (!in_array($col, $fields, true)) {
                            return self::$cache[$key] = false;
                        }
                    }
                    return self::$cache[$key] = true;
                }
            }
            if (!method_exists($conn, 'fieldExists')) {
                return self::$cache[$key] = false;
            }
            foreach ($columns as $col) {
                if (!(bool) $conn->fieldExists($col, $table)) {
                    return self::$cache[$key] = false;
                }
            }

            return self::$cache[$key] = true;
        } catch (\Throwable $e) {
            return self::$cache[$key] = false;
        }
    }

    public static function reset(): void
    {
        self::$cache = [];
    }
}
