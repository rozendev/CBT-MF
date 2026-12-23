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
        $resolved = AttemptStatus::fromRaw($currentStatus);
        if ($resolved === AttemptStatus::COMPLETED) {
            return ['updated_at' => $now];
        }

        $update = [
            'cheat_strikes' => 0,
            'updated_at'    => $now,
        ];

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
        $nonCompleted   = AttemptStatus::activeQueryValues();

        $result = self::runWithPostCommit(
            $db,
            static function () use ($db, $userId, $now, $hasReasonCols, $pausedOrLocked, $nonCompleted): array {
                $userBefore = $db->table('users')
                    ->select('is_active')
                    ->where('id', $userId)
                    ->get()
                    ->getRow();
                $wasInactive = $userBefore && (int) ($userBefore->is_active ?? 1) !== 1;

                $attempts = $db->table('test_attempts')
                    ->select('id, test_id, user_id')
                    ->where('user_id', $userId)
                    ->whereIn('status', $nonCompleted)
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
                    ->whereIn('status', $nonCompleted)
                    ->where('cheat_strikes >', 0)
                    ->update([
                        'cheat_strikes' => 0,
                        'updated_at'    => $now,
                    ]);

                return [
                    'attempts'     => $attempts,
                    'was_inactive' => $wasInactive,
                ];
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
                        // Hanya hapus user_login_token & device binding jika akun memang
                        // nonaktif (ban) atau berisi sentinel 'BANNED'. Bila siswa hanya
                        // di-eject/paused dengan sesi login aktif (is_active=1), token sesi
                        // harus dipertahankan agar heartbeat kiosk & WS langsung lanjut tanpa 401.
                        $storedToken = $redis->get("user_login_token:{$userId}");
                        if (!empty($payload['was_inactive']) || $storedToken === 'BANNED') {
                            $redis->del("user_login_token:{$userId}");
                            $redis->del(SessionTakeover::deviceKey($userId));
                        }
                        $redis->del("ban_signal:{$userId}");

                        foreach ($payload['attempts'] ?? [] as $attempt) {
                            $aId = (int) ($attempt->id ?? 0);
                            $tId = (int) ($attempt->test_id ?? 0);
                            if ($aId > 0) {
                                $redis->del("kiosk_hb_ctx:{$aId}");
                            }
                            if ($tId <= 0) {
                                continue;
                            }
                            KioskPresence::grantEntryGrace($tId, $userId, KioskPresence::ENTRY_GRACE_TTL_SECONDS, $redis);
                            $redis->publish('exam_events', json_encode([
                                'event'   => 'proctor_alert',
                                'test_id' => $tId,
                                'data'    => [
                                    'event'        => 'attempt_released',
                                    'user_id'      => $userId,
                                    'attempt_id'   => $aId,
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
        $nonCompleted   = AttemptStatus::activeQueryValues();

        $result = self::runWithPostCommit(
            $db,
            static function () use ($db, $userId, $now, $hasReasonCols, $pausedOrLocked, $nonCompleted): array {
                $user = $db->table('users')
                    ->select('id, is_active')
                    ->where('id', $userId)
                    ->get()
                    ->getRow();

                $attempts = $db->table('test_attempts')
                    ->select('id, test_id, user_id, status')
                    ->where('user_id', $userId)
                    ->whereIn('status', $nonCompleted)
                    ->groupStart()
                        ->whereIn('status', $pausedOrLocked)
                        ->orWhere('cheat_strikes >', 0)
                    ->groupEnd()
                    ->get()
                    ->getResult();

                $userIsActive = $user && (int) ($user->is_active ?? 0) === 1;
                $hasBlockedAttempt = false;
                foreach ($attempts as $a) {
                    if (in_array((int) ($a->status ?? 0), $pausedOrLocked, true)) {
                        $hasBlockedAttempt = true;
                        break;
                    }
                }

                if ($userIsActive && $hasBlockedAttempt) {
                    $db->table('users')
                        ->where('id', $userId)
                        ->update(['unbanned_at' => $now]);
                }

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
                    ->whereIn('status', $nonCompleted)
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
                            $aId = (int) ($attempt->id ?? 0);
                            $tId = (int) ($attempt->test_id ?? 0);
                            if ($tId <= 0) {
                                continue;
                            }
                            $prevStatus = (int) ($attempt->status ?? 1);
                            $nextStatus = ($userIsActive && in_array($prevStatus, AttemptStatus::pausedOrLockedRawValues(), true))
                                ? AttemptStatus::ACTIVE->value
                                : $prevStatus;
                            if ($nextStatus === AttemptStatus::ACTIVE->value && $prevStatus !== AttemptStatus::ACTIVE->value) {
                                if ($aId > 0) {
                                    $redis->del("kiosk_hb_ctx:{$aId}");
                                }
                                KioskPresence::grantEntryGrace($tId, $userId, KioskPresence::ENTRY_GRACE_TTL_SECONDS, $redis);
                            }
                            $redis->publish('exam_events', json_encode([
                                'event'   => 'proctor_alert',
                                'test_id' => $tId,
                                'data'    => [
                                    'event'        => 'strikes_reset',
                                    'user_id'      => $userId,
                                    'attempt_id'   => $aId,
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
        if (AttemptStatus::fromRaw($attempt->status) === AttemptStatus::COMPLETED) {
            return ['ok' => false, 'found' => true, 'message' => 'Riwayat pelanggaran ujian yang sudah selesai tidak dapat direset.'];
        }

        $now  = date('Y-m-d H:i:s');
        $user = $db->table('users')
            ->select('id, is_active')
            ->where('id', $attempt->user_id)
            ->get()
            ->getRow();

        $userIsActive = !$user || (int) ($user->is_active ?? 0) === 1;
        $resolved     = AttemptStatus::fromRaw($attempt->status);
        $update       = self::buildStrikeResetUpdate(
            $attempt->status,
            $userIsActive,
            $now,
            AttemptReasonSchema::hasColumns($db)
        );

        $result = self::runWithPostCommit(
            $db,
            static function () use ($db, $attemptId, $attempt, $user, $update, $now, $userIsActive, $resolved): array {
                $db->table('test_attempts')->where('id', $attemptId)->update($update);
                if ($user && $userIsActive && ($resolved === AttemptStatus::PAUSED || $resolved === AttemptStatus::LOCKED)) {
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
                        if ($nextStatus === AttemptStatus::ACTIVE->value && (int) $row->status !== AttemptStatus::ACTIVE->value) {
                            $redis->del("kiosk_hb_ctx:" . (int) $row->id);
                            KioskPresence::grantEntryGrace((int) $row->test_id, (int) $row->user_id, KioskPresence::ENTRY_GRACE_TTL_SECONDS, $redis);
                        }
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

    /**
     * Memulihkan sesi `PAUSED (2)` akibat `proctor_eject` atau `device_ban_eject`
     * kembali menjadi `ACTIVE (1)` khusus untuk jalur Live EXAMBRO, hanya bila
     * akun siswa aktif (`users.is_active = 1`). Tidak pernah membuka blokir akun
     * dan tidak pernah mereset `cheat_strikes`.
     *
     * @return array{ok: bool, code: string, message: string, attempt_id?: int}
     */
    public static function resumeKioskPausedAttempt(
        object $db,
        TestAttemptModel $attemptModel,
        int $testId,
        int $userId,
        int $actorId
    ): array {
        $attempt = $db->table('test_attempts')
            ->where('test_id', $testId)
            ->where('user_id', $userId)
            ->orderBy('id', 'DESC')
            ->get()
            ->getRow();

        if (!$attempt) {
            return [
                'ok'      => false,
                'code'    => 'not_found',
                'message' => 'Sesi ujian peserta tidak ditemukan.',
            ];
        }

        $user = $db->table('users')
            ->select('id, is_active')
            ->where('id', $userId)
            ->where('deleted_at', null)
            ->get()
            ->getRow();

        if (!$user || (int) ($user->is_active ?? 0) !== 1) {
            return [
                'ok'      => false,
                'code'    => 'account_banned',
                'message' => 'Akun siswa sedang dinonaktifkan (ban). Buka blokir akun melalui menu Keamanan (/admin/suspend) terlebih dahulu.',
            ];
        }

        $status         = AttemptStatus::fromRaw($attempt->status ?? null);
        $hasReasonCols  = AttemptReasonSchema::hasColumns($db);
        $storedPause    = $hasReasonCols ? ($attempt->pause_reason ?? null) : null;
        $effectivePause = AttemptStatus::resolveEffectivePauseReason(
            $attempt->status ?? null,
            true,
            (int) ($attempt->cheat_strikes ?? 0),
            $storedPause
        );

        if ($status === AttemptStatus::LOCKED || in_array($effectivePause, ['cheat_ban', 'account_ban'], true)) {
            return [
                'ok'      => false,
                'code'    => 'locked_cheat_or_account',
                'message' => 'Sesi ini dikunci karena pelanggaran/ban akun. Gunakan menu Keamanan (/admin/suspend) untuk mereset strike atau membuka blokir.',
            ];
        }

        if ($status !== AttemptStatus::PAUSED || !in_array($effectivePause, ['proctor_eject', 'device_ban_eject'], true)) {
            return [
                'ok'      => false,
                'code'    => 'not_kiosk_paused',
                'message' => 'Sesi siswa tidak sedang dijeda oleh pengawas/perangkat.',
            ];
        }

        $now       = date('Y-m-d H:i:s');
        $attemptId = (int) $attempt->id;
        $strikes   = (int) ($attempt->cheat_strikes ?? 0);

        $updateData = [
            'status'     => AttemptStatus::ACTIVE->value,
            'updated_at' => $now,
        ];
        if ($hasReasonCols) {
            $updateData['pause_reason'] = 'none';
        }

        $result = self::runWithPostCommit(
            $db,
            static function () use ($db, $attemptId, $updateData): array {
                $db->table('test_attempts')
                    ->where('id', $attemptId)
                    ->where('status', AttemptStatus::PAUSED->value)
                    ->update($updateData);

                return ['attempt_id' => $attemptId];
            },
            static function () use ($db, $attemptModel, $attemptId, $testId, $userId, $actorId, $strikes, $now, $effectivePause): void {
                $attemptModel->clearCacheForAttempt($attemptId, $testId, $userId);
                $attemptModel->clearCacheWhereIn('user_id', $userId);

                try {
                    $redis = RedisClient::getInstance();
                    if ($redis) {
                        KioskPresence::grantEntryGrace($testId, $userId, KioskPresence::ENTRY_GRACE_TTL_SECONDS, $redis);
                        $redis->del("kiosk_hb_ctx:{$attemptId}");
                        $redis->publish('exam_events', json_encode([
                            'event'   => 'proctor_alert',
                            'test_id' => $testId,
                            'data'    => [
                                'event'        => 'attempt_released',
                                'sub_event'    => 'resume_kiosk',
                                'user_id'      => $userId,
                                'attempt_id'   => $attemptId,
                                'test_id'      => $testId,
                                'status'       => AttemptStatus::ACTIVE->value,
                                'pause_reason' => 'none',
                                'is_active'    => 1,
                                'strikes'      => $strikes,
                            ],
                        ], JSON_UNESCAPED_UNICODE));
                    }
                } catch (\Throwable $e) {
                    log_message('warning', 'Redis error on resumeKioskPausedAttempt: ' . $e->getMessage());
                }

                try {
                    (new ActivityLogModel())->log(
                        'proctor_resume_kiosk',
                        $actorId,
                        'test',
                        $testId,
                        "Melanjutkan sesi kiosk user #{$userId} (attempt #{$attemptId}, prev_pause={$effectivePause})"
                    );
                } catch (\Throwable $e) {
                    log_message('error', 'Audit error on resumeKioskPausedAttempt ActivityLog: ' . $e->getMessage());
                }

                try {
                    $db->table('exam_kiosk_events')->insert([
                        'exam_session_id' => $testId,
                        'student_id'      => $userId,
                        'event_type'      => 'proctor_resume_kiosk',
                        'event_details'   => json_encode([
                            'actor_id'   => $actorId,
                            'attempt_id' => $attemptId,
                            'prev_pause' => $effectivePause,
                        ], JSON_UNESCAPED_UNICODE),
                        'created_at'      => $now,
                    ]);
                } catch (\Throwable $e) {
                    log_message('error', 'Audit error on resumeKioskPausedAttempt exam_kiosk_events: ' . $e->getMessage());
                }
            }
        );

        if (!$result['ok']) {
            return [
                'ok'      => false,
                'code'    => 'db_error',
                'message' => 'Gagal melanjutkan sesi ujian di database.',
            ];
        }

        return [
            'ok'         => true,
            'code'       => 'resumed',
            'attempt_id' => $attemptId,
            'message'    => 'Sesi ujian siswa berhasil dilanjutkan kembali.',
        ];
    }
}
