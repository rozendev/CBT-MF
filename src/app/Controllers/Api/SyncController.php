<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\PresencePolicy;

class SyncController extends BaseController
{
    public function keepAlive()
    {
        $this->response
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Cache-Control', 'no-store');

        $session = session();
        if (!$session->get('logged_in')) {
            return $this->protoError(['status' => 'error', 'message' => 'Not logged in'], 401);
        }

        try {
            $redis = \App\Libraries\RedisClient::getInstance();
            if ($redis) {
                // SessionGuardFilter sudah menyegarkan `active_sessions` tiap
                // PresencePolicy::SESSION_TOUCH_INTERVAL_SECONDS (60 detik).

                // Sinkronisasi write-behind Redis -> MariaDB & cleanup terpusat
                // (maksimal sekali tiap PresencePolicy::DB_SYNC_INTERVAL_SECONDS).
                $lastSync = $redis->get('last_db_sync_time');
                $now = time();

                if (!$lastSync || ($now - (int)$lastSync) >= PresencePolicy::DB_SYNC_INTERVAL_SECONDS) {
                    // Acquire lock with random ownership token so timeout cannot release another request's lock
                    $lockToken = bin2hex(random_bytes(16));
                    if ($redis->set('sync_lock', $lockToken, ['nx', 'ex' => 10])) {
                        try {
                            $redis->set('last_db_sync_time', $now);

                            $cutoff = $now - PresencePolicy::ONLINE_WINDOW_SECONDS;

                            // Cleanup terpusat sesi kedaluwarsa agar tidak dieksekusi di setiap request HTTP
                            $redis->zRemRangeByScore('active_sessions', 0, $cutoff);

                            // Get all active users
                            $activeUsers = $redis->zRangeByScore('active_sessions', $cutoff, '+inf');

                            if (!empty($activeUsers)) {
                                $db = \Config\Database::connect();
                                $builder = $db->table('users');

                                // Perform a batch update. Since CI4 doesn't have a simple WHERE IN update for different values,
                                // we just update ALL active users to have last_active_at = NOW().
                                // This is efficient enough for 500-1000 users.
                                $builder->whereIn('id', $activeUsers)
                                        ->update(['last_active_at' => date('Y-m-d H:i:s', $now)]);
                            }
                        } finally {
                            $releaseLua = <<<'LUA'
if redis.call("GET", KEYS[1]) == ARGV[1] then
    return redis.call("DEL", KEYS[1])
end
return 0
LUA;
                            try {
                                $redis->eval($releaseLua, ['sync_lock', $lockToken], 1);
                            } catch (\Throwable $re) {
                                // Best-effort lock release; TTL 10s guarantees eventual expiry.
                            }
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            log_message('error', 'Redis error in SyncController: ' . $e->getMessage());
        }

        return $this->protoResponse('KeepAliveResponse', [
            'status'         => 'ok',
            'server_time'    => time(),
            'server_time_ms' => (int) round(microtime(true) * 1000),
        ]);
    }
}
