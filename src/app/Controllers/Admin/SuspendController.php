<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\ProctorScope;
use App\Libraries\RolePolicy;
use App\Libraries\SessionTakeover;
use App\Libraries\StudentAccessRequestService;
use App\Models\SettingModel;
use App\Models\TestAttemptModel;
use App\Models\UserModel;

class SuspendController extends BaseController
{
    protected UserModel $userModel;
    protected TestAttemptModel $attemptModel;
    protected StudentAccessRequestService $accessRequestService;
    protected SettingModel $settingModel;

    public function __construct()
    {
        $this->userModel = new UserModel();
        $this->attemptModel = new TestAttemptModel();
        $this->accessRequestService = new StudentAccessRequestService();
        $this->settingModel = new SettingModel();
    }

    private function currentActorRole(): string
    {
        return RolePolicy::normalize((string) (session('role') ?? ''));
    }

    private function currentActorId(): int
    {
        return (int) (session('user_id') ?? 0);
    }

    private function currentActorName(): string
    {
        return trim((string) (session('fullname') ?: session('username') ?: 'Admin/Pengawas'));
    }

    private function isProctorContext(): bool
    {
        return $this->currentActorRole() === RolePolicy::ROLE_PROCTOR;
    }

    private function suspendBasePath(): string
    {
        return $this->isProctorContext() ? '/proctor/suspend' : '/admin/suspend';
    }

    /**
     * Guard akses Suspend & Lock: Admin selalu diizinkan; Proktor hanya bila
     * toggle `allow_proctor_suspend` aktif; Guru/lainnya ditolak.
     */
    private function guardSuspendAccess(bool $json = false)
    {
        $role  = $this->currentActorRole();
        $allow = (bool) $this->settingModel->getValue('allow_proctor_suspend', true);
        if (RolePolicy::canAccessProctorSuspend($role, $allow)) {
            return null;
        }

        $msg = 'Akses Suspend & Lock tidak aktif untuk peran Anda. Aktifkan di Pengaturan Keamanan Admin.';
        if ($json || $this->request->isAJAX()) {
            return $this->response->setStatusCode(403)->setJSON(['status' => 'error', 'message' => $msg]);
        }

        return redirect()->to(RolePolicy::homePath($role))->with('error', $msg);
    }

    private function guardStudentInScope(int $studentUserId, bool $json = false)
    {
        $role    = $this->currentActorRole();
        $actorId = $this->currentActorId();
        if (ProctorScope::canAccessStudent($role, $actorId, $studentUserId)) {
            return null;
        }

        $msg = 'Siswa tidak berada dalam ruang/grup yang Anda awasi.';
        if ($json || $this->request->isAJAX()) {
            return $this->response->setStatusCode(403)->setJSON(['status' => 'error', 'message' => $msg]);
        }

        return redirect()->to($this->suspendBasePath())->with('error', $msg);
    }

    public function index()
    {
        if ($deny = $this->guardSuspendAccess()) {
            return $deny;
        }

        $role            = $this->currentActorRole();
        $actorId         = $this->currentActorId();
        $allowedGroupIds = ProctorScope::assignedGroupIds($role, $actorId);
        $scopeGroupNames = ProctorScope::assignedGroupNames($role, $actorId);
        $canUnblockIp    = ($role === RolePolicy::ROLE_ADMIN) || ($allowedGroupIds === null);
        $search          = $this->request->getGet('search');

        $this->userModel->select('users.id, users.username, users.firstname, users.lastname, users.is_active, users.created_at')
            ->select('(SELECT COUNT(*) FROM test_attempts ta WHERE ta.user_id = users.id) as total_attempts')
            ->select('(SELECT COUNT(*) FROM test_attempts ta2 WHERE ta2.user_id = users.id AND ta2.status = 1) as active_attempts')
            ->select('(SELECT SUM(ta3.cheat_strikes) FROM test_attempts ta3 WHERE ta3.user_id = users.id) as total_strikes')
            ->where('users.role', 'siswa');

        if ($allowedGroupIds !== null) {
            $scopedStudentIds = ProctorScope::studentIdsInGroups($allowedGroupIds);
            if ($scopedStudentIds === []) {
                $this->userModel->where('users.id', 0);
            } else {
                $this->userModel->whereIn('users.id', $scopedStudentIds);
            }
        }

        if (!empty($search)) {
            $this->userModel->groupStart()
                ->like('users.username', $search)
                ->orLike('users.firstname', $search)
                ->orLike('users.lastname', $search)
                ->groupEnd();
        }

        $this->userModel->orderBy('users.is_active', 'ASC')
            ->orderBy('users.username', 'ASC');

        $users = $this->userModel->paginate(20, 'users');
        $pager = $this->userModel->pager;

        return view('admin/suspend/index', [
            'users'           => $users,
            'pager'           => $pager,
            'search'          => $search,
            'ipBlocks'        => $canUnblockIp ? \App\Libraries\LoginThrottle::activeBlocks() : [],
            'ipBlockMax'      => \App\Libraries\LoginThrottle::maxAttempts(),
            'canUnblockIp'    => $canUnblockIp,
            'layout'          => $this->isProctorContext() ? 'layouts/proctor' : 'layouts/admin',
            'suspendBasePath' => $this->suspendBasePath(),
            'scopeGroupNames' => $scopeGroupNames,
        ]);
    }

    public function bulkAction()
    {
        if ($deny = $this->guardSuspendAccess()) {
            return $deny;
        }

        $action  = $this->request->getPost('action');
        $userIds = $this->request->getPost('user_ids');
        $base    = $this->suspendBasePath();

        if (empty($userIds) || !is_array($userIds)) {
            return redirect()->to($base)->with('error', 'Pilih minimal satu user.');
        }

        $role    = $this->currentActorRole();
        $actorId = $this->currentActorId();
        $count   = 0;
        $skipped = 0;
        foreach ($userIds as $id) {
            $uid = (int) $id;
            if (!ProctorScope::canAccessStudent($role, $actorId, $uid)) {
                $skipped++;
                continue;
            }
            $user = $this->userModel->find($uid);
            if ($user && RolePolicy::normalize((string) ($user->role ?? '')) === RolePolicy::ROLE_SISWA) {
                $ok = true;
                if ($action === 'ban') {
                    $this->_doBan($uid);
                } elseif ($action === 'unban') {
                    $ok = $this->_doRelease($uid);
                } elseif ($action === 'reset_login') {
                    $ok = $this->_doResetLogin($uid);
                } elseif ($action === 'reset_strikes') {
                    $ok = $this->_doResetStrikes($uid);
                }
                if ($ok) {
                    $count++;
                }
            }
        }

        if ($count === 0) {
            $err = $skipped > 0
                ? 'Semua user terpilih berada di luar ruang/grup yang Anda awasi.'
                : 'Aksi massal gagal dijalankan pada user terpilih.';
            return redirect()->to($base)->with('error', $err);
        }

        return redirect()->to($base)->with('success', "Aksi massal berhasil diterapkan pada {$count} user.");
    }

    /**
     * Ban a user: set is_active = 0 and lock all their active attempts.
     *
     * Logikanya tinggal di App\Libraries\ProctorAction supaya halaman suspend
     * dan monitoring kiosk memakai kode yang sama -- dua salinan penguncian
     * akan menyimpang begitu salah satunya diperbaiki.
     */
    private function _doBan($userId)
    {
        (new \App\Libraries\ProctorAction())->lockAccount((int) $userId, (int) session('user_id'));
    }

    public function ban($userId)
    {
        if ($deny = $this->guardSuspendAccess()) {
            return $deny;
        }
        if ($deny = $this->guardStudentInScope((int) $userId)) {
            return $deny;
        }

        $base = $this->suspendBasePath();
        $user = $this->userModel->find($userId);
        if (!$user || RolePolicy::normalize((string) ($user->role ?? '')) !== RolePolicy::ROLE_SISWA) {
            return redirect()->to($base)->with('error', 'User siswa tidak ditemukan.');
        }

        $this->_doBan($userId);

        return redirect()->to($base)->with('success', "User {$user->username} telah di-BAN.");
    }

    public function executeReleaseForUser(int $userId, bool $supersedeRequests = false): bool
    {
        return $this->_doRelease($userId, $supersedeRequests);
    }

    public function executeResetLoginForUser(int $userId, bool $supersedeRequests = false): bool
    {
        return $this->_doResetLogin($userId, $supersedeRequests);
    }

    private function _doRelease($userId, bool $supersedeRequests = true): bool
    {
        $ok = \App\Libraries\AttemptTransition::releaseSuspendedUser(
            \Config\Database::connect(),
            $this->attemptModel,
            (int) $userId
        );

        if ($ok) {
            \App\Libraries\KioskPresence::clearDeviceUserMapping((int) $userId);
        }

        if ($ok && $supersedeRequests) {
            $this->accessRequestService->supersedePendingForUsers(
                [(int) $userId],
                (int) session('user_id'),
                $this->currentActorName(),
                'manual_release'
            );
        }

        return $ok;
    }

    public function release($userId)
    {
        if ($deny = $this->guardSuspendAccess()) {
            return $deny;
        }
        if ($deny = $this->guardStudentInScope((int) $userId)) {
            return $deny;
        }

        $base = $this->suspendBasePath();
        $user = $this->userModel->find($userId);
        if (!$user) {
            return redirect()->to($base)->with('error', 'User tidak ditemukan.');
        }

        if (!$this->_doRelease($userId)) {
            return redirect()->to($base)->with('error', "Gagal me-release user {$user->username}.");
        }

        return redirect()->to($base)->with('success', "User {$user->username} telah di-RELEASE.");
    }

    private function _doResetStrikes($userId, bool $supersedeRequests = true): bool
    {
        $ok = \App\Libraries\AttemptTransition::resetStrikesForUser(
            \Config\Database::connect(),
            $this->attemptModel,
            (int) $userId,
            (int) session('user_id')
        );

        if ($ok && $supersedeRequests) {
            $this->accessRequestService->supersedePendingForUsers(
                [(int) $userId],
                (int) session('user_id'),
                $this->currentActorName(),
                'manual_reset_strikes'
            );
        }

        return $ok;
    }

    public function resetStrikes($userId)
    {
        if ($deny = $this->guardSuspendAccess()) {
            return $deny;
        }
        if ($deny = $this->guardStudentInScope((int) $userId)) {
            return $deny;
        }

        $base = $this->suspendBasePath();
        $user = $this->userModel->find($userId);
        if (!$user) {
            return redirect()->to($base)->with('error', 'User tidak ditemukan.');
        }

        $this->_doResetStrikes($userId);

        return redirect()->to($base)->with('success', "Strike pelanggaran {$user->username} berhasil di-reset.");
    }

    private function _doResetLogin($userId, bool $supersedeRequests = true): bool
    {
        $uid = (int) $userId;
        if ($uid <= 0) {
            return false;
        }

        $userRow = $this->userModel->find($uid);
        $this->userModel->resetLoginAttempts($uid);

        $ok = false;
        try {
            $redis = \App\Libraries\RedisClient::getInstance();
            if ($redis) {
                $existingToken = $redis->get("user_login_token:{$uid}");
                $redis->del("user_login_token:{$uid}");
                $redis->del(SessionTakeover::deviceKey($uid));
                $redis->del(\App\Libraries\StudentIdleSession::idleKey($uid));
                if (method_exists($redis, 'zRem')) {
                    $redis->zRem('active_sessions', $uid);
                    $redis->zRem('login_queue', $uid);
                }

                $failedIp = $redis->get("last_failed_login_ip:{$uid}");
                if ($failedIp) {
                    if ($userRow && !empty($userRow->username)) {
                        \App\Libraries\LoginThrottle::clearForPair((string) $failedIp, (string) $userRow->username);
                    }
                    $redis->del("last_failed_login_ip:{$uid}");
                }

                \App\Libraries\WebSocketToken::revokeAllForUser($uid, $redis, false);
                $redis->publish('exam_events', (string) json_encode([
                    'event'       => 'session_expired',
                    'user_id'     => $uid,
                    'login_token' => (is_string($existingToken) && $existingToken !== '' && $existingToken !== 'BANNED') ? $existingToken : '',
                ], JSON_UNESCAPED_UNICODE));

                $ok = true;
            }
        } catch (\Throwable $e) {
            log_message('error', 'Redis error on reset login: ' . $e->getMessage());
            $ok = false;
        }

        if ($ok) {
            \App\Libraries\KioskPresence::clearDeviceUserMapping((int) $userId);
        }

        if ($ok && $supersedeRequests) {
            $this->accessRequestService->supersedePendingForUsers(
                [$uid],
                (int) session('user_id'),
                $this->currentActorName(),
                'manual_reset_login'
            );
        }

        return $ok;
    }

    public function resetLogin($userId)
    {
        if ($deny = $this->guardSuspendAccess()) {
            return $deny;
        }
        if ($deny = $this->guardStudentInScope((int) $userId)) {
            return $deny;
        }

        $base = $this->suspendBasePath();
        $user = $this->userModel->find($userId);
        if (!$user) {
            return redirect()->to($base)->with('error', 'User tidak ditemukan.');
        }

        if (!$this->_doResetLogin($userId)) {
            return redirect()->to($base)->with('error', "Gagal mereset sesi login {$user->username}: layanan sesi (Redis) tidak tersedia.");
        }

        return redirect()->to($base)->with('success', "Sesi login {$user->username} berhasil di-reset. Siswa kini bisa login kembali.");
    }

    /**
     * Break-glass web: buka blokir rate-limit login per-IP atau semua.
     * Hanya untuk Admin atau Pengawas Umum (tanpa batasan grup).
     */
    public function unblockIp()
    {
        if ($deny = $this->guardSuspendAccess()) {
            return $deny;
        }

        $base            = $this->suspendBasePath();
        $allowedGroupIds = ProctorScope::assignedGroupIds($this->currentActorRole(), $this->currentActorId());
        if ($this->currentActorRole() !== RolePolicy::ROLE_ADMIN && $allowedGroupIds !== null) {
            return redirect()->to($base)->with('error', 'Buka blokir IP global hanya tersedia untuk Admin atau Pengawas Umum.');
        }

        if ($this->request->getPost('all') === '1') {
            $n = \App\Libraries\LoginThrottle::clearAll();
            return redirect()->to($base)->with('success', "Semua blokir IP login dibersihkan ({$n} IP).");
        }

        $ip = trim((string) $this->request->getPost('ip'));
        if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return redirect()->to($base)->with('error', 'IP tidak valid.');
        }

        \App\Libraries\LoginThrottle::clearForIp($ip);
        return redirect()->to($base)->with('success', "Blokir login untuk IP {$ip} telah dibuka.");
    }

    /**
     * Reset all exam attempts for a user (delete everything)
     */
    public function reset($userId)
    {
        if ($deny = $this->guardSuspendAccess()) {
            return $deny;
        }
        if ($deny = $this->guardStudentInScope((int) $userId)) {
            return $deny;
        }

        $base = $this->suspendBasePath();
        $user = $this->userModel->find($userId);
        if (!$user) {
            return redirect()->to($base)->with('error', 'User tidak ditemukan.');
        }

        $db = \Config\Database::connect();
        $db->transStart();

        // Get all attempt IDs
        $attempts = $db->table('test_attempts')
            ->where('user_id', $userId)
            ->select('id, test_id, user_id')
            ->get()->getResult();

        // Query builder tidak memicu callback TestAttemptModel. Invalidasi
        // pertama mencegah request baru memakai snapshot lama selama reset.
        $this->attemptModel->clearCacheWhereIn('user_id', $userId);

        foreach ($attempts as $attempt) {
            // Delete log answers
            $logIds = $db->table('test_logs')
                ->where('test_attempt_id', $attempt->id)
                ->select('id')
                ->get()->getResultArray();
            $logIds = array_column($logIds, 'id');

            if (!empty($logIds)) {
                $db->table('test_log_answers')->whereIn('test_log_id', $logIds)->delete();
            }
            $db->table('test_logs')->where('test_attempt_id', $attempt->id)->delete();

            // Clear Redis
            try {
                $redis = \App\Libraries\RedisClient::getInstance();
                if ($redis) {
                    $redis->del("exam_answers:{$attempt->id}");
                    \App\Libraries\WebSocketToken::revokeAttemptToken((int) $attempt->id, $redis, false);
                    $redis->publish('exam_events', json_encode([
                        'event'      => 'kick',
                        'user_id'    => (int) $attempt->user_id,
                        'attempt_id' => (int) $attempt->id,
                        'test_id'    => (int) $attempt->test_id,
                        'message'    => 'Sesi ujian Anda telah dihapus oleh Admin.',
                    ]));
                }
            } catch (\Exception $e) {
                log_message('error', 'Redis error in SuspendController::reset: ' . $e->getMessage());
            }
        }

        // Delete all attempts
        $db->table('test_attempts')->where('user_id', $userId)->delete();

        $db->transComplete();

        if ($db->transStatus() === false) {
            return redirect()->to($base)->with('error', 'Gagal mereset sesi ujian siswa.');
        }

        // Invalidasi kedua menutup race ketika request paralel sempat mengisi
        // cache di antara invalidasi awal dan commit delete.
        foreach ($attempts as $attempt) {
            $this->attemptModel->clearCacheForAttempt($attempt->id, $attempt->test_id, $attempt->user_id);
        }

        try {
            $redis = \App\Libraries\RedisClient::getInstance();
            if ($redis) {
                foreach ($attempts as $attempt) {
                    $redis->publish('exam_events', json_encode([
                        'event'   => 'proctor_alert',
                        'test_id' => (int) $attempt->test_id,
                        'data'    => [
                            'event'      => 'attempt_removed',
                            'user_id'    => (int) $attempt->user_id,
                            'attempt_id' => (int) $attempt->id,
                            'test_id'    => (int) $attempt->test_id,
                        ],
                    ]));
                }
            }
        } catch (\Throwable $e) {
            log_message('warning', 'Redis proctor_alert error in SuspendController::reset: ' . $e->getMessage());
        }

        $this->accessRequestService->supersedePendingForUsers(
            [(int) $userId],
            (int) session('user_id'),
            $this->currentActorName(),
            'manual_reset_attempts'
        );

        return redirect()->to($base)->with('success', "Seluruh sesi ujian {$user->username} telah direset.");
    }

    /**
     * Get all exam attempts for a specific user via AJAX
     */
    public function getUserAttempts($userId)
    {
        if ($deny = $this->guardSuspendAccess(true)) {
            return $deny;
        }
        if ($deny = $this->guardStudentInScope((int) $userId, true)) {
            return $deny;
        }

        $db = \Config\Database::connect();
        $attempts = $db->table('test_attempts')
            ->select('test_attempts.*, tests.name as title')
            ->join('tests', 'tests.id = test_attempts.test_id')
            ->where('test_attempts.user_id', $userId)
            ->orderBy('test_attempts.created_at', 'DESC')
            ->get()->getResult();
        
        return $this->response->setJSON($attempts);
    }

    /**
     * Reset a specific exam attempt via AJAX
     */
    public function resetAttempt($attemptId)
    {
        if ($deny = $this->guardSuspendAccess(true)) {
            return $deny;
        }

        $db = \Config\Database::connect();
        $attempt = $db->table('test_attempts')->where('id', $attemptId)->get()->getRow();
        if (!$attempt) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'Sesi ujian tidak ditemukan.']);
        }
        if ($deny = $this->guardStudentInScope((int) ($attempt->user_id ?? 0), true)) {
            return $deny;
        }

        $db->transStart();
        $this->attemptModel->clearCacheWhereIn('id', $attemptId);

        // Delete log answers
        $logIds = $db->table('test_logs')
            ->where('test_attempt_id', $attemptId)
            ->select('id')
            ->get()->getResultArray();
        $logIds = array_column($logIds, 'id');

        if (!empty($logIds)) {
            $db->table('test_log_answers')->whereIn('test_log_id', $logIds)->delete();
        }
        $db->table('test_logs')->where('test_attempt_id', $attemptId)->delete();

        // Clear Redis cache for this attempt
        try {
            $redis = \App\Libraries\RedisClient::getInstance();
            if ($redis) {
                $redis->del("exam_answers:{$attemptId}");
                \App\Libraries\WebSocketToken::revokeAttemptToken((int) $attemptId, $redis, false);
                $redis->publish('exam_events', json_encode([
                    'event'      => 'kick',
                    'user_id'    => (int) $attempt->user_id,
                    'attempt_id' => (int) $attemptId,
                    'test_id'    => (int) $attempt->test_id,
                    'message'    => 'Sesi ujian Anda telah dihapus oleh Admin.',
                ]));
            }
        } catch (\Exception $e) {
            log_message('error', 'Redis error on reset attempt: ' . $e->getMessage());
        }

        // Delete attempt
        $db->table('test_attempts')->where('id', $attemptId)->delete();

        $db->transComplete();

        if ($db->transStatus() === false) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'Gagal menghapus progress ujian.']);
        }

        $this->attemptModel->clearCacheForAttempt($attempt->id, $attempt->test_id, $attempt->user_id);

        try {
            $redis = \App\Libraries\RedisClient::getInstance();
            if ($redis) {
                $redis->publish('exam_events', json_encode([
                    'event'   => 'proctor_alert',
                    'test_id' => (int) $attempt->test_id,
                    'data'    => [
                        'event'      => 'attempt_removed',
                        'user_id'    => (int) $attempt->user_id,
                        'attempt_id' => (int) $attempt->id,
                        'test_id'    => (int) $attempt->test_id,
                    ],
                ]));
            }
        } catch (\Throwable $e) {
            log_message('warning', 'Redis proctor_alert error in SuspendController::resetAttempt: ' . $e->getMessage());
        }

        $this->accessRequestService->supersedePendingForUsers(
            [(int) $attempt->user_id],
            (int) session('user_id'),
            $this->currentActorName(),
            'manual_reset_attempt'
        );

        return $this->response->setJSON(['status' => 'success', 'message' => 'Progress ujian berhasil dihapus.']);
    }

    /**
     * Reset cheat strikes (and unlock paused status if user is active) for a specific exam attempt via AJAX
     */
    public function resetAttemptStrikes($attemptId)
    {
        if ($deny = $this->guardSuspendAccess(true)) {
            return $deny;
        }

        $db      = \Config\Database::connect();
        $attempt = $db->table('test_attempts')->select('user_id')->where('id', (int) $attemptId)->get()->getRow();
        if ($attempt !== null) {
            if ($deny = $this->guardStudentInScope((int) ($attempt->user_id ?? 0), true)) {
                return $deny;
            }
        }

        $result = \App\Libraries\AttemptTransition::resetStrikesForAttempt(
            $db,
            $this->attemptModel,
            (int) $attemptId,
            (int) session('user_id')
        );

        if (!empty($result['ok']) && !empty($result['user_id'])) {
            $this->accessRequestService->supersedePendingForUsers(
                [(int) $result['user_id']],
                (int) session('user_id'),
                $this->currentActorName(),
                'manual_reset_attempt_strikes'
            );
        }

        return $this->response->setJSON([
            'status'  => $result['ok'] ? 'success' : 'error',
            'message' => $result['message'],
        ]);
    }
}
