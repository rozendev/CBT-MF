<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\ActivityLogModel;
use App\Models\TestAttemptModel;

/**
 * Coordinates transactional attempt state transitions and post-commit cache/Redis side effects.
 */
final class AttemptTransition
{
    /**
     * Executes `$writer` inside a DB transaction and invokes `$afterCommit` only if commit succeeded.
     *
     * @param object                         $db
     * @param callable(): array<string,mixed> $writer
     * @param callable(array<string,mixed>): void $afterCommit
     * @return array{ok: bool, payload: array<string,mixed>}
     */
    public static function runWithPostCommit(object $db, callable $writer, callable $afterCommit): array
    {
        $db->transStart();
        $payload = $writer();
        $db->transComplete();

        if ($db->transStatus() === false) {
            return ['ok' => false, 'payload' => []];
        }

        $afterCommit(is_array($payload) ? $payload : []);

        return ['ok' => true, 'payload' => is_array($payload) ? $payload : []];
    }

    /**
     * Computes row update for clearing strikes on an attempt without accidentally reopening
     * completed (`3`) rows or unpausing banned (`is_active=0`) accounts.
     *
     * @return array{cheat_strikes: int, updated_at: string, status?: int, pause_reason?: string}
     */
    public static function buildStrikeResetUpdate(
        int|string|null $currentStatus,
        bool $userIsActive,
        string $now,
        bool $includeReasonColumn = false
    ): array {
        $update = [
            'cheat_strikes' => 0,
            'updated_at'    => $now,
        ];

        $resolved = AttemptStatus::fromRaw($currentStatus);
        if (($resolved === AttemptStatus::PAUSED || $resolved === AttemptStatus::LOCKED) && $userIsActive) {
            $update['status'] = AttemptStatus::ACTIVE->value;
            if ($includeReasonColumn) {
                $update['pause_reason'] = 'none';
            }
        }

        return $update;
    }

    public static function releaseSuspendedUser(object $db, TestAttemptModel $attemptModel, int $userId): bool
    {
        $now            = date('Y-m-d H:i:s');
        $hasReasonCols  = AttemptReasonSchema::hasColumns($db);
        $pausedOrLocked = AttemptStatus::pausedOrLockedRawValues();

        $result = self::runWithPostCommit(
            $db,
            static function () use ($db, $userId, $now, $hasReasonCols, $pausedOrLocked): array {
                $attempts = $db->table('test_attempts')
                    ->select('id, test_id, user_id')
                    ->where('user_id', $userId)
                    ->groupStart()
                        ->whereIn('status', $pausedOrLocked)
                        ->orWhere('cheat_strikes >', 0)
                    ->groupEnd()
                    ->get()
                    ->getResult();

                $db->table('users')
                    ->where('id', $userId)
                    ->update([
                        'is_active'      => 1,
                        'unbanned_at'    => $now,
                        'login_attempts' => 0,
                        'locked_until'   => null,
                    ]);

                $reopenUpdate = [
                    'status'        => AttemptStatus::ACTIVE->value,
                    'cheat_strikes' => 0,
                    'updated_at'    => $now,
                ];
                if ($hasReasonCols) {
                    $reopenUpdate['pause_reason'] = 'none';
                }

                $db->table('test_attempts')
                    ->where('user_id', $userId)
                    ->whereIn('status', $pausedOrLocked)
                    ->update($reopenUpdate);

                $db->table('test_attempts')
                    ->where('user_id', $userId)
                    ->where('cheat_strikes >', 0)
                    ->update([
                        'cheat_strikes' => 0,
                        'updated_at'    => $now,
                    ]);

                return ['attempts' => $attempts];
            },
            static function (array $payload) use ($attemptModel, $userId): void {
                UserAuthState::invalidateCache($userId);
                $attemptModel->clearCacheWhereIn('user_id', $userId);
                foreach ($payload['attempts'] ?? [] as $attempt) {
                    $attemptModel->clearCacheForAttempt((int) $attempt->id, (int) $attempt->test_id, (int) $attempt->user_id);
                }

                try {
                    $redis = RedisClient::getInstance();
                    if ($redis) {
                        $redis->del("user_login_token:{$userId}");
                        $redis->del(SessionTakeover::deviceKey($userId));
                        $redis->del("ban_signal:{$userId}");

                        foreach ($payload['attempts'] ?? [] as $attempt) {
                            $tId = (int) ($attempt->test_id ?? 0);
                            if ($tId <= 0) {
                                continue;
                            }
                            $redis->publish('exam_events', json_encode([
                                'event'   => 'proctor_alert',
                                'test_id' => $tId,
                                'data'    => [
                                    'event'        => 'attempt_released',
                                    'user_id'      => $userId,
                                    'attempt_id'   => (int) $attempt->id,
                                    'test_id'      => $tId,
                                    'status'       => AttemptStatus::ACTIVE->value,
                                    'pause_reason' => 'none',
                                    'is_active'    => 1,
                                    'strikes'      => 0,
                                ],
                            ], JSON_UNESCAPED_UNICODE));
                        }
                    }
                } catch (\Throwable $e) {
                    log_message('error', 'Redis error on release: ' . $e->getMessage());
                }
            }
        );

        return $result['ok'];
    }

    public static function resetStrikesForUser(object $db, TestAttemptModel $attemptModel, int $userId, int $actorId): bool
    {
        $now            = date('Y-m-d H:i:s');
        $hasReasonCols  = AttemptReasonSchema::hasColumns($db);
        $pausedOrLocked = AttemptStatus::pausedOrLockedRawValues();

        $result = self::runWithPostCommit(
            $db,
            static function () use ($db, $userId, $now, $hasReasonCols, $pausedOrLocked): array {
                $user = $db->table('users')
                    ->select('id, is_active')
                    ->where('id', $userId)
                    ->get()
                    ->getRow();

                $attempts = $db->table('test_attempts')
                    ->select('id, test_id, user_id, status')
                    ->where('user_id', $userId)
                    ->groupStart()
                        ->whereIn('status', $pausedOrLocked)
                        ->orWhere('cheat_strikes >', 0)
                    ->groupEnd()
                    ->get()
                    ->getResult();

                $db->table('users')
                    ->where('id', $userId)
                    ->update(['unbanned_at' => $now]);

                $userIsActive = $user && (int) ($user->is_active ?? 0) === 1;
                if ($userIsActive) {
                    $reopenUpdate = [
                        'status'        => AttemptStatus::ACTIVE->value,
                        'cheat_strikes' => 0,
                        'updated_at'    => $now,
                    ];
                    if ($hasReasonCols) {
                        $reopenUpdate['pause_reason'] = 'none';
                    }

                    $db->table('test_attempts')
                        ->where('user_id', $userId)
                        ->whereIn('status', $pausedOrLocked)
                        ->update($reopenUpdate);
                }

                $db->table('test_attempts')
                    ->where('user_id', $userId)
                    ->where('cheat_strikes >', 0)
                    ->update([
                        'cheat_strikes' => 0,
                        'updated_at'    => $now,
                    ]);

                return ['attempts' => $attempts, 'user_is_active' => $userIsActive];
            },
            static function (array $payload) use ($attemptModel, $userId, $actorId): void {
                UserAuthState::invalidateCache($userId);
                $attemptModel->clearCacheWhereIn('user_id', $userId);
                $userIsActive = !empty($payload['user_is_active']);
                foreach ($payload['attempts'] ?? [] as $attempt) {
                    $attemptModel->clearCacheForAttempt((int) $attempt->id, (int) $attempt->test_id, (int) $attempt->user_id);
                }

                try {
                    $redis = RedisClient::getInstance();
                    if ($redis) {
                        foreach ($payload['attempts'] ?? [] as $attempt) {
                            $tId = (int) ($attempt->test_id ?? 0);
                            if ($tId <= 0) {
                                continue;
                            }
                            $prevStatus = (int) ($attempt->status ?? 1);
                            $nextStatus = ($userIsActive && in_array($prevStatus, AttemptStatus::pausedOrLockedRawValues(), true))
                                ? AttemptStatus::ACTIVE->value
                                : $prevStatus;
                            $redis->publish('exam_events', json_encode([
                                'event'   => 'proctor_alert',
                                'test_id' => $tId,
                                'data'    => [
                                    'event'        => 'strikes_reset',
                                    'user_id'      => $userId,
                                    'attempt_id'   => (int) $attempt->id,
                                    'test_id'      => $tId,
                                    'status'       => $nextStatus,
                                    'pause_reason' => $nextStatus === AttemptStatus::ACTIVE->value ? 'none' : null,
                                    'is_active'    => $userIsActive ? 1 : 0,
                                    'strikes'      => 0,
                                ],
                            ], JSON_UNESCAPED_UNICODE));
                        }
                    }
                } catch (\Throwable $e) {
                    log_message('warning', 'Redis error on resetStrikesForUser: ' . $e->getMessage());
                }

                try {
                    (new ActivityLogModel())->log(
                        'reset_strikes',
                        $actorId,
                        'user',
                        $userId,
                        "Mereset strike pelanggaran dan membuka kembali status ujian user #{$userId}"
                    );
                } catch (\Throwable $e) {
                    log_message('error', 'Audit error on resetStrikes: ' . $e->getMessage());
                }
            }
        );

        return $result['ok'];
    }

    /**
     * @return array{ok: bool, found: bool, message: string, user_id?: int}
     */
    public static function resetStrikesForAttempt(object $db, TestAttemptModel $attemptModel, int $attemptId, int $actorId): array
    {
        $attempt = $db->table('test_attempts')->where('id', $attemptId)->get()->getRow();
        if (!$attempt) {
            return ['ok' => false, 'found' => false, 'message' => 'Sesi ujian tidak ditemukan.'];
        }

        $now  = date('Y-m-d H:i:s');
        $user = $db->table('users')
            ->select('id, is_active')
            ->where('id', $attempt->user_id)
            ->get()
            ->getRow();

        $userIsActive = !$user || (int) ($user->is_active ?? 0) === 1;
        $update       = self::buildStrikeResetUpdate(
            $attempt->status,
            $userIsActive,
            $now,
            AttemptReasonSchema::hasColumns($db)
        );

        $result = self::runWithPostCommit(
            $db,
            static function () use ($db, $attemptId, $attempt, $user, $update, $now, $userIsActive): array {
                $db->table('test_attempts')->where('id', $attemptId)->update($update);
                if ($user) {
                    $db->table('users')->where('id', $attempt->user_id)->update(['unbanned_at' => $now]);
                }

                return [
                    'attempt'        => $attempt,
                    'has_user'       => (bool) $user,
                    'next_status'    => $update['status'] ?? (int) $attempt->status,
                    'user_is_active' => $userIsActive,
                ];
            },
            static function (array $payload) use ($attemptModel, $attemptId, $actorId): void {
                $row = $payload['attempt'];
                if (!empty($payload['has_user'])) {
                    UserAuthState::invalidateCache((int) $row->user_id);
                }
                $attemptModel->clearCacheForAttempt((int) $row->id, (int) $row->test_id, (int) $row->user_id);

                try {
                    $redis = RedisClient::getInstance();
                    if ($redis && (int) $row->test_id > 0) {
                        $nextStatus = (int) ($payload['next_status'] ?? $row->status);
                        $redis->publish('exam_events', json_encode([
                            'event'   => 'proctor_alert',
                            'test_id' => (int) $row->test_id,
                            'data'    => [
                                'event'        => 'strikes_reset',
                                'user_id'      => (int) $row->user_id,
                                'attempt_id'   => (int) $row->id,
                                'test_id'      => (int) $row->test_id,
                                'status'       => $nextStatus,
                                'pause_reason' => $nextStatus === AttemptStatus::ACTIVE->value ? 'none' : null,
                                'is_active'    => !empty($payload['user_is_active']) ? 1 : 0,
                                'strikes'      => 0,
                            ],
                        ], JSON_UNESCAPED_UNICODE));
                    }
                } catch (\Throwable $e) {
                    log_message('warning', 'Redis error on resetStrikesForAttempt: ' . $e->getMessage());
                }

                try {
                    (new ActivityLogModel())->log(
                        'reset_strikes',
                        $actorId,
                        'test_attempt',
                        $attemptId,
                        "Mereset strike pelanggaran attempt #{$attemptId} (user #{$row->user_id})"
                    );
                } catch (\Throwable $e) {
                    log_message('error', 'Audit error on resetAttemptStrikes: ' . $e->getMessage());
                }
            }
        );

        if (!$result['ok']) {
            return ['ok' => false, 'found' => true, 'message' => 'Gagal mereset strike ujian.'];
        }

        return [
            'ok'      => true,
            'found'   => true,
            'user_id' => (int) $attempt->user_id,
            'message' => 'Strike ujian berhasil di-reset.',
        ];
    }
}
