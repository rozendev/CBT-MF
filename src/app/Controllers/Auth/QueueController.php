<?php

namespace App\Controllers\Auth;

use App\Controllers\BaseController;
use App\Libraries\PresencePolicy;
use App\Models\SettingModel;
use App\Models\ActivityLogModel;

class QueueController extends BaseController
{
    public function index()
    {
        $session = session();
        
        // If already fully logged in, go to dashboard
        if ($session->get('logged_in')) {
            return redirect()->to(\App\Libraries\RolePolicy::homePath((string) $session->get('role')));
        }

        // If not in queue, go to login
        if (!$session->get('is_queued')) {
            return redirect()->to('/login');
        }

        $settingModel = new SettingModel();
        $message = $settingModel->getValue('queue_waiting_message', 'Server sedang penuh. Anda berada dalam antrean. Mohon tunggu tanpa menutup halaman ini.');

        return view('auth/queue', ['message' => $message]);
    }

    public function ping()
    {
        $session = session();
        
        if ($session->get('logged_in') && !$session->get('is_queued')) {
            return $this->protoResponse('QueuePingResponse', ['status' => 'ready']);
        }

        if (!$session->get('is_queued')) {
            return $this->protoError(['status' => 'error', 'message' => 'Sesi tidak valid'], 400);
        }

        $userId = $session->get('user_id');
        if (!$userId) return $this->protoError(['status' => 'error'], 401);

        $settingModel = new SettingModel();
        $maxConnections = (int) $settingModel->getValue('max_concurrent_connections', 90);

        try {
            $redis = \App\Libraries\RedisClient::getInstance();
            if ($redis) {
                $now = time();
                // Update queue heartbeat
                $redis->hSet('queue_heartbeats', $userId, $now);
                $redis->expire('queue_heartbeats', 3600);

                // Bersihkan anggota antrean mati (> QUEUE_DEAD_SECONDS tanpa ping) lebih dulu
                while (true) {
                    $firstInQueue = $redis->zRange('login_queue', 0, 0);
                    if (empty($firstInQueue)) {
                        break;
                    }
                    $firstId = (string) $firstInQueue[0];
                    if ($firstId === (string) $userId) {
                        break;
                    }
                    $lastPing = (int) $redis->hGet('queue_heartbeats', $firstId);
                    if ($lastPing > 0 && ($now - $lastPing) <= PresencePolicy::QUEUE_DEAD_SECONDS) {
                        break;
                    }
                    $redis->zRem('login_queue', $firstId);
                    $redis->hDel('queue_heartbeats', $firstId);
                }

                $cutoff   = $now - PresencePolicy::ONLINE_WINDOW_SECONDS;
                $dequeued = false;

                if (method_exists($redis, 'eval')) {
                    $lua = <<<'LUA'
redis.call('ZREMRANGEBYSCORE', KEYS[1], 0, tonumber(ARGV[3]))
local activeCount = redis.call('ZCARD', KEYS[1])
if activeCount < tonumber(ARGV[2]) then
    local head = redis.call('ZRANGE', KEYS[2], 0, 0)
    if #head == 0 or tostring(head[1]) == tostring(ARGV[1]) then
        redis.call('ZREM', KEYS[2], ARGV[1])
        redis.call('ZADD', KEYS[1], tonumber(ARGV[4]), ARGV[1])
        redis.call('HDEL', KEYS[3], ARGV[1])
        return 1
    end
end
return 0
LUA;
                    $evalRes = $redis->eval($lua, ['active_sessions', 'login_queue', 'queue_heartbeats', (string) $userId, (string) $maxConnections, (string) $cutoff, (string) $now], 3);
                    if (is_int($evalRes) || is_string($evalRes)) {
                        $dequeued = ((int) $evalRes === 1);
                    }
                } else {
                    $redis->zRemRangeByScore('active_sessions', 0, $cutoff);
                    $activeCount  = $redis->zCard('active_sessions');
                    $firstInQueue = $redis->zRange('login_queue', 0, 0);
                    if ($activeCount < $maxConnections && (empty($firstInQueue) || (string) $firstInQueue[0] === (string) $userId)) {
                        $redis->zRem('login_queue', $userId);
                        $redis->zAdd('active_sessions', $now, $userId);
                        $redis->hDel('queue_heartbeats', (string) $userId);
                        $dequeued = true;
                    }
                }

                if ($dequeued) {
                    $loginToken = (string) ($session->get('login_token') ?? '');
                    if ((string) $session->get('role') === \App\Libraries\RolePolicy::ROLE_SISWA && $loginToken !== '') {
                        try {
                            \App\Libraries\StudentIdleSession::initialize($redis, (int) $userId, $loginToken, $now);
                        } catch (\Throwable $e) {
                            log_message('warning', 'Gagal memulai timer idle saat dequeue: ' . $e->getMessage());
                        }
                    }

                    // Upgrade session & reset timer idle mulai saat benar-benar masuk slot aktif
                    $session->set('logged_in', true);
                    $session->set('last_active_at', $now);
                    $session->set('active_session_synced_at', $now);
                    $session->remove('is_queued');

                    $activityLog = new ActivityLogModel();
                    $activityLog->log('login_dequeue', $userId, 'user', $userId, 'Masuk dari antrean');

                    return $this->protoResponse('QueuePingResponse', ['status' => 'ready']);
                }
            }
        } catch (\Exception $e) {
            log_message('error', 'Redis error in QueueController: ' . $e->getMessage());
        }

        return $this->protoResponse('QueuePingResponse', ['status' => 'wait']);
    }
}
