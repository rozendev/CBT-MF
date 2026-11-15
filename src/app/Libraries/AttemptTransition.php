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
     * completed (`3`) / locked (`4`) rows or unpausing banned (`is_active=0`) accounts.
     *
     * @return array{cheat_strikes: int, updated_at: string, status?: int}
     */
    public static function buildStrikeResetUpdate(
        int|string|null $currentStatus,
        bool $userIsActive,
        string $now
    ): array {
        $update = [
            'cheat_strikes' => 0,
            'updated_at'    => $now,
        ];

        if (AttemptStatus::fromRaw($currentStatus) === AttemptStatus::PAUSED && $userIsActive) {
            $update['status'] = AttemptStatus::ACTIVE->value;
        }

        return $update;
    }

    public static function releaseSuspendedUser(object $db, TestAttemptModel $attemptModel, int $userId): bool
    {
        $now = date('Y-m-d H:i:s');

        $result = self::runWithPostCommit(
            $db,
            static function () use ($db, $userId, $now): array {
                $attempts = $db->table('test_attempts')
                    ->select('id, test_id, user_id')
                    ->where('user_id', $userId)
                    ->groupStart()
                        ->where('status', AttemptStatus::PAUSED->value)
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

                $db->table('test_attempts')
                    ->where('user_id', $userId)
                    ->where('status', AttemptStatus::PAUSED->value)
                    ->update([
                        'status'        => AttemptStatus::ACTIVE->value,
                        'cheat_strikes' => 0,
                        'updated_at'    => $now,
                    ]);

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
        $now = date('Y-m-d H:i:s');

        $result = self::runWithPostCommit(
            $db,
            static function () use ($db, $userId, $now): array {
                $user = $db->table('users')
                    ->select('id, is_active')
                    ->where('id', $userId)
                    ->get()
                    ->getRow();

                $attempts = $db->table('test_attempts')
                    ->select('id, test_id, user_id')
                    ->where('user_id', $userId)
                    ->groupStart()
                        ->where('status', AttemptStatus::PAUSED->value)
                        ->orWhere('cheat_strikes >', 0)
                    ->groupEnd()
                    ->get()
                    ->getResult();

                $db->table('users')
                    ->where('id', $userId)
                    ->update(['unbanned_at' => $now]);

                if ($user && (int) ($user->is_active ?? 0) === 1) {
                    $db->table('test_attempts')
                        ->where('user_id', $userId)
                        ->where('status', AttemptStatus::PAUSED->value)
                        ->update([
                            'status'        => AttemptStatus::ACTIVE->value,
                            'cheat_strikes' => 0,
                            'updated_at'    => $now,
                        ]);
                }

                $db->table('test_attempts')
                    ->where('user_id', $userId)
                    ->where('cheat_strikes >', 0)
                    ->update([
                        'cheat_strikes' => 0,
                        'updated_at'    => $now,
                    ]);

                return ['attempts' => $attempts];
            },
            static function (array $payload) use ($attemptModel, $userId, $actorId): void {
                UserAuthState::invalidateCache($userId);
                $attemptModel->clearCacheWhereIn('user_id', $userId);
                foreach ($payload['attempts'] ?? [] as $attempt) {
                    $attemptModel->clearCacheForAttempt((int) $attempt->id, (int) $attempt->test_id, (int) $attempt->user_id);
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
     * @return array{ok: bool, found: bool, message: string}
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
        $update       = self::buildStrikeResetUpdate($attempt->status, $userIsActive, $now);

        $result = self::runWithPostCommit(
            $db,
            static function () use ($db, $attemptId, $attempt, $user, $update, $now): array {
                $db->table('test_attempts')->where('id', $attemptId)->update($update);
                if ($user) {
                    $db->table('users')->where('id', $attempt->user_id)->update(['unbanned_at' => $now]);
                }

                return ['attempt' => $attempt, 'has_user' => (bool) $user];
            },
            static function (array $payload) use ($attemptModel, $attemptId, $actorId): void {
                $row = $payload['attempt'];
                if (!empty($payload['has_user'])) {
                    UserAuthState::invalidateCache((int) $row->user_id);
                }
                $attemptModel->clearCacheForAttempt((int) $row->id, (int) $row->test_id, (int) $row->user_id);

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
