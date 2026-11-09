<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\SessionTakeover;
use App\Libraries\StudentAccessRequestService;
use App\Models\TestAttemptModel;
use App\Models\UserModel;

class SuspendController extends BaseController
{
    protected UserModel $userModel;
    protected TestAttemptModel $attemptModel;
    protected StudentAccessRequestService $accessRequestService;

    public function __construct()
    {
        $this->userModel = new UserModel();
        $this->attemptModel = new TestAttemptModel();
        $this->accessRequestService = new StudentAccessRequestService();
    }

    private function currentActorName(): string
    {
        return trim((string) (session('fullname') ?: session('username') ?: 'Admin/Guru'));
    }

    public function index()
    {
        $search = $this->request->getGet('search');

        $this->userModel->select('users.id, users.username, users.firstname, users.lastname, users.is_active, users.created_at')
            ->select('(SELECT COUNT(*) FROM test_attempts ta WHERE ta.user_id = users.id) as total_attempts')
            ->select('(SELECT COUNT(*) FROM test_attempts ta2 WHERE ta2.user_id = users.id AND ta2.status IN (1,2)) as active_attempts')
            ->select('(SELECT SUM(ta3.cheat_strikes) FROM test_attempts ta3 WHERE ta3.user_id = users.id) as total_strikes')
            ->where('users.role', 'siswa');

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
            'users' => $users,
            'pager' => $pager,
            'search' => $search,
            'ipBlocks' => \App\Libraries\LoginThrottle::activeBlocks(),
            'ipBlockMax' => \App\Libraries\LoginThrottle::maxAttempts(),
        ]);
    }

    public function bulkAction()
    {
        $action = $this->request->getPost('action');
        $userIds = $this->request->getPost('user_ids');

        if (empty($userIds) || !is_array($userIds)) {
            return redirect()->to('/admin/suspend')->with('error', 'Pilih minimal satu user.');
        }

        $count = 0;
        foreach ($userIds as $id) {
            $user = $this->userModel->find($id);
            if ($user) {
                if ($action === 'ban') {
                    $this->_doBan($id);
                } elseif ($action === 'unban') {
                    $this->_doRelease($id);
                } elseif ($action === 'reset_login') {
                    $this->_doResetLogin($id);
                } elseif ($action === 'reset_strikes') {
                    $this->_doResetStrikes($id);
                }
                $count++;
            }
        }

        return redirect()->to('/admin/suspend')->with('success', "Aksi massal berhasil diterapkan pada {$count} user.");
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
        $user = $this->userModel->find($userId);
        if (!$user) {
            return redirect()->to('/admin/suspend')->with('error', 'User tidak ditemukan.');
        }

        $this->_doBan($userId);

        return redirect()->to('/admin/suspend')->with('success', "User {$user->username} telah di-BAN.");
    }

    public function executeReleaseForUser(int $userId, bool $supersedeRequests = false): void
    {
        $this->_doRelease($userId, $supersedeRequests);
    }

    public function executeResetLoginForUser(int $userId, bool $supersedeRequests = false): void
    {
        $this->_doResetLogin($userId, $supersedeRequests);
    }

    private function _doRelease($userId, bool $supersedeRequests = true)
    {
        $now = date('Y-m-d H:i:s');
        $this->userModel->update($userId, [
            'is_active'      => 1,
            'unbanned_at'    => $now,
            'login_attempts' => 0,
            'locked_until'   => null,
        ]);
        \App\Libraries\UserAuthState::invalidateCache((int) $userId);

        $db = \Config\Database::connect();
        $attempts = $db->table('test_attempts')
            ->select('id, test_id, user_id')
            ->where('user_id', $userId)
            ->groupStart()
                ->where('status', 2)
                ->orWhere('cheat_strikes >', 0)
            ->groupEnd()
            ->get()
            ->getResult();

        $this->attemptModel->clearCacheWhereIn('user_id', $userId);

        $db->table('test_attempts')
           ->where('user_id', $userId)
           ->where('status', 2)
           ->update(['status' => 1, 'cheat_strikes' => 0, 'updated_at' => $now]);

        $db->table('test_attempts')
           ->where('user_id', $userId)
           ->where('cheat_strikes >', 0)
           ->update(['cheat_strikes' => 0, 'updated_at' => $now]);

        foreach ($attempts as $attempt) {
            $this->attemptModel->clearCacheForAttempt((int) $attempt->id, (int) $attempt->test_id, (int) $attempt->user_id);
        }

        try {
            $redis = \App\Libraries\RedisClient::getInstance();
            if ($redis) {
                $redis->del("user_login_token:{$userId}");
                $redis->del(SessionTakeover::deviceKey($userId));
                $redis->del("ban_signal:{$userId}");
            }
        } catch (\Exception $e) {
            log_message('error', 'Redis error on release: ' . $e->getMessage());
        }

        if ($supersedeRequests) {
            $this->accessRequestService->supersedePendingForUsers(
                [(int) $userId],
                (int) session('user_id'),
                $this->currentActorName(),
                'manual_release'
            );
        }
    }

    public function release($userId)
    {
        $user = $this->userModel->find($userId);
        if (!$user) {
            return redirect()->to('/admin/suspend')->with('error', 'User tidak ditemukan.');
        }

        $this->_doRelease($userId);

        return redirect()->to('/admin/suspend')->with('success', "User {$user->username} telah di-RELEASE.");
    }

    private function _doResetStrikes($userId, bool $supersedeRequests = true)
    {
        $now = date('Y-m-d H:i:s');
        $user = $this->userModel->find($userId);
        $this->userModel->update($userId, ['unbanned_at' => $now]);
        \App\Libraries\UserAuthState::invalidateCache((int) $userId);

        $db = \Config\Database::connect();
        $attempts = $db->table('test_attempts')
            ->select('id, test_id, user_id')
            ->where('user_id', $userId)
            ->groupStart()
                ->where('status', 2)
                ->orWhere('cheat_strikes >', 0)
            ->groupEnd()
            ->get()
            ->getResult();

        $this->attemptModel->clearCacheWhereIn('user_id', $userId);

        if ($user && (int) $user->is_active === 1) {
            $db->table('test_attempts')
               ->where('user_id', $userId)
               ->where('status', 2)
               ->update(['status' => 1, 'cheat_strikes' => 0, 'updated_at' => $now]);
        }

        $db->table('test_attempts')
           ->where('user_id', $userId)
           ->where('cheat_strikes >', 0)
           ->update(['cheat_strikes' => 0, 'updated_at' => $now]);

        foreach ($attempts as $attempt) {
            $this->attemptModel->clearCacheForAttempt((int) $attempt->id, (int) $attempt->test_id, (int) $attempt->user_id);
        }

        try {
            (new \App\Models\ActivityLogModel())->log(
                'reset_strikes',
                (int) session('user_id'),
                'user',
                (int) $userId,
                "Mereset strike pelanggaran user #{$userId}"
            );
        } catch (\Throwable $e) {
            log_message('error', 'Audit error on resetStrikes: ' . $e->getMessage());
        }

        if ($supersedeRequests) {
            $this->accessRequestService->supersedePendingForUsers(
                [(int) $userId],
                (int) session('user_id'),
                $this->currentActorName(),
                'manual_reset_strikes'
            );
        }
    }

    public function resetStrikes($userId)
    {
        $user = $this->userModel->find($userId);
        if (!$user) {
            return redirect()->to('/admin/suspend')->with('error', 'User tidak ditemukan.');
        }

        $this->_doResetStrikes($userId);

        return redirect()->to('/admin/suspend')->with('success', "Strike pelanggaran {$user->username} berhasil di-reset.");
    }

    private function _doResetLogin($userId, bool $supersedeRequests = true)
    {
        try {
            $redis = \App\Libraries\RedisClient::getInstance();
            if ($redis) {
                $redis->del("user_login_token:{$userId}");
                $redis->del(SessionTakeover::deviceKey($userId));
                $redis->zRem('active_sessions', $userId);
                $redis->zRem('login_queue', $userId);

                $failedIp = $redis->get("last_failed_login_ip:{$userId}");
                if ($failedIp) {
                    \App\Libraries\LoginThrottle::clearForIp((string) $failedIp);
                    $redis->del("last_failed_login_ip:{$userId}");
                }
            }
        } catch (\Exception $e) {
            log_message('error', 'Redis error on reset login: ' . $e->getMessage());
        }

        if ($supersedeRequests) {
            $this->accessRequestService->supersedePendingForUsers(
                [(int) $userId],
                (int) session('user_id'),
                $this->currentActorName(),
                'manual_reset_login'
            );
        }
    }

    public function resetLogin($userId)
    {
        $user = $this->userModel->find($userId);
        if (!$user) {
            return redirect()->to('/admin/suspend')->with('error', 'User tidak ditemukan.');
        }

        $this->_doResetLogin($userId);

        return redirect()->to('/admin/suspend')->with('success', "Sesi login {$user->username} berhasil di-reset. Siswa kini bisa login kembali.");
    }

    /**
     * Break-glass web: buka blokir rate-limit login per-IP atau semua.
     * Melengkapi resetLogin() (per-user). Dijaga role:admin oleh grup route.
     */
    public function unblockIp()
    {
        if ($this->request->getPost('all') === '1') {
            $n = \App\Libraries\LoginThrottle::clearAll();
            return redirect()->to('/admin/suspend')->with('success', "Semua blokir IP login dibersihkan ({$n} IP).");
        }

        $ip = trim((string) $this->request->getPost('ip'));
        if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return redirect()->to('/admin/suspend')->with('error', 'IP tidak valid.');
        }

        \App\Libraries\LoginThrottle::clearForIp($ip);
        return redirect()->to('/admin/suspend')->with('success', "Blokir login untuk IP {$ip} telah dibuka.");
    }

    /**
     * Reset all exam attempts for a user (delete everything)
     */
    public function reset($userId)
    {
        $user = $this->userModel->find($userId);
        if (!$user) {
            return redirect()->to('/admin/suspend')->with('error', 'User tidak ditemukan.');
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
                        'event' => 'kick',
                        'attempt_id' => $attempt->id,
                        'message' => 'Sesi ujian Anda telah dihapus oleh Admin.'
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
            return redirect()->to('/admin/suspend')->with('error', 'Gagal mereset sesi ujian siswa.');
        }

        // Invalidasi kedua menutup race ketika request paralel sempat mengisi
        // cache di antara invalidasi awal dan commit delete.
        foreach ($attempts as $attempt) {
            $this->attemptModel->clearCacheForAttempt($attempt->id, $attempt->test_id, $attempt->user_id);
        }

        $this->accessRequestService->supersedePendingForUsers(
            [(int) $userId],
            (int) session('user_id'),
            $this->currentActorName(),
            'manual_reset_attempts'
        );

        return redirect()->to('/admin/suspend')->with('success', "Seluruh sesi ujian {$user->username} telah direset.");
    }

    /**
     * Get all exam attempts for a specific user via AJAX
     */
    public function getUserAttempts($userId)
    {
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
        $db = \Config\Database::connect();
        $attempt = $db->table('test_attempts')->where('id', $attemptId)->get()->getRow();
        if (!$attempt) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'Sesi ujian tidak ditemukan.']);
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
                    'event' => 'kick',
                    'attempt_id' => $attemptId,
                    'message' => 'Sesi ujian Anda telah dihapus oleh Admin.'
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
        $db = \Config\Database::connect();
        $attempt = $db->table('test_attempts')->where('id', $attemptId)->get()->getRow();
        if (!$attempt) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'Sesi ujian tidak ditemukan.']);
        }

        $now = date('Y-m-d H:i:s');
        $user = $this->userModel->find($attempt->user_id);

        $this->attemptModel->clearCacheWhereIn('id', $attemptId);

        $update = [
            'cheat_strikes' => 0,
            'updated_at'    => $now,
        ];
        if ((int) $attempt->status === 2 && (!$user || (int) $user->is_active === 1)) {
            $update['status'] = 1;
        }

        $ok = $db->table('test_attempts')->where('id', $attemptId)->update($update);
        if (!$ok) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'Gagal mereset strike ujian.']);
        }

        if ($user) {
            $this->userModel->update($attempt->user_id, ['unbanned_at' => $now]);
            \App\Libraries\UserAuthState::invalidateCache((int) $attempt->user_id);
        }

        $this->attemptModel->clearCacheForAttempt((int) $attempt->id, (int) $attempt->test_id, (int) $attempt->user_id);

        try {
            (new \App\Models\ActivityLogModel())->log(
                'reset_strikes',
                (int) session('user_id'),
                'test_attempt',
                (int) $attemptId,
                "Mereset strike pelanggaran attempt #{$attemptId} (user #{$attempt->user_id})"
            );
        } catch (\Throwable $e) {
            log_message('error', 'Audit error on resetAttemptStrikes: ' . $e->getMessage());
        }

        $this->accessRequestService->supersedePendingForUsers(
            [(int) $attempt->user_id],
            (int) session('user_id'),
            $this->currentActorName(),
            'manual_reset_attempt_strikes'
        );

        return $this->response->setJSON(['status' => 'success', 'message' => 'Strike ujian berhasil di-reset.']);
    }
}
