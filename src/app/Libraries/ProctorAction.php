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
    public const ACTIONS = ['eject', 'lock', 'eject_lock'];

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
}
