<?php

namespace App\Libraries;

use App\Models\ActivityLogModel;
use App\Models\TestAttemptModel;
use App\Models\UserModel;

/**
 * Dua tindakan keras yang boleh diambil pengawas terhadap peserta yang sedang
 * ujian. Dipakai bersama oleh KioskLiveController dan SuspendController supaya
 * tidak ada dua salinan logika penguncian.
 *
 * Prinsip: DATABASE dulu, Redis belakangan. Menulis status attempt adalah
 * penegakan intinya dan tidak boleh bergantung pada Redis; pencabutan token dan
 * publish real-time adalah usaha terbaik yang kegagalannya dilaporkan, bukan
 * membatalkan tindakan.
 */
final class ProctorAction
{
    public const ACTIONS = ['eject', 'lock', 'eject_lock', 'unban_exam', 'force_finish', 'undo_force_finish'];

    /**
     * Alasan pause/lock yang boleh dilepas oleh Proktor/Guru langsung di Live Proctor.
     * `account_ban` (ban manual Admin) dan `device_ban_eject` (ban perangkat EXAMBRO)
     * sengaja dikecualikan agar tetap menjadi wewenang eksklusif Admin.
     */
    public const PROCTOR_UNBANNABLE_PAUSE_REASONS = ['cheat_ban', 'proctor_eject'];

    public const MIN_REASON_LENGTH = 5;

    public const DEFAULT_REASON = 'Dikeluarkan oleh pengawas';

    public const STUDENT_MESSAGE = 'Ujian Anda dihentikan oleh pengawas. Serahkan perangkat kepada pengawas.';

    /** Logika murni: apakah nama aksi dikenal. */
    public static function isValidAction(string $action): bool
    {
        return in_array($action, self::ACTIONS, true);
    }

    /** Logika murni: bentuk pesan yang dipublikasikan ke kanal exam_events. */
    public static function buildEjectPayload(
        int $userId,
        int $attemptId,
        int $testId,
        string $reason,
        string $pauseReason = 'proctor_eject'
    ): array {
        $reason = trim($reason);
        $pause  = AttemptStatus::normalizePauseReason($pauseReason);
        if ($pause === 'none') {
            $pause = 'proctor_eject';
        }

        return [
            'event'        => 'ejected',
            'user_id'      => $userId,
            'attempt_id'   => $attemptId,
            'test_id'      => $testId,
            'status'       => AttemptStatus::PAUSED->value,
            'pause_reason' => $pause,
            'reason'       => $reason !== '' ? $reason : self::DEFAULT_REASON,
            'message'      => self::STUDENT_MESSAGE,
        ];
    }

    /**
     * Keluarkan peserta dari ujian yang sedang berjalan.
     *
     * Pencabutan token disengaja membuat perangkat MAKIN terkunci, bukan
     * terlepas: heartbeat native menjawab 401 dan /api/kiosk/can-exit menolak,
     * sehingga satu-satunya jalan keluar tetap password pengawas.
     *
     * @return array{ok:bool, message:string, realtime:bool, attempt_id:int, pause_reason?:string}
     */
    public function eject(
        int $testId,
        int $userId,
        int $actorId,
        string $reason = '',
        string $pauseReason = 'proctor_eject'
    ): array {
        $db = \Config\Database::connect();
        $normalizedPause = AttemptStatus::normalizePauseReason($pauseReason);
        if (!in_array($normalizedPause, ['proctor_eject', 'device_ban_eject'], true)) {
            $normalizedPause = 'proctor_eject';
        }

        $attempt = $db->table('test_attempts')
            ->select('id')
            ->where('test_id', $testId)
            ->where('user_id', $userId)
            ->whereIn('status', AttemptStatus::workableRawValues())
            ->orderBy('id', 'DESC')
            ->get()->getRow();

        if (!$attempt) {
            return [
                'ok'         => false,
                'message'    => 'Siswa ini tidak sedang mengerjakan ujian tersebut.',
                'realtime'   => false,
                'attempt_id' => 0,
            ];
        }

        $attemptId = (int) $attempt->id;
        $now       = date('Y-m-d H:i:s');

        $updateData = [
            'status'     => AttemptStatus::PAUSED->value,
            'updated_at' => $now,
        ];
        if (AttemptReasonSchema::hasColumns($db)) {
            $updateData['pause_reason'] = $normalizedPause;
        }

        // 1) Penegakan inti — tidak bergantung Redis.
        $updated = $db->table('test_attempts')
            ->where('id', $attemptId)
            ->whereIn('status', AttemptStatus::workableRawValues())
            ->update($updateData);
        if (!$updated) {
            return [
                'ok'         => false,
                'message'    => 'Gagal mengunci sesi ujian di database.',
                'realtime'   => false,
                'attempt_id' => $attemptId,
            ];
        }
        (new TestAttemptModel())->clearCacheForAttempt($attemptId, $testId, $userId);

        // 2) Audit — best effort, kegagalannya tidak boleh membatalkan tindakan.
        try {
            (new ActivityLogModel())->log(
                'proctor_eject',
                $actorId,
                'test',
                $testId,
                "Mengeluarkan user #{$userId} dari ujian (attempt #{$attemptId}, reason={$normalizedPause})"
            );
            $db->table('exam_kiosk_events')->insert([
                'exam_session_id' => $testId,
                'student_id'      => $userId,
                'event_type'      => 'proctor_eject',
                'event_details'   => json_encode([
                    'actor_id'     => $actorId,
                    'pause_reason' => $normalizedPause,
                    'reason'       => trim($reason),
                ], JSON_UNESCAPED_UNICODE),
                'created_at'      => $now,
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'ProctorAction eject audit gagal: ' . $e->getMessage());
        }

        // 3) Cabut token + kabari perangkat — best effort.
        $realtime = false;
        try {
            $redis = RedisClient::getInstance();
            if ($redis) {
                if ($normalizedPause === 'proctor_eject') {
                    $prevToken = $redis->get(WebSocketToken::attemptTokenKey($attemptId));
                    if (is_string($prevToken) && $prevToken !== '') {
                        $prevSessionRaw = $redis->get(WebSocketToken::studentTokenKey($prevToken));
                        $prevSession    = is_string($prevSessionRaw) ? json_decode($prevSessionRaw, true) : null;
                        $prevAuthVer    = is_array($prevSession) ? max(1, (int) ($prevSession['auth_version'] ?? 1)) : 1;
                        $ejectedMarker  = json_encode([
                            'user_id'      => $userId,
                            'attempt_id'   => $attemptId,
                            'test_id'      => $testId,
                            'auth_version' => $prevAuthVer,
                            'pause_reason' => $normalizedPause,
                        ]);
                        if ($ejectedMarker !== false) {
                            if (method_exists($redis, 'setex')) {
                                $redis->setex('kiosk_hb_ejected_token:' . $prevToken, 180, $ejectedMarker);
                            } elseif (method_exists($redis, 'set')) {
                                $redis->set('kiosk_hb_ejected_token:' . $prevToken, $ejectedMarker);
                                if (method_exists($redis, 'expire')) {
                                    $redis->expire('kiosk_hb_ejected_token:' . $prevToken, 180);
                                }
                            }
                        }
                    }
                }

                WebSocketToken::revokeAttemptToken($attemptId, $redis, false);
                // Kosongkan micro-cache konteks heartbeat agar /kiosk-heartbeat.php
                // segera melihat status PAUSED (phase=paused) tanpa menunggu 30 detik.
                $redis->del("kiosk_hb_ctx:{$attemptId}");

                $ejectPayload = self::buildEjectPayload($userId, $attemptId, $testId, $reason, $normalizedPause);
                $ejectPayload['access_request_token'] = StudentAccessRequestService::issueAccessRequestToken($userId, $attemptId, $testId);
                $redis->publish('exam_events', json_encode($ejectPayload));
                $realtime = true;
            }
        } catch (\Throwable $e) {
            log_message('error', 'ProctorAction eject realtime gagal: ' . $e->getMessage());
        }

        return [
            'ok'           => true,
            'message'      => $realtime
                ? 'Siswa dikeluarkan dari ujian.'
                : 'Siswa sudah dikunci, tetapi perintah real-time gagal terkirim. Layar siswa akan berubah paling lambat 60 detik.',
            'realtime'     => $realtime,
            'attempt_id'   => $attemptId,
            'pause_reason' => $normalizedPause,
        ];
    }

    /**
     * Kunci akun seketika: nonaktifkan user, kunci attempt yang berjalan (LOCKED = 4),
     * cabut token login & WS, dan hapus sesi aktifnya.
     *
     * @return array{ok:bool, message:string, realtime:bool}
     */
    public function lockAccount(int $userId, int $actorId): array
    {
        $db = \Config\Database::connect();
        $userRow = $db->table('users')
            ->select('id')
            ->where('id', $userId)
            ->where('deleted_at', null)
            ->get()
            ->getRow();

        if (!$userRow) {
            return [
                'ok'       => false,
                'message'  => 'Akun pengguna tidak ditemukan.',
                'realtime' => false,
            ];
        }

        $attemptRows = $db->table('test_attempts')
            ->select('id, test_id, user_id')
            ->where('user_id', $userId)
            ->whereIn('status', AttemptStatus::activeQueryValues())
            ->get()
            ->getResultArray();
        $attemptIds = array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $attemptRows);
        $now        = date('Y-m-d H:i:s');

        $attemptUpdate = [
            'status'     => AttemptStatus::LOCKED->value,
            'updated_at' => $now,
        ];
        if (AttemptReasonSchema::hasColumns($db)) {
            $attemptUpdate['pause_reason'] = 'account_ban';
        }

        $db->transStart();

        $db->table('users')
            ->set('auth_version', 'auth_version + 1', false)
            ->set('is_active', 0)
            ->set('cred_grace_until', null)
            ->set('updated_at', $now)
            ->where('id', $userId)
            ->update();

        $db->table('test_attempts')
            ->where('user_id', $userId)
            ->whereIn('status', AttemptStatus::activeQueryValues())
            ->update($attemptUpdate);

        $db->transComplete();

        if ($db->transStatus() === false) {
            log_message('error', "ProctorAction lockAccount transaksi DB gagal untuk user #{$userId}");
            return [
                'ok'       => false,
                'message'  => 'Gagal menyimpan penguncian akun ke database.',
                'realtime' => false,
            ];
        }

        UserAuthState::invalidateCache($userId);
        $attemptModel = new TestAttemptModel();
        foreach ($attemptRows as $row) {
            $attemptModel->clearCacheForAttempt((int) ($row['id'] ?? 0), (int) ($row['test_id'] ?? 0), (int) ($row['user_id'] ?? $userId));
        }

        try {
            (new ActivityLogModel())->log('proctor_lock', $actorId, 'user', $userId, "Mengunci akun user #{$userId}");
        } catch (\Throwable $e) {
            log_message('error', 'ProctorAction lock audit gagal: ' . $e->getMessage());
        }

        $realtime = false;
        try {
            $redis = RedisClient::getInstance();
            if ($redis) {
                WebSocketToken::revokeAllForUser($userId, $redis, false);
                WebSocketToken::revokeUserAttemptTokens($userId, $attemptIds, $redis, false);
                $redis->setex("user_login_token:{$userId}", 7200, 'BANNED');
                $redis->setex("ban_signal:{$userId}", 120, '1');
                StudentIdleSession::forceRevokeInRedis($redis, $userId, time(), 'banned');
                $redis->del(SessionTakeover::deviceKey($userId));
                if (method_exists($redis, 'zRem')) {
                    $redis->zRem('active_sessions', $userId);
                    $redis->zRem('login_queue', $userId);
                }

                $firstAttemptId = (int) ($attemptRows[0]['id'] ?? 0);
                $firstTestId    = (int) ($attemptRows[0]['test_id'] ?? 0);
                $redis->publish('exam_events', json_encode([
                    'event'                => 'ban',
                    'user_id'              => $userId,
                    'attempt_id'           => $firstAttemptId,
                    'test_id'              => $firstTestId,
                    'status'               => AttemptStatus::LOCKED->value,
                    'pause_reason'         => 'account_ban',
                    'is_active'            => 0,
                    'access_request_token' => StudentAccessRequestService::issueAccessRequestToken($userId, $firstAttemptId, $firstTestId),
                    'message'              => 'Akun Anda telah ditangguhkan/diblokir oleh Admin. Hubungi pengawas ujian.',
                ]));

                // Kabari seluruh room proctor yang memiliki attempt aktif milik user ini
                // meskipun soket WS siswa sedang offline saat diban dari menu Admin.
                $seenTests = [];
                foreach ($attemptRows as $row) {
                    $tId = (int) ($row['test_id'] ?? 0);
                    $aId = (int) ($row['id'] ?? 0);
                    if ($tId <= 0 || isset($seenTests[$tId])) {
                        continue;
                    }
                    $seenTests[$tId] = true;
                    $redis->publish('exam_events', json_encode([
                        'event'   => 'proctor_alert',
                        'test_id' => $tId,
                        'data'    => [
                            'event'        => 'ban',
                            'user_id'      => $userId,
                            'attempt_id'   => $aId,
                            'test_id'      => $tId,
                            'status'       => AttemptStatus::LOCKED->value,
                            'pause_reason' => 'account_ban',
                            'is_active'    => 0,
                        ],
                    ]));
                }

                $currentSessionKey = function_exists('session_id') && session_id() !== ''
                    ? 'ci_session:' . session_id()
                    : '';
                $iterator = null;
                do {
                    $keys = $redis->scan($iterator, 'ci_session:*', 100);
                    if ($keys === false) {
                        break;
                    }
                    if ($keys) {
                        foreach ($keys as $key) {
                            if ($currentSessionKey !== '' && $key === $currentSessionKey) {
                                continue;
                            }
                            $data = $redis->get($key);
                            if ($data && (strpos($data, "user_id|i:{$userId};") !== false ||
                                          strpos($data, "user_id|s:" . strlen((string) $userId) . ":\"{$userId}\";") !== false)) {
                                $redis->del($key);
                            }
                        }
                    }
                } while ($iterator > 0);
                $realtime = true;
            }
        } catch (\Throwable $e) {
            log_message('error', 'ProctorAction lock realtime gagal: ' . $e->getMessage());
        }

        return [
            'ok'       => true,
            'message'  => $realtime
                ? 'Akun dikunci.'
                : 'Akun dikunci di database, tetapi sesi aktif mungkin belum tercabut karena Redis tidak tersedia.',
            'realtime' => $realtime,
        ];
    }

    /**
     * Lepas ban ujian (cheat_ban / proctor_eject) atau reset sesi login siswa pada ujian tertentu.
     *
     * Aturan keras:
     * - Target wajib ber-role 'siswa' dan memiliki attempt pada `$testId`.
     * - Non-Admin (Proktor/Guru) DILARANG melepas `account_ban` (ban manual Admin) maupun
     *   `device_ban_eject` (ban perangkat EXAMBRO permanen).
     *
     * @return array{ok:bool, http_status:int, message:string, mode?:string, attempt_id?:int, status?:int, pause_reason?:string, realtime:bool}
     */
    public function unbanExamStudent(
        int $testId,
        int $userId,
        int $actorId,
        string $actorRole,
        string $reason,
        bool $resetSessionOnly = false
    ): array {
        $reason = trim($reason);
        if (mb_strlen($reason) < self::MIN_REASON_LENGTH) {
            return [
                'ok'          => false,
                'http_status' => 422,
                'message'     => 'Alasan wajib diisi (minimal ' . self::MIN_REASON_LENGTH . ' karakter).',
                'realtime'    => false,
            ];
        }
        $reason    = mb_substr($reason, 0, 255);
        $actorRole = RolePolicy::normalize($actorRole);
        $isAdmin   = ($actorRole === RolePolicy::ROLE_ADMIN);

        $db   = \Config\Database::connect();
        $user = $db->table('users')
            ->select('id, username, role, is_active')
            ->where('id', $userId)
            ->where('deleted_at', null)
            ->get()
            ->getRow();

        if (!$user || RolePolicy::normalize((string) ($user->role ?? '')) !== RolePolicy::ROLE_SISWA) {
            return [
                'ok'          => false,
                'http_status' => 404,
                'message'     => 'Peserta siswa tidak ditemukan.',
                'realtime'    => false,
            ];
        }

        $hasReasonCols = AttemptReasonSchema::hasColumns($db);
        $selectCols    = 'id, test_id, user_id, status, cheat_strikes';
        if ($hasReasonCols) {
            $selectCols .= ', pause_reason, completion_reason';
        }

        $attempt = $db->table('test_attempts')
            ->select($selectCols)
            ->where('test_id', $testId)
            ->where('user_id', $userId)
            ->orderBy('id', 'DESC')
            ->get()
            ->getRow();

        if (!$attempt) {
            return [
                'ok'          => false,
                'http_status' => 404,
                'message'     => 'Peserta tidak memiliki attempt pada ujian ini.',
                'realtime'    => false,
            ];
        }

        $attemptId      = (int) $attempt->id;
        $statusEnum     = AttemptStatus::fromRaw($attempt->status ?? null) ?? AttemptStatus::ACTIVE;
        $userIsActive   = ((int) ($user->is_active ?? 1)) === 1;
        $effectivePause = AttemptStatus::resolveEffectivePauseReason(
            $statusEnum->value,
            $userIsActive,
            (int) ($attempt->cheat_strikes ?? 0),
            $hasReasonCols ? ($attempt->pause_reason ?? null) : null
        );

        // Guard keras: ban perangkat EXAMBRO tetap eksklusif Admin (lewat menu Device Ban)
        if ($effectivePause === 'device_ban_eject') {
            return [
                'ok'          => false,
                'http_status' => 403,
                'message'     => 'Perangkat siswa diblokir permanen (EXAMBRO Device Ban). Buka blokir melalui menu Perangkat Kiosk oleh Admin.',
                'realtime'    => false,
            ];
        }

        // Guard keras: Non-Admin tidak boleh membuka ban akun manual oleh Admin
        if (!$isAdmin && ($effectivePause === 'account_ban' || (!$userIsActive && $effectivePause !== 'cheat_ban'))) {
            return [
                'ok'          => false,
                'http_status' => 403,
                'message'     => 'Akun ini dinonaktifkan secara manual oleh Admin. Hanya Admin yang berwenang membuka blokir akun ini.',
                'realtime'    => false,
            ];
        }

        if ($statusEnum === AttemptStatus::COMPLETED) {
            return [
                'ok'          => false,
                'http_status' => 409,
                'message'     => 'Sesi ujian peserta sudah selesai. Gunakan Undo Paksa Kumpul (Admin) atau Reset Attempt bila diperlukan.',
                'realtime'    => false,
            ];
        }

        $isSuspended = $statusEnum === AttemptStatus::PAUSED || $statusEnum === AttemptStatus::LOCKED || !$userIsActive;
        $now         = date('Y-m-d H:i:s');
        $attemptModel = new TestAttemptModel();

        if ($isSuspended && !$resetSessionOnly) {
            if (!$isAdmin && !in_array($effectivePause, self::PROCTOR_UNBANNABLE_PAUSE_REASONS, true)) {
                return [
                    'ok'          => false,
                    'http_status' => 403,
                    'message'     => 'Jenis kunci ini hanya dapat dibuka oleh Admin.',
                    'realtime'    => false,
                ];
            }

            $reopenUpdate = [
                'status'        => AttemptStatus::ACTIVE->value,
                'cheat_strikes' => 0,
                'updated_at'    => $now,
            ];
            if ($hasReasonCols) {
                $reopenUpdate['pause_reason'] = 'none';
            }

            $db->transStart();
            if (!$userIsActive) {
                $db->table('users')
                    ->where('id', $userId)
                    ->update([
                        'is_active'      => 1,
                        'unbanned_at'    => $now,
                        'login_attempts' => 0,
                        'locked_until'   => null,
                        'updated_at'     => $now,
                    ]);
            }
            $db->table('test_attempts')
                ->where('id', $attemptId)
                ->update($reopenUpdate);
            $db->transComplete();

            if ($db->transStatus() === false) {
                return [
                    'ok'          => false,
                    'http_status' => 500,
                    'message'     => 'Gagal menyimpan pembukaan kunci di database.',
                    'realtime'    => false,
                ];
            }

            UserAuthState::invalidateCache($userId);
            $attemptModel->clearCacheForAttempt($attemptId, $testId, $userId);
            KioskPresence::clearDeviceUserMapping($userId);

            try {
                (new ActivityLogModel())->log(
                    'proctor_unban_exam',
                    $actorId,
                    'test_attempt',
                    $attemptId,
                    "[{$actorRole}] Unban ujian user #{$userId} ({$user->username}, test #{$testId}, attempt #{$attemptId}, prev={$effectivePause}): {$reason}"
                );
            } catch (\Throwable $e) {
                log_message('error', 'ProctorAction unban audit gagal: ' . $e->getMessage());
            }

            try {
                $actorName = trim((string) (session('firstname') ?? '') . ' ' . (string) (session('lastname') ?? ''));
                if ($actorName === '') {
                    $actorName = (string) (session('username') ?? $actorRole);
                }
                (new StudentAccessRequestService())->supersedePendingForUsers(
                    [$userId],
                    $actorId,
                    $actorName,
                    'proctor_unban'
                );
            } catch (\Throwable $e) {
                log_message('warning', 'ProctorAction unban supersede requests gagal: ' . $e->getMessage());
            }

            $realtime = false;
            try {
                $redis = RedisClient::getInstance();
                if ($redis) {
                    $storedToken = $redis->get("user_login_token:{$userId}");
                    if (!$userIsActive || $storedToken === 'BANNED') {
                        $redis->del("user_login_token:{$userId}");
                        $redis->del(SessionTakeover::deviceKey($userId));
                        $redis->del(StudentIdleSession::idleKey($userId));
                    }
                    $redis->del("ban_signal:{$userId}");
                    $redis->del("kiosk_hb_ctx:{$attemptId}");
                    KioskPresence::grantEntryGrace($testId, $userId, KioskPresence::ENTRY_GRACE_TTL_SECONDS, $redis);

                    $redis->publish('exam_events', json_encode([
                        'event'   => 'proctor_alert',
                        'test_id' => $testId,
                        'data'    => [
                            'event'        => 'attempt_released',
                            'user_id'      => $userId,
                            'attempt_id'   => $attemptId,
                            'test_id'      => $testId,
                            'status'       => AttemptStatus::ACTIVE->value,
                            'pause_reason' => 'none',
                            'is_active'    => 1,
                            'strikes'      => 0,
                        ],
                    ], JSON_UNESCAPED_UNICODE));
                    $realtime = true;
                }
            } catch (\Throwable $e) {
                log_message('error', 'ProctorAction unban realtime gagal: ' . $e->getMessage());
            }

            return [
                'ok'           => true,
                'http_status'  => 200,
                'mode'         => 'unban',
                'attempt_id'   => $attemptId,
                'status'       => AttemptStatus::ACTIVE->value,
                'pause_reason' => 'none',
                'message'      => "Peserta {$user->username} berhasil di-unban dan dapat melanjutkan ujian.",
                'realtime'     => $realtime,
            ];
        }

        // Mode reset sesi login ganda / strike untuk peserta ACTIVE
        if ((int) ($attempt->cheat_strikes ?? 0) > 0) {
            $db->table('test_attempts')
                ->where('id', $attemptId)
                ->update(['cheat_strikes' => 0, 'updated_at' => $now]);
            $attemptModel->clearCacheForAttempt($attemptId, $testId, $userId);
        }
        (new UserModel())->resetLoginAttempts($userId);
        KioskPresence::clearDeviceUserMapping($userId);

        try {
            (new ActivityLogModel())->log(
                'proctor_reset_session',
                $actorId,
                'test',
                $testId,
                "[{$actorRole}] Reset sesi login user #{$userId} ({$user->username}, attempt #{$attemptId}): {$reason}"
            );
        } catch (\Throwable $e) {
            log_message('error', 'ProctorAction reset_session audit gagal: ' . $e->getMessage());
        }

        $realtime = false;
        try {
            $redis = RedisClient::getInstance();
            if ($redis) {
                $existingToken = $redis->get("user_login_token:{$userId}");
                $redis->del("user_login_token:{$userId}");
                $redis->del(SessionTakeover::deviceKey($userId));
                $redis->del(StudentIdleSession::idleKey($userId));
                if (method_exists($redis, 'zRem')) {
                    $redis->zRem('active_sessions', $userId);
                    $redis->zRem('login_queue', $userId);
                }
                $failedIp = $redis->get("last_failed_login_ip:{$userId}");
                if ($failedIp) {
                    if (!empty($user->username)) {
                        LoginThrottle::clearForPair((string) $failedIp, (string) $user->username);
                    }
                    $redis->del("last_failed_login_ip:{$userId}");
                }
                WebSocketToken::revokeAllForUser($userId, $redis, false);
                $redis->publish('exam_events', (string) json_encode([
                    'event'       => 'session_expired',
                    'user_id'     => $userId,
                    'login_token' => (is_string($existingToken) && $existingToken !== '' && $existingToken !== 'BANNED') ? $existingToken : '',
                ], JSON_UNESCAPED_UNICODE));
                $redis->publish('exam_events', json_encode([
                    'event'   => 'proctor_alert',
                    'test_id' => $testId,
                    'data'    => [
                        'event'        => 'attempt_released',
                        'user_id'      => $userId,
                        'attempt_id'   => $attemptId,
                        'test_id'      => $testId,
                        'status'       => $statusEnum->value,
                        'pause_reason' => 'none',
                        'is_active'    => 1,
                        'strikes'      => 0,
                    ],
                ], JSON_UNESCAPED_UNICODE));
                $realtime = true;
            }
        } catch (\Throwable $e) {
            log_message('error', 'ProctorAction reset_session realtime gagal: ' . $e->getMessage());
        }

        return [
            'ok'           => true,
            'http_status'  => 200,
            'mode'         => 'reset_session',
            'attempt_id'   => $attemptId,
            'status'       => $statusEnum->value,
            'pause_reason' => 'none',
            'message'      => "Sesi login peserta {$user->username} berhasil di-reset. Siswa dapat login kembali.",
            'realtime'     => $realtime,
        ];
    }

    /**
     * Paksa kumpul (Force Finish) per peserta:
     * 1) Fail-closed flush jawaban Redis -> MariaDB (tidak boleh menghilangkan jawaban).
     * 2) Hitung & simpan skor dengan `completion_reason = 'force_finish'` (optimistic lock).
     * 3) Audit log lengkap + broadcast `finished` ke perangkat siswa & room proctor.
     *
     * @return array{ok:bool, http_status:int, message:string, attempt_id?:int, realtime:bool}
     */
    public function forceFinish(
        int $testId,
        int $userId,
        int $actorId,
        string $actorRole,
        string $reason
    ): array {
        $reason = trim($reason);
        if (mb_strlen($reason) < self::MIN_REASON_LENGTH) {
            return [
                'ok'          => false,
                'http_status' => 422,
                'message'     => 'Alasan paksa kumpul wajib diisi (minimal ' . self::MIN_REASON_LENGTH . ' karakter).',
                'realtime'    => false,
            ];
        }
        $reason    = mb_substr($reason, 0, 255);
        $actorRole = RolePolicy::normalize($actorRole);

        $db   = \Config\Database::connect();
        $user = $db->table('users')
            ->select('id, username, role')
            ->where('id', $userId)
            ->where('deleted_at', null)
            ->get()
            ->getRow();

        if (!$user || RolePolicy::normalize((string) ($user->role ?? '')) !== RolePolicy::ROLE_SISWA) {
            return [
                'ok'          => false,
                'http_status' => 404,
                'message'     => 'Peserta siswa tidak ditemukan.',
                'realtime'    => false,
            ];
        }

        $attempt = $db->table('test_attempts')
            ->select('id, test_id, user_id, status')
            ->where('test_id', $testId)
            ->where('user_id', $userId)
            ->whereIn('status', AttemptStatus::activeQueryValues())
            ->orderBy('id', 'DESC')
            ->get()
            ->getRow();

        if (!$attempt) {
            return [
                'ok'          => false,
                'http_status' => 409,
                'message'     => 'Peserta tidak memiliki sesi ujian aktif/tertunda yang bisa dikumpulkan paksa.',
                'realtime'    => false,
            ];
        }

        $attemptId = (int) $attempt->id;

        // 1) Wajib flush Redis -> MariaDB terlebih dahulu (fail-closed)
        $flushed = (new ExamService())->flushRedisAnswersToDb($attemptId);
        if (!$flushed) {
            return [
                'ok'          => false,
                'http_status' => 503,
                'message'     => 'Gagal menyinkronkan jawaban terbaru dari penyimpanan sementara. Coba lagi sesaat agar jawaban siswa tidak hilang.',
                'attempt_id'  => $attemptId,
                'realtime'    => false,
            ];
        }

        // 2) Hitung & simpan skor dengan completion_reason = 'force_finish'
        $scored = (new ScoringEngine())->calculateAndSaveScore($attemptId, 'force_finish');
        if (!$scored) {
            return [
                'ok'          => false,
                'http_status' => 409,
                'message'     => 'Sesi ujian peserta sudah selesai terlebih dahulu.',
                'attempt_id'  => $attemptId,
                'realtime'    => false,
            ];
        }

        (new TestAttemptModel())->clearCacheForAttempt($attemptId, $testId, $userId);

        // 3) Audit trail
        try {
            (new ActivityLogModel())->log(
                'proctor_force_finish',
                $actorId,
                'test',
                $testId,
                "[{$actorRole}] Paksa kumpul user #{$userId} ({$user->username}, attempt #{$attemptId}): {$reason}"
            );
        } catch (\Throwable $e) {
            log_message('error', 'ProctorAction forceFinish audit gagal: ' . $e->getMessage());
        }

        // 4) Realtime notification ke siswa & room proctor (best effort)
        $realtime = false;
        try {
            $redis = RedisClient::getInstance();
            if ($redis) {
                WebSocketToken::revokeAttemptToken($attemptId, $redis, false);
                $redis->del("kiosk_hb_ctx:{$attemptId}");

                $redis->publish('exam_events', json_encode([
                    'event'             => 'finished',
                    'user_id'           => $userId,
                    'attempt_id'        => $attemptId,
                    'test_id'           => $testId,
                    'completion_reason' => 'force_finish',
                    'message'           => 'Ujian Anda telah dikumpulkan oleh pengawas/admin.',
                ], JSON_UNESCAPED_UNICODE));

                $redis->publish('exam_events', json_encode([
                    'event'   => 'proctor_alert',
                    'test_id' => $testId,
                    'data'    => [
                        'event'             => 'student_finished',
                        'user_id'           => $userId,
                        'attempt_id'        => $attemptId,
                        'test_id'           => $testId,
                        'status'            => AttemptStatus::COMPLETED->value,
                        'completion_reason' => 'force_finish',
                    ],
                ], JSON_UNESCAPED_UNICODE));
                $realtime = true;
            }
        } catch (\Throwable $e) {
            log_message('error', 'ProctorAction forceFinish realtime gagal: ' . $e->getMessage());
        }

        return [
            'ok'                => true,
            'http_status'       => 200,
            'attempt_id'        => $attemptId,
            'status'            => AttemptStatus::COMPLETED->value,
            'completion_reason' => 'force_finish',
            'message'           => "Ujian peserta {$user->username} berhasil dikumpulkan paksa dan dinilai.",
            'realtime'          => $realtime,
        ];
    }

    /**
     * Batalkan Paksa Kumpul (khusus Admin): kembalikan attempt `COMPLETED` dengan
     * `completion_reason = 'force_finish'` menjadi `ACTIVE` agar siswa dapat melanjutkan.
     *
     * @return array{ok:bool, http_status:int, message:string, attempt_id?:int, realtime:bool}
     */
    public function undoForceFinish(
        int $testId,
        int $userId,
        int $actorId,
        string $reason
    ): array {
        $reason = trim($reason);
        if (mb_strlen($reason) < self::MIN_REASON_LENGTH) {
            return [
                'ok'          => false,
                'http_status' => 422,
                'message'     => 'Alasan pembatalan wajib diisi (minimal ' . self::MIN_REASON_LENGTH . ' karakter).',
                'realtime'    => false,
            ];
        }
        $reason = mb_substr($reason, 0, 255);

        $db = \Config\Database::connect();
        if (!AttemptReasonSchema::hasColumns($db)) {
            return [
                'ok'          => false,
                'http_status' => 409,
                'message'     => 'Skema alasan penyelesaian ujian belum tersedia. Jalankan migrasi terlebih dahulu.',
                'realtime'    => false,
            ];
        }

        $user = $db->table('users')
            ->select('id, username, role, is_active')
            ->where('id', $userId)
            ->where('deleted_at', null)
            ->get()
            ->getRow();

        if (!$user || RolePolicy::normalize((string) ($user->role ?? '')) !== RolePolicy::ROLE_SISWA) {
            return [
                'ok'          => false,
                'http_status' => 404,
                'message'     => 'Peserta siswa tidak ditemukan.',
                'realtime'    => false,
            ];
        }

        if ((int) ($user->is_active ?? 0) !== 1) {
            return [
                'ok'          => false,
                'http_status' => 409,
                'message'     => 'Akun siswa sedang nonaktif/diban. Aktifkan akun terlebih dahulu sebelum membuka kembali ujian.',
                'realtime'    => false,
            ];
        }

        $attempt = $db->table('test_attempts')
            ->select('id, test_id, user_id, status, completion_reason')
            ->where('test_id', $testId)
            ->where('user_id', $userId)
            ->orderBy('id', 'DESC')
            ->get()
            ->getRow();

        if (!$attempt) {
            return [
                'ok'          => false,
                'http_status' => 404,
                'message'     => 'Peserta tidak memiliki attempt pada ujian ini.',
                'realtime'    => false,
            ];
        }

        if ((int) ($attempt->status ?? 0) !== AttemptStatus::COMPLETED->value
            || (string) ($attempt->completion_reason ?? '') !== 'force_finish'
        ) {
            return [
                'ok'          => false,
                'http_status' => 409,
                'message'     => 'Hanya attempt yang dikumpulkan paksa (force_finish) yang dapat dibatalkan.',
                'realtime'    => false,
            ];
        }

        $attemptId = (int) $attempt->id;
        $now       = date('Y-m-d H:i:s');

        $updated = $db->table('test_attempts')
            ->where('id', $attemptId)
            ->where('status', AttemptStatus::COMPLETED->value)
            ->where('completion_reason', 'force_finish')
            ->update([
                'status'            => AttemptStatus::ACTIVE->value,
                'completion_reason' => 'none',
                'pause_reason'      => 'none',
                'finished_at'       => null,
                'updated_at'        => $now,
            ]);

        if (!$updated || $db->affectedRows() === 0) {
            return [
                'ok'          => false,
                'http_status' => 409,
                'message'     => 'Status attempt sudah berubah dan tidak dapat di-undo.',
                'realtime'    => false,
            ];
        }

        (new TestAttemptModel())->clearCacheForAttempt($attemptId, $testId, $userId);

        try {
            (new ActivityLogModel())->log(
                'admin_undo_force_finish',
                $actorId,
                'test',
                $testId,
                "[admin] Undo paksa kumpul user #{$userId} ({$user->username}, attempt #{$attemptId}): {$reason}"
            );
        } catch (\Throwable $e) {
            log_message('error', 'ProctorAction undoForceFinish audit gagal: ' . $e->getMessage());
        }

        $realtime = false;
        try {
            $redis = RedisClient::getInstance();
            if ($redis) {
                $redis->del("kiosk_hb_ctx:{$attemptId}");
                KioskPresence::grantEntryGrace($testId, $userId, KioskPresence::ENTRY_GRACE_TTL_SECONDS, $redis);
                $redis->publish('exam_events', json_encode([
                    'event'   => 'proctor_alert',
                    'test_id' => $testId,
                    'data'    => [
                        'event'             => 'attempt_released',
                        'user_id'           => $userId,
                        'attempt_id'        => $attemptId,
                        'test_id'           => $testId,
                        'status'            => AttemptStatus::ACTIVE->value,
                        'pause_reason'      => 'none',
                        'completion_reason' => 'none',
                        'is_active'         => 1,
                        'strikes'           => 0,
                    ],
                ], JSON_UNESCAPED_UNICODE));
                $realtime = true;
            }
        } catch (\Throwable $e) {
            log_message('error', 'ProctorAction undoForceFinish realtime gagal: ' . $e->getMessage());
        }

        return [
            'ok'                => true,
            'http_status'       => 200,
            'attempt_id'        => $attemptId,
            'status'            => AttemptStatus::ACTIVE->value,
            'completion_reason' => 'none',
            'message'           => "Paksa kumpul untuk {$user->username} berhasil dibatalkan. Siswa dapat melanjutkan ujian.",
            'realtime'          => $realtime,
        ];
    }
}
