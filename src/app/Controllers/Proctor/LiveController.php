<?php

namespace App\Controllers\Proctor;

use App\Controllers\BaseController;
use App\Libraries\AttemptReasonSchema;
use App\Libraries\AttemptStatus;
use App\Libraries\DeviceFlagService;
use App\Libraries\PresencePolicy;
use App\Libraries\ProctorAction;
use App\Libraries\ProctorScope;
use App\Libraries\RedisClient;
use App\Libraries\RolePolicy;
use App\Libraries\SessionInvalidation;
use App\Libraries\WebSocketServerHandler;
use App\Libraries\WebSocketToken;
use App\Libraries\WebSocketUrl;
use App\Models\ActivityLogModel;
use App\Models\SettingModel;
use App\Models\TestAttemptModel;
use App\Models\TestModel;

class LiveController extends BaseController
{
    public const WS_PRESENCE_FRESH_SECONDS      = PresencePolicy::WS_PRESENCE_FRESH_SECONDS;
    public const KIOSK_ONLINE_FRESH_SECONDS     = PresencePolicy::KIOSK_ONLINE_FRESH_SECONDS;
    public const KIOSK_STALE_FRESH_SECONDS      = PresencePolicy::KIOSK_STALE_FRESH_SECONDS;
    public const WEB_RECENT_SECONDS             = PresencePolicy::ONLINE_WINDOW_SECONDS;
    public const SCHEDULE_RECENT_GRACE_SECONDS  = 3600;

    protected TestModel $testModel;
    protected TestAttemptModel $attemptModel;
    protected SettingModel $settingModel;

    public function __construct(
        ?TestModel $testModel = null,
        ?TestAttemptModel $attemptModel = null,
        ?SettingModel $settingModel = null
    ) {
        $this->testModel    = $testModel ?? new TestModel();
        $this->attemptModel = $attemptModel ?? new TestAttemptModel();
        $this->settingModel = $settingModel ?? new SettingModel();
    }

    public static function resolveScheduleState(object $exam, ?int $now = null): string
    {
        $now   = $now ?? time();
        $begin = !empty($exam->begin_time) ? strtotime((string) $exam->begin_time) : false;
        $end   = !empty($exam->end_time) ? strtotime((string) $exam->end_time) : false;

        if ($begin !== false && $now < $begin) {
            return 'scheduled';
        }
        if ($end !== false && $now > $end) {
            return ($now <= ($end + self::SCHEDULE_RECENT_GRACE_SECONDS)) ? 'ended_recent' : 'ended';
        }

        return 'running';
    }

    private function canAccessTestForRole(object $test, string $role): bool
    {
        if (!RolePolicy::canAccessProctor($role)) {
            return false;
        }
        if (RolePolicy::isTestOwnerScoped($role)) {
            return (int) ($test->user_id ?? 0) === $this->actorUserId();
        }
        if (RolePolicy::normalize($role) === RolePolicy::ROLE_PROCTOR) {
            return ProctorScope::canAccessTest($role, $this->actorUserId(), (int) ($test->id ?? 0));
        }
        return true;
    }

    private function canAccessStudentForRole(int $studentUserId, string $role): bool
    {
        if (RolePolicy::normalize($role) !== RolePolicy::ROLE_PROCTOR) {
            return true;
        }
        return ProctorScope::canAccessStudent($role, $this->actorUserId(), $studentUserId);
    }

    private function resolveMaxStrikes(): int
    {
        return max(1, min(255, (int) $this->settingModel->getValue('max_cheat_strikes', 2)));
    }

    /**
     * Bangun snapshot peserta ujian secara eksplisit beserta multi-signal presence
     * (`ws_connected`, `kiosk_heartbeat_state`, `web_recent`, `presence_state`)
     * dan reason pause/completion yang ternormalisasi.
     *
     * @return list<array<string, mixed>>
     */
    public function buildParticipantsSnapshot(
        int $testId,
        ?object $redis = null,
        ?object $db = null,
        ?int $now = null,
        ?array $allowedGroupIds = null
    ): array {
        if ($allowedGroupIds !== null && $allowedGroupIds === []) {
            return [];
        }

        $db  = $db ?? \Config\Database::connect();
        $now = $now ?? time();

        $hasReasonCols = AttemptReasonSchema::hasColumns($db);
        $selectCols    = 'test_attempts.id as attempt_id, test_attempts.user_id, test_attempts.status, '
            . 'test_attempts.cheat_strikes, test_attempts.started_at, test_attempts.finished_at, '
            . 'test_attempts.updated_at, users.firstname, users.lastname, users.username, '
            . 'users.is_active, users.last_active_at';
        if ($hasReasonCols) {
            $selectCols .= ', test_attempts.pause_reason, test_attempts.completion_reason';
        }

        $builder = $db->table('test_attempts')
            ->select($selectCols)
            ->join('users', 'users.id = test_attempts.user_id')
            ->where('test_attempts.test_id', $testId)
            ->where('users.deleted_at', null);

        if ($allowedGroupIds !== null) {
            $cleanGroupIds = array_values(array_unique(array_filter(array_map('intval', $allowedGroupIds), static fn (int $id): bool => $id > 0)));
            if ($cleanGroupIds === []) {
                return [];
            }
            $builder->join('user_groups', 'user_groups.user_id = test_attempts.user_id')
                ->whereIn('user_groups.group_id', $cleanGroupIds);
        }

        $queryRes = $builder->orderBy('test_attempts.id', 'DESC')->get();

        $rawRows = $queryRes ? $queryRes->getResultArray() : [];

        // Deduplikasi per user_id agar attempt terbaru menang bila ada duplikasi baris.
        $latestByUser = [];
        foreach ($rawRows as $row) {
            $uid = (int) ($row['user_id'] ?? 0);
            if ($uid <= 0 || isset($latestByUser[$uid])) {
                continue;
            }
            $latestByUser[$uid] = $row;
        }
        $attempts = array_values($latestByUser);
        usort($attempts, static fn (array $a, array $b): int => (int) ($a['attempt_id'] ?? 0) <=> (int) ($b['attempt_id'] ?? 0));

        $redisAvailable = $redis !== null;
        $activeUserSet  = [];
        $wsPresenceMap  = [];
        $kioskTsByUser  = [];

        if ($redisAvailable) {
            try {
                if (method_exists($redis, 'zRangeByScore')) {
                    $activeUsers = $redis->zRangeByScore('active_sessions', $now - self::WEB_RECENT_SECONDS, '+inf');
                    if (is_array($activeUsers)) {
                        foreach ($activeUsers as $rawUid) {
                            $activeUserSet[(int) $rawUid] = true;
                        }
                    }
                }
            } catch (\Throwable $e) {
                log_message('warning', 'LiveController Redis active_sessions read failed: ' . $e->getMessage());
            }

            try {
                if (method_exists($redis, 'hGetAll')) {
                    $rawWs = $redis->hGetAll(WebSocketServerHandler::wsPresenceKey($testId));
                    if (is_array($rawWs)) {
                        foreach ($rawWs as $k => $v) {
                            $wsPresenceMap[(int) $k] = (int) $v;
                        }
                    }
                }
            } catch (\Throwable $e) {
                log_message('warning', 'LiveController Redis ws_presence read failed: ' . $e->getMessage());
            }
        }

        $userIds     = array_map(static fn (array $a): int => (int) ($a['user_id'] ?? 0), $attempts);
        $deviceFlags = DeviceFlagService::hydrateForTest($testId, $userIds, $redis, $db);

        if ($redisAvailable && $userIds !== []) {
            try {
                $hasHGet    = method_exists($redis, 'hGet');
                $hasHGetAll = method_exists($redis, 'hGetAll');
                foreach ($userIds as $uid) {
                    $kioskKey = "kiosk_live:{$testId}:{$uid}";
                    $ts       = null;
                    if ($hasHGet) {
                        $val = $redis->hGet($kioskKey, 'ts');
                        if ($val !== false && $val !== null && $val !== '') {
                            $ts = $val;
                        }
                    }
                    if ($ts === null && $hasHGetAll) {
                        $hash = $redis->hGetAll($kioskKey);
                        if (is_array($hash) && isset($hash['ts']) && $hash['ts'] !== '') {
                            $ts = $hash['ts'];
                        }
                    }
                    $kioskTsByUser[$uid] = $ts;
                }
            } catch (\Throwable $e) {
                log_message('warning', 'LiveController Redis kiosk_live read failed: ' . $e->getMessage());
            }
        }

        foreach ($attempts as &$attempt) {
            $uid            = (int) ($attempt['user_id'] ?? 0);
            $attemptEnum    = AttemptStatus::fromRaw($attempt['status'] ?? null) ?? AttemptStatus::ACTIVE;
            $status         = $attemptEnum->value;
            $strikes        = (int) ($attempt['cheat_strikes'] ?? 0);
            $userIsActive   = ((int) ($attempt['is_active'] ?? 1)) === 1;
            $storedPause    = $hasReasonCols ? ($attempt['pause_reason'] ?? null) : null;
            $storedComplete = $hasReasonCols ? ($attempt['completion_reason'] ?? null) : null;

            $attempt['attempt_id']        = (int) ($attempt['attempt_id'] ?? 0);
            $attempt['user_id']           = $uid;
            $attempt['status']            = $status;
            $attempt['cheat_strikes']     = $strikes;
            $attempt['is_active']         = $userIsActive ? 1 : 0;
            $attempt['pause_reason']      = AttemptStatus::resolveEffectivePauseReason($status, $userIsActive, $strikes, $storedPause);
            $attempt['completion_reason'] = $attemptEnum === AttemptStatus::COMPLETED
                ? AttemptStatus::normalizeCompletionReason($storedComplete)
                : 'none';

            // Multi-signal presence evaluation
            $wsTs        = (int) ($wsPresenceMap[$uid] ?? 0);
            $wsConnected = $redisAvailable && $wsTs > 0 && ($now - $wsTs) <= self::WS_PRESENCE_FRESH_SECONDS;

            $rawKioskTs = $kioskTsByUser[$uid] ?? null;
            $kioskState = 'none';
            if ($rawKioskTs !== null && $rawKioskTs !== false && $rawKioskTs !== '') {
                $kioskAge = max(0, $now - (int) $rawKioskTs);
                if ($kioskAge <= self::KIOSK_ONLINE_FRESH_SECONDS) {
                    $kioskState = 'online';
                } elseif ($kioskAge <= self::KIOSK_STALE_FRESH_SECONDS) {
                    $kioskState = 'stale';
                } else {
                    $kioskState = 'expired';
                }
            }

            $lastActiveTs = !empty($attempt['last_active_at']) ? strtotime((string) $attempt['last_active_at']) : false;
            $dbRecent     = $lastActiveTs !== false && ($now - $lastActiveTs) <= self::WEB_RECENT_SECONDS;
            $webRecent    = $redisAvailable ? (isset($activeUserSet[$uid]) || $dbRecent) : $dbRecent;

            if (!$redisAvailable) {
                $presenceState = 'unknown_degraded';
            } elseif ($wsConnected) {
                $presenceState = 'live_ws';
            } elseif ($kioskState === 'online' || $kioskState === 'stale') {
                $presenceState = 'kiosk_only';
            } elseif ($webRecent) {
                $presenceState = 'http_recent';
            } else {
                $presenceState = 'offline';
            }

            $attempt['ws_connected']          = $wsConnected;
            $attempt['kiosk_heartbeat_state'] = $kioskState;
            $attempt['web_recent']            = $webRecent;
            $attempt['presence_state']        = $presenceState;
            $attempt['is_online']             = in_array($presenceState, ['live_ws', 'kiosk_only', 'http_recent'], true)
                && $attemptEnum->canAcceptWork();

            $flag                              = $deviceFlags[$uid] ?? null;
            $attempt['device_class']           = (string) ($flag['device_class'] ?? '');
            $attempt['access_mode']            = (string) ($flag['access_mode'] ?? 'web_standard');
            $attempt['kiosk_bypass']           = !empty($flag['kiosk_bypass']);
            $attempt['fullscreen_status']      = (string) ($flag['fullscreen_status'] ?? '');
            $attempt['device_flag_updated_at'] = $flag['updated_at'] ?? null;
        }
        unset($attempt);

        return $attempts;
    }

    public function monitor($testId)
    {
        $session = session();
        $role    = (string) ($session->get('role') ?? '');
        $testId  = (int) $testId;

        $test = $this->testModel->find($testId);
        if (!$test) {
            return redirect()->to('/proctor')->with('error', 'Ujian tidak ditemukan.');
        }
        if (!$this->canAccessTestForRole($test, $role)) {
            return $this->denyOwnershipRedirect('/proctor', 'Anda tidak memiliki akses untuk memantau ujian ini.');
        }

        $actorId         = $this->actorUserId();
        $allowedGroupIds = ProctorScope::assignedGroupIds($role, $actorId);
        $scopeGroupNames = ProctorScope::assignedGroupNames($role, $actorId);
        $redis           = RedisClient::getInstance();
        $attempts        = $this->buildParticipantsSnapshot($testId, $redis, null, null, $allowedGroupIds);

        // Terbitkan WebSocket token pengawas (nullable bila Redis down/gagal tulis)
        $proctorToken = WebSocketToken::issueProctorToken(
            (int) $session->get('user_id'),
            $testId,
            SessionInvalidation::normalizeVersion($session->get('auth_version') ?? 1),
            $redis,
            false
        );

        $wsUrl = WebSocketUrl::resolve($this->settingModel);

        $userName = trim((string) ($session->get('firstname') ?? '') . ' ' . (string) ($session->get('lastname') ?? ''));
        if ($userName === '') {
            $userName = (string) ($session->get('username') ?? 'Pengawas');
        }

        $allowProctorForceFinish = (bool) $this->settingModel->getValue('allow_proctor_force_finish', true);
        $allowGuruForceFinish    = (bool) $this->settingModel->getValue('allow_guru_force_finish', false);
        $allowProctorEject       = (bool) $this->settingModel->getValue('allow_proctor_eject', true);
        $allowProctorSuspend     = (bool) $this->settingModel->getValue('allow_proctor_suspend', true);
        $canOpenSuspend          = RolePolicy::canAccessProctorSuspend($role, $allowProctorSuspend);
        $suspendUrl              = RolePolicy::normalize($role) === RolePolicy::ROLE_PROCTOR
            ? base_url('proctor/suspend')
            : base_url('admin/suspend');

        $data = [
            'title'                   => 'Live Proctoring: ' . $test->name,
            'test'                    => $test,
            'attempts'                => $attempts,
            'wsUrl'                   => $wsUrl,
            'proctorToken'            => $proctorToken,
            'redisAvailable'          => $redis !== null,
            'userRole'                => $role,
            'userName'                => $userName,
            'scopeGroupNames'         => $scopeGroupNames,
            'maxStrikes'              => $this->resolveMaxStrikes(),
            'scheduleState'           => self::resolveScheduleState($test),
            'canEject'                => RolePolicy::canEjectInLiveProctor($role, $allowProctorEject),
            'canUnbanExam'            => RolePolicy::canUnbanExamInLiveProctor($role),
            'canForceFinish'          => RolePolicy::canForceFinishInLiveProctor($role, $allowProctorForceFinish, $allowGuruForceFinish),
            'canUndoForceFinish'      => RolePolicy::canUndoForceFinish($role),
            'allowProctorForceFinish' => $allowProctorForceFinish,
            'canReport'               => RolePolicy::canReportToAdmin($role),
            'canReceiveProctorReport' => RolePolicy::canReceiveProctorReports($role),
            'canOpenSuspend'          => $canOpenSuspend,
            'suspendUrl'              => $suspendUrl,
        ];

        return view('proctor/live', $data);
    }

    public function snapshot($testId)
    {
        $session = session();
        $userId  = (int) ($session->get('user_id') ?? 0);
        $role    = (string) ($session->get('role') ?? '');
        $testId  = (int) $testId;

        if ($userId <= 0 || !RolePolicy::canAccessProctor($role)) {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Sesi berakhir atau tidak memiliki izin pengawasan.',
            ], 401);
        }

        $test = $this->testModel->find($testId);
        if (!$test) {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Ujian tidak ditemukan.',
            ], 404);
        }
        if (!$this->canAccessTestForRole($test, $role)) {
            return $this->denyOwnershipJson('Anda tidak memiliki akses untuk memantau ujian ini.');
        }

        $allowedGroupIds = ProctorScope::assignedGroupIds($role, $userId);
        $redis           = RedisClient::getInstance();
        $students        = $this->buildParticipantsSnapshot($testId, $redis, null, null, $allowedGroupIds);
        $refreshToken = in_array(strtolower((string) $this->request->getGet('refresh_token')), ['1', 'true'], true);

        $proctorToken = null;
        if ($refreshToken && $redis !== null) {
            $proctorToken = WebSocketToken::issueProctorToken(
                $userId,
                $testId,
                SessionInvalidation::normalizeVersion($session->get('auth_version') ?? 1),
                $redis,
                false
            );
        }

        return $this->protoResponse('ProctorSnapshotResponse', [
            'status'          => 'success',
            'test_id'         => $testId,
            'server_time_ms'  => (int) floor(microtime(true) * 1000),
            'schedule_state'  => self::resolveScheduleState($test),
            'max_strikes'     => $this->resolveMaxStrikes(),
            'redis_available' => $redis !== null,
            'proctor_token'   => $proctorToken,
            'ws_token'        => $proctorToken,
            'students'        => $students,
        ]);
    }

    public function ejectStudent()
    {
        $session           = session();
        $actorId           = (int) ($session->get('user_id') ?? 0);
        $role              = (string) ($session->get('role') ?? '');
        $allowProctorEject = (bool) $this->settingModel->getValue('allow_proctor_eject', true);

        if (!RolePolicy::canEjectInLiveProctor($role, $allowProctorEject)) {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Kewenangan mengeluarkan (Eject) peserta tidak aktif untuk peran Anda.',
            ], 403);
        }

        try {
            $input = $this->protoInput('ProctorActionRequest');
        } catch (\InvalidArgumentException $e) {
            return $this->protoError(['status' => 'error', 'message' => $e->getMessage()], 415);
        }

        $testId = (int) ($input['test_id'] ?? 0);
        $userId = (int) ($input['user_id'] ?? 0);
        $reason = trim((string) ($input['reason'] ?? ''));
        if ($reason === '') {
            $reason = RolePolicy::normalize($role) === RolePolicy::ROLE_PROCTOR
                ? 'Dikeluarkan oleh Pengawas dari sesi Live Proctor.'
                : 'Dikeluarkan oleh Admin dari sesi Live Proctor.';
        }
        $reason = mb_substr($reason, 0, 255);

        if ($testId <= 0 || $userId <= 0) {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Parameter test_id dan user_id wajib diisi.',
            ], 422);
        }

        $test = $this->testModel->find($testId);
        if (!$test) {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Ujian tidak ditemukan.',
            ], 404);
        }
        if (!$this->canAccessTestForRole($test, $role)) {
            return $this->denyOwnershipJson('Anda tidak memiliki akses terhadap ujian ini.');
        }
        if (!$this->canAccessStudentForRole($userId, $role)) {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Peserta tidak berada dalam ruang/grup yang Anda awasi.',
            ], 403);
        }

        $attempt = $this->attemptModel
            ->where('test_id', $testId)
            ->where('user_id', $userId)
            ->orderBy('id', 'DESC')
            ->first();

        if (!$attempt) {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Peserta tidak memiliki attempt pada ujian ini.',
            ], 404);
        }

        $attemptEnum = AttemptStatus::fromRaw($attempt->status ?? null);
        if ($attemptEnum === null || !$attemptEnum->canAcceptWork()) {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Sesi peserta sudah berstatus selesai atau terkunci permanen.',
            ], 409);
        }

        $ejectRes = (new ProctorAction())->eject($testId, $userId, $actorId, $reason, 'proctor_eject');
        if (empty($ejectRes['ok'])) {
            return $this->protoError([
                'status'  => 'error',
                'message' => (string) ($ejectRes['message'] ?? 'Gagal mengeluarkan peserta dari sesi ujian.'),
            ], 409);
        }

        return $this->protoResponse('ProctorActionResponse', [
            'status'         => 'success',
            'ok'             => true,
            'message'        => (string) ($ejectRes['message'] ?? 'Peserta berhasil dikeluarkan (Eject) dari sesi ujian.'),
            'attempt_id'     => (int) ($ejectRes['attempt_id'] ?? $attempt->id),
            'user_id'        => $userId,
            'test_id'        => $testId,
            'attempt_status' => AttemptStatus::PAUSED->value,
            'pause_reason'   => (string) ($ejectRes['pause_reason'] ?? 'proctor_eject'),
            'realtime'       => !empty($ejectRes['realtime']),
        ]);
    }

    public function unbanStudent()
    {
        $session = session();
        $actorId = (int) ($session->get('user_id') ?? 0);
        $role    = (string) ($session->get('role') ?? '');

        if (!RolePolicy::canUnbanExamInLiveProctor($role)) {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Anda tidak memiliki izin melepas kunci ujian.',
            ], 403);
        }

        try {
            $input = $this->protoInput('ProctorActionRequest');
        } catch (\InvalidArgumentException $e) {
            return $this->protoError(['status' => 'error', 'message' => $e->getMessage()], 415);
        }

        $testId           = (int) ($input['test_id'] ?? 0);
        $userId           = (int) ($input['user_id'] ?? 0);
        $reason           = trim((string) ($input['reason'] ?? ''));
        $rawResetOnly     = $input['reset_session_only'] ?? false;
        $resetSessionOnly = $rawResetOnly === true || in_array(
            strtolower(trim((string) $rawResetOnly)),
            ['1', 'true', 'yes', 'on'],
            true
        );

        if ($testId <= 0 || $userId <= 0) {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Parameter test_id dan user_id wajib diisi.',
            ], 422);
        }

        $test = $this->testModel->find($testId);
        if (!$test) {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Ujian tidak ditemukan.',
            ], 404);
        }
        if (!$this->canAccessTestForRole($test, $role)) {
            return $this->denyOwnershipJson('Anda tidak memiliki akses terhadap ujian ini.');
        }
        if (!$this->canAccessStudentForRole($userId, $role)) {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Peserta tidak berada dalam ruang/grup yang Anda awasi.',
            ], 403);
        }

        $res = (new ProctorAction())->unbanExamStudent(
            $testId,
            $userId,
            $actorId,
            $role,
            $reason,
            $resetSessionOnly
        );

        if (empty($res['ok'])) {
            return $this->protoError([
                'status'  => 'error',
                'message' => (string) ($res['message'] ?? 'Gagal membuka kunci peserta.'),
            ], (int) ($res['http_status'] ?? 409));
        }

        return $this->protoResponse('ProctorActionResponse', [
            'status'         => 'success',
            'ok'             => true,
            'mode'           => (string) ($res['mode'] ?? 'unban'),
            'message'        => (string) ($res['message'] ?? 'Berhasil.'),
            'attempt_id'     => (int) ($res['attempt_id'] ?? 0),
            'user_id'        => $userId,
            'test_id'        => $testId,
            'attempt_status' => (int) ($res['status'] ?? AttemptStatus::ACTIVE->value),
            'pause_reason'   => (string) ($res['pause_reason'] ?? 'none'),
            'realtime'       => !empty($res['realtime']),
        ]);
    }

    public function forceFinishStudent()
    {
        $session                 = session();
        $actorId                 = (int) ($session->get('user_id') ?? 0);
        $role                    = (string) ($session->get('role') ?? '');
        $allowProctorForceFinish = (bool) $this->settingModel->getValue('allow_proctor_force_finish', true);
        $allowGuruForceFinish    = (bool) $this->settingModel->getValue('allow_guru_force_finish', false);

        if (!RolePolicy::canForceFinishInLiveProctor($role, $allowProctorForceFinish, $allowGuruForceFinish)) {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Paksa kumpul langsung tidak diizinkan untuk peran Anda. Aktifkan toggle terkait di Pengaturan Keamanan Admin bila diperlukan.',
            ], 403);
        }

        try {
            $input = $this->protoInput('ProctorActionRequest');
        } catch (\InvalidArgumentException $e) {
            return $this->protoError(['status' => 'error', 'message' => $e->getMessage()], 415);
        }

        $testId = (int) ($input['test_id'] ?? 0);
        $userId = (int) ($input['user_id'] ?? 0);
        $reason = trim((string) ($input['reason'] ?? ''));

        if ($testId <= 0 || $userId <= 0) {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Parameter test_id dan user_id wajib diisi.',
            ], 422);
        }

        $test = $this->testModel->find($testId);
        if (!$test) {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Ujian tidak ditemukan.',
            ], 404);
        }
        if (!$this->canAccessTestForRole($test, $role)) {
            return $this->denyOwnershipJson('Anda tidak memiliki akses terhadap ujian ini.');
        }
        if (!$this->canAccessStudentForRole($userId, $role)) {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Peserta tidak berada dalam ruang/grup yang Anda awasi.',
            ], 403);
        }

        $res = (new ProctorAction())->forceFinish($testId, $userId, $actorId, $role, $reason);
        if (empty($res['ok'])) {
            return $this->protoError([
                'status'  => 'error',
                'message' => (string) ($res['message'] ?? 'Gagal memaksa kumpul ujian peserta.'),
            ], (int) ($res['http_status'] ?? 409));
        }

        return $this->protoResponse('ProctorActionResponse', [
            'status'            => 'success',
            'ok'                => true,
            'message'           => (string) ($res['message'] ?? 'Ujian peserta berhasil dikumpulkan paksa.'),
            'attempt_id'        => (int) ($res['attempt_id'] ?? 0),
            'user_id'           => $userId,
            'test_id'           => $testId,
            'attempt_status'    => AttemptStatus::COMPLETED->value,
            'completion_reason' => 'force_finish',
            'realtime'          => !empty($res['realtime']),
        ]);
    }

    public function undoForceFinishStudent()
    {
        $session = session();
        $actorId = (int) ($session->get('user_id') ?? 0);
        $role    = (string) ($session->get('role') ?? '');

        if (!RolePolicy::canUndoForceFinish($role)) {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Hanya Admin yang dapat membatalkan (Undo) paksa kumpul.',
            ], 403);
        }

        try {
            $input = $this->protoInput('ProctorActionRequest');
        } catch (\InvalidArgumentException $e) {
            return $this->protoError(['status' => 'error', 'message' => $e->getMessage()], 415);
        }

        $testId = (int) ($input['test_id'] ?? 0);
        $userId = (int) ($input['user_id'] ?? 0);
        $reason = trim((string) ($input['reason'] ?? ''));

        if ($testId <= 0 || $userId <= 0) {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Parameter test_id dan user_id wajib diisi.',
            ], 422);
        }

        $test = $this->testModel->find($testId);
        if (!$test) {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Ujian tidak ditemukan.',
            ], 404);
        }

        $res = (new ProctorAction())->undoForceFinish($testId, $userId, $actorId, $reason);
        if (empty($res['ok'])) {
            return $this->protoError([
                'status'  => 'error',
                'message' => (string) ($res['message'] ?? 'Gagal membatalkan paksa kumpul.'),
            ], (int) ($res['http_status'] ?? 409));
        }

        return $this->protoResponse('ProctorActionResponse', [
            'status'            => 'success',
            'ok'                => true,
            'message'           => (string) ($res['message'] ?? 'Paksa kumpul berhasil dibatalkan.'),
            'attempt_id'        => (int) ($res['attempt_id'] ?? 0),
            'user_id'           => $userId,
            'test_id'           => $testId,
            'attempt_status'    => AttemptStatus::ACTIVE->value,
            'completion_reason' => 'none',
            'realtime'          => !empty($res['realtime']),
        ]);
    }

    public function reportStudent()
    {
        $session = session();
        $actorId = (int) ($session->get('user_id') ?? 0);
        $role    = (string) ($session->get('role') ?? '');

        if (!RolePolicy::canAccessProctor($role)) {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Tidak memiliki izin pelaporan pengawasan.',
            ], 403);
        }

        try {
            $input = $this->protoInput('ProctorActionRequest');
        } catch (\InvalidArgumentException $e) {
            return $this->protoError(['status' => 'error', 'message' => $e->getMessage()], 415);
        }

        $userId = (int) ($input['user_id'] ?? 0);
        $testId = (int) ($input['test_id'] ?? 0);
        $action = trim((string) ($input['action'] ?? ''));
        $reason = trim((string) ($input['reason'] ?? ''));

        if ($userId <= 0 || $testId <= 0 || $reason === '' || $action === '') {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Data pelaporan tidak lengkap.',
            ], 422);
        }

        $reason = mb_substr($reason, 0, 500);

        $test = $this->testModel->find($testId);
        if (!$test) {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Ujian tidak ditemukan.',
            ], 404);
        }
        if (!$this->canAccessTestForRole($test, $role)) {
            return $this->denyOwnershipJson('Anda tidak memiliki akses untuk melaporkan peserta pada ujian ini.');
        }
        if (!$this->canAccessStudentForRole($userId, $role)) {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Peserta tidak berada dalam ruang/grup yang Anda awasi.',
            ], 403);
        }

        if (!in_array($action, ['ban', 'reset', 'force_finish'], true)) {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Aksi pelaporan tidak valid.',
            ], 422);
        }

        $db          = \Config\Database::connect();
        $participant = $db->table('test_attempts')
            ->select('test_attempts.id as attempt_id, users.username')
            ->join('users', 'users.id = test_attempts.user_id')
            ->where('test_attempts.test_id', $testId)
            ->where('test_attempts.user_id', $userId)
            ->where('users.deleted_at', null)
            ->orderBy('test_attempts.id', 'DESC')
            ->get()
            ->getRowArray();

        if (!$participant) {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Peserta tidak ditemukan pada ujian ini.',
            ], 404);
        }

        $studentUsername = (string) ($participant['username'] ?? '');
        $proctorName     = (string) ($session->get('username') ?? 'Pengawas');
        $createdAt       = date('Y-m-d H:i:s');

        $activityLog = new ActivityLogModel();
        $reportId    = $activityLog->log(
            'proctor_report',
            $actorId > 0 ? $actorId : null,
            'test_attempt',
            $testId,
            json_encode([
                'student_id'       => $userId,
                'attempt_id'       => (int) ($participant['attempt_id'] ?? 0),
                'student_username' => $studentUsername,
                'proctor_name'     => $proctorName,
                'suggested_action' => $action,
                'reason'           => $reason,
            ], JSON_UNESCAPED_UNICODE)
        );

        if ($reportId === false || $reportId <= 0) {
            return $this->protoError([
                'status'  => 'error',
                'message' => 'Gagal menyimpan laporan pengawas ke database.',
            ], 500);
        }

        try {
            $redis = RedisClient::getInstance();
            if ($redis) {
                $redis->publish('exam_events', json_encode([
                    'event'   => 'proctor_report_alert',
                    'test_id' => $testId,
                    'data'    => [
                        'id'               => (int) $reportId,
                        'actor_id'         => $actorId,
                        'student_id'       => $userId,
                        'test_id'          => $testId,
                        'student_username' => $studentUsername,
                        'proctor_name'     => $proctorName,
                        'suggested_action' => $action,
                        'reason'           => $reason,
                        'created_at'       => $createdAt,
                    ],
                ], JSON_UNESCAPED_UNICODE));
            }
        } catch (\Throwable $e) {
            log_message('error', 'Redis error on reportStudent: ' . $e->getMessage());
        }

        return $this->protoResponse('ProctorActionResponse', [
            'status'    => 'success',
            'ok'        => true,
            'report_id' => (int) $reportId,
            'message'   => 'Laporan berhasil dikirim ke Admin',
        ]);
    }
}
