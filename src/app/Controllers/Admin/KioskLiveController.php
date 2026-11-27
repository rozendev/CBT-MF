<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\AttemptReasonSchema;
use App\Libraries\AttemptStatus;
use App\Libraries\AttemptTransition;
use App\Libraries\DeviceBan;
use App\Libraries\ProctorAction;
use App\Libraries\RedisClient;
use App\Libraries\SessionTakeover;
use App\Models\KioskBannedDeviceModel;
use App\Models\TestAttemptModel;

class KioskLiveController extends BaseController
{
    public const ONLINE_SECONDS = 30;
    public const STALE_SECONDS  = 75;

    public const PRESENCE_STATES = ['online', 'stale', 'offline', 'redis_degraded'];

    public const KIOSK_LIVE_ACTIONS = ['eject', 'resume_kiosk', 'ban_device', 'unlock_device'];

    public function index()
    {
        $db = \Config\Database::connect();

        $activeTests = $db->table('tests')
            ->select('tests.id, tests.name, COUNT(DISTINCT ta.user_id) AS attempt_count')
            ->join('test_attempts ta', 'ta.test_id = tests.id', 'inner')
            ->join('users u', 'u.id = ta.user_id', 'inner')
            ->where('tests.deleted_at', null)
            ->where('u.deleted_at', null)
            ->whereIn('ta.status', AttemptStatus::activeQueryValues())
            ->groupBy('tests.id, tests.name')
            ->orderBy('tests.id', 'DESC')
            ->limit(100)
            ->get()
            ->getResultArray();

        return view('admin/kiosk/live', [
            'title'       => 'Monitoring Kiosk Real-Time',
            'activeTests' => $activeTests,
            // Perangkat sekolah dipakai bergilir. Blokir yang terlupakan akan
            // mengunci siswa berikutnya, jadi jumlahnya harus selalu terlihat.
            'bannedCount' => (new KioskBannedDeviceModel())->countActive(),
        ]);
    }

    public function data()
    {
        $testId = (int) $this->request->getGet('test_id');
        if ($testId <= 0) {
            return $this->response->setStatusCode(400)->setJSON(['status' => 'error', 'message' => 'test_id wajib']);
        }

        $db            = \Config\Database::connect();
        $hasReasonCols = AttemptReasonSchema::hasColumns($db);
        $selectCols    = 'test_attempts.id AS attempt_id, test_attempts.user_id, '
            . 'test_attempts.status AS attempt_status, test_attempts.cheat_strikes, '
            . 'users.firstname, users.lastname, users.username, users.is_active';
        if ($hasReasonCols) {
            $selectCols .= ', test_attempts.pause_reason';
        }

        $rawAttempts = $db->table('test_attempts')
            ->select($selectCols)
            ->join('users', 'users.id = test_attempts.user_id')
            ->where('test_attempts.test_id', $testId)
            ->where('users.deleted_at', null)
            ->whereIn('test_attempts.status', AttemptStatus::activeQueryValues())
            ->orderBy('test_attempts.id', 'DESC')
            ->get()
            ->getResultArray();

        // Deduplikasi per user_id agar attempt terbaru menang bila ada duplikasi baris.
        $latestByUser = [];
        foreach ($rawAttempts as $row) {
            $uid = (int) ($row['user_id'] ?? 0);
            if ($uid <= 0 || isset($latestByUser[$uid])) {
                continue;
            }
            $latestByUser[$uid] = $row;
        }
        $attempts = array_values($latestByUser);
        usort($attempts, static fn (array $a, array $b): int => (int) ($a['attempt_id'] ?? 0) <=> (int) ($b['attempt_id'] ?? 0));

        $redis        = null;
        $redisHealthy = false;
        try {
            $redis        = RedisClient::getInstance();
            $redisHealthy = ($redis !== null);
        } catch (\Throwable $e) {
            $redis        = null;
            $redisHealthy = false;
        }

        $now      = time();
        $students = [];
        $missingDeviceUserIds = [];

        foreach ($attempts as $attempt) {
            $userId       = (int) $attempt['user_id'];
            $attemptId    = (int) $attempt['attempt_id'];
            $attemptRaw   = (int) ($attempt['attempt_status'] ?? 0);
            $strikes      = (int) ($attempt['cheat_strikes'] ?? 0);
            $userIsActive = ((int) ($attempt['is_active'] ?? 1)) === 1;
            $storedPause  = $hasReasonCols ? ($attempt['pause_reason'] ?? null) : null;
            $pauseReason  = AttemptStatus::resolveEffectivePauseReason($attemptRaw, $userIsActive, $strikes, $storedPause);

            $presenceState = $redisHealthy ? 'offline' : 'redis_degraded';
            $device        = [
                'battery'       => -1,
                'charging'      => false,
                'network'       => 'unknown',
                'app_version'   => '',
                'device_id'     => '',
                'overlay_guard' => null,
                'pinned'        => null,
                'dnd'           => null,
                'last_seen'     => null,
            ];

            if ($redisHealthy && $redis !== null) {
                try {
                    $info = $redis->hGetAll("kiosk_live:{$testId}:{$userId}");
                    if (is_array($info) && !empty($info)) {
                        $ts = (int) ($info['ts'] ?? 0);
                        if ($ts > 0) {
                            $age = max(0, $now - $ts);
                            if ($age <= self::ONLINE_SECONDS) {
                                $presenceState = 'online';
                            } elseif ($age <= self::STALE_SECONDS) {
                                $presenceState = 'stale';
                            } else {
                                $presenceState = 'offline';
                            }
                        }

                        $device = [
                            'battery'       => (int) ($info['battery'] ?? -1),
                            'charging'      => ($info['charging'] ?? '0') === '1',
                            'network'       => (string) ($info['network'] ?? 'unknown'),
                            'app_version'   => (string) ($info['app_version'] ?? ''),
                            'device_id'     => (string) ($info['device_id'] ?? ''),
                            'overlay_guard' => array_key_exists('overlay_guard', $info)
                                ? $info['overlay_guard'] === '1'
                                : null,
                            'pinned'        => ($info['pinned'] ?? 'unknown') === '1'
                                ? true
                                : (($info['pinned'] ?? 'unknown') === '0' ? false : null),
                            // null = perangkat versi lama yang belum mengirim field
                            // ini; sengaja dibedakan dari "off" agar pengawas tidak
                            // membaca ketiadaan data sebagai kebijakan yang mati.
                            'dnd'           => in_array($info['dnd'] ?? '', ['on', 'off', 'waived'], true)
                                ? $info['dnd']
                                : null,
                            'last_seen'     => $ts > 0 ? date('Y-m-d H:i:s', $ts) : null,
                        ];
                    }
                } catch (\Throwable $e) {
                    log_message('warning', 'KioskLiveController gagal baca kiosk_live Redis: ' . $e->getMessage());
                    $redisHealthy  = false;
                    $presenceState = 'redis_degraded';
                }
            }

            if ($device['device_id'] === '' && $redisHealthy && $redis !== null) {
                try {
                    $boundRaw = $redis->get(SessionTakeover::deviceKey($userId));
                    if (is_string($boundRaw)) {
                        $bound = trim($boundRaw);
                        if (DeviceBan::isValidDeviceId($bound)) {
                            $device['device_id'] = $bound;
                        }
                    }
                } catch (\Throwable $e) {
                    // Fallback DB di bawah tetap berjalan.
                }
            }

            if ($device['device_id'] === '') {
                $missingDeviceUserIds[$userId] = $userId;
            }

            $students[] = array_merge([
                'user_id'              => $userId,
                'username'             => $attempt['username'],
                'firstname'            => $attempt['firstname'],
                'lastname'             => $attempt['lastname'],
                'attempt_id'           => $attemptId,
                'attempt_status'       => $attemptRaw,
                'cheat_strikes'        => $strikes,
                'pause_reason'         => $pauseReason,
                'user_is_active'       => $userIsActive ? 1 : 0,
                'account_banned'       => !$userIsActive,
                'kiosk_presence_state' => $presenceState,
                'status'               => $presenceState,
            ], $device);
        }

        // Fallback device_id dari exam_kiosk_events (kiosk_online) dan kiosk_banned_devices.
        $fallbackDevices = $this->resolveFallbackDevices($db, $testId, array_values($missingDeviceUserIds));

        foreach ($students as &$student) {
            $uid = (int) $student['user_id'];
            if ($student['device_id'] === '' && isset($fallbackDevices[$uid])) {
                $student['device_id'] = $fallbackDevices[$uid];
            }
            $devId = (string) $student['device_id'];
            $student['device_ban_state'] = (DeviceBan::isValidDeviceId($devId) && DeviceBan::isBanned($devId))
                ? 'active'
                : 'none';
        }
        unset($student);

        return $this->response->setJSON([
            'test_id'         => $testId,
            'now'             => $now,
            'redis_available' => $redisHealthy,
            'banned_count'    => (new KioskBannedDeviceModel())->countActive(),
            'students'        => $students,
        ]);
    }

    /**
     * Tindakan pengawas pada Live EXAMBRO (khusus sesi kiosk & perangkat).
     * POST { test_id, user_id, action: eject|resume_kiosk|ban_device|unlock_device, reason?, device_id? }
     */
    public function action()
    {
        $body = null;
        try {
            $rawBody = (string) $this->request->getBody();
            if ($rawBody !== '' && str_contains(strtolower($this->request->getHeaderLine('Content-Type')), 'application/json')) {
                $body = $this->request->getJSON(true);
            }
        } catch (\Throwable $e) {
            $body = null;
        }
        if (!is_array($body)) {
            $body = $this->request->getPost();
        }

        $testId   = (int) ($body['test_id'] ?? 0);
        $userId   = (int) ($body['user_id'] ?? 0);
        $action   = trim((string) ($body['action'] ?? ''));
        $reason   = (string) ($body['reason'] ?? '');
        $deviceId = trim((string) ($body['device_id'] ?? ''));
        $actorId  = (int) session('user_id');

        if (in_array($action, ['lock', 'eject_lock'], true)) {
            return $this->response->setStatusCode(400)->setJSON([
                'status'  => 'error',
                'reason'  => 'moved_to_suspend',
                'message' => 'Pengelolaan blokir/buka blokir akun dipindahkan ke menu Keamanan (/admin/suspend).',
            ]);
        }

        if (!in_array($action, self::KIOSK_LIVE_ACTIONS, true)) {
            return $this->response->setStatusCode(400)->setJSON([
                'status'  => 'error',
                'message' => 'Aksi tidak dikenal.',
            ]);
        }

        if ($action === 'unlock_device') {
            if (!DeviceBan::isValidDeviceId($deviceId)) {
                return $this->response->setStatusCode(400)->setJSON([
                    'status'  => 'error',
                    'message' => 'ID perangkat tidak sah atau kosong.',
                ]);
            }

            $unlockResult = DeviceBan::unlock($deviceId, $actorId);
            return $this->response
                ->setStatusCode($unlockResult['ok'] ? 200 : 400)
                ->setJSON([
                    'status'  => $unlockResult['ok'] ? 'success' : 'error',
                    'message' => $unlockResult['message'],
                ]);
        }

        if ($testId <= 0 || $userId <= 0) {
            return $this->response->setStatusCode(400)->setJSON([
                'status'  => 'error',
                'message' => 'test_id dan user_id wajib.',
            ]);
        }

        if ($action === 'ban_device') {
            if (!DeviceBan::isValidDeviceId($deviceId)) {
                return $this->response->setStatusCode(400)->setJSON([
                    'status'  => 'error',
                    'message' => 'Perangkat ini belum melaporkan ID — aplikasinya perlu diperbarui.',
                ]);
            }

            $banResult = DeviceBan::ban($deviceId, $reason, $actorId, $userId, $testId);
            if (!$banResult['ok']) {
                return $this->response->setStatusCode(400)->setJSON([
                    'status'  => 'error',
                    'message' => $banResult['message'],
                ]);
            }

            // Blokir perangkat SEKALIGUS mengeluarkan sesi berjalan; akun TIDAK dikunci.
            $ejectResult = (new ProctorAction())->eject($testId, $userId, $actorId, 'Perangkat diblokir pengawas', 'device_ban_eject');

            return $this->response->setJSON([
                'status'  => 'success',
                'message' => $banResult['message'] . ' ' . $ejectResult['message'],
            ]);
        }

        if ($action === 'resume_kiosk') {
            $res = AttemptTransition::resumeKioskPausedAttempt(
                \Config\Database::connect(),
                new TestAttemptModel(),
                $testId,
                $userId,
                $actorId
            );

            $httpCode = $res['ok'] ? 200 : match ($res['code']) {
                'not_found' => 404,
                'db_error'  => 500,
                default     => 409,
            };

            return $this->response->setStatusCode($httpCode)->setJSON([
                'status'     => $res['ok'] ? 'success' : 'error',
                'code'       => $res['code'],
                'attempt_id' => $res['attempt_id'] ?? null,
                'message'    => $res['message'],
            ]);
        }

        // action === 'eject'
        $result = (new ProctorAction())->eject($testId, $userId, $actorId, $reason, 'proctor_eject');

        return $this->response
            ->setStatusCode($result['ok'] ? 200 : 409)
            ->setJSON([
                'status'       => $result['ok'] ? 'success' : 'error',
                'attempt_id'   => $result['attempt_id'] ?? 0,
                'pause_reason' => $result['pause_reason'] ?? null,
                'message'      => $result['message'],
            ]);
    }

    /**
     * @param list<int> $userIds
     * @return array<int, string>
     */
    private function resolveFallbackDevices(object $db, int $testId, array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $found = [];

        try {
            $eventRows = $db->table('exam_kiosk_events')
                ->select('student_id, event_details')
                ->where('exam_session_id', $testId)
                ->where('event_type', 'kiosk_online')
                ->whereIn('student_id', $userIds)
                ->orderBy('id', 'DESC')
                ->get()
                ->getResultArray();

            foreach ($eventRows as $row) {
                $uid = (int) ($row['student_id'] ?? 0);
                if ($uid <= 0 || isset($found[$uid])) {
                    continue;
                }
                $details = json_decode((string) ($row['event_details'] ?? ''), true);
                if (is_array($details)) {
                    $dev = trim((string) ($details['device_id'] ?? ''));
                    if (DeviceBan::isValidDeviceId($dev)) {
                        $found[$uid] = $dev;
                    }
                }
            }
        } catch (\Throwable $e) {
            log_message('warning', 'KioskLiveController fallback exam_kiosk_events gagal: ' . $e->getMessage());
        }

        $stillMissing = array_values(array_filter($userIds, static fn (int $uid): bool => !isset($found[$uid])));
        if ($stillMissing === []) {
            return $found;
        }

        try {
            $banRows = $db->table('kiosk_banned_devices')
                ->select('last_user_id, device_id')
                ->where('unlocked_at', null)
                ->whereIn('last_user_id', $stillMissing)
                ->orderBy('id', 'DESC')
                ->get()
                ->getResultArray();

            foreach ($banRows as $row) {
                $uid = (int) ($row['last_user_id'] ?? 0);
                if ($uid <= 0 || isset($found[$uid])) {
                    continue;
                }
                $dev = trim((string) ($row['device_id'] ?? ''));
                if (DeviceBan::isValidDeviceId($dev)) {
                    $found[$uid] = $dev;
                }
            }
        } catch (\Throwable $e) {
            log_message('warning', 'KioskLiveController fallback kiosk_banned_devices gagal: ' . $e->getMessage());
        }

        return $found;
    }
}
