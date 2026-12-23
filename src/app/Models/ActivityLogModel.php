<?php

namespace App\Models;

use CodeIgniter\Model;

class ActivityLogModel extends Model
{
    protected $table            = 'activity_logs';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'object';
    protected $useTimestamps    = false;

    protected $allowedFields = [
        'user_id', 'action', 'entity_type', 'entity_id',
        'description', 'ip_address', 'user_agent', 'created_at',
    ];

    /**
     * Log an activity and return the inserted log ID (or false on failure).
     */
    public function log(
        string $action,
        ?int $userId = null,
        ?string $entityType = null,
        ?int $entityId = null,
        ?string $description = null
    ): int|false {
        $request = service('request');

        // Dipanggil juga dari perintah spark (finalize:expired, kiosk:prune),
        // dan CLIRequest tidak punya getUserAgent(): memanggilnya di sana
        // melempar Error dan menghentikan perintahnya di tengah jalan.
        $isCli = $request instanceof \CodeIgniter\HTTP\CLIRequest;
        $ipAddress = $request->getIPAddress();

        // Journald-style write-time burst coalescing khusus event low-salience:
        // hindari banjir baris identik beruntun dalam jendela 5 detik.
        // Event keamanan (high-salience) tidak pernah di-coalesce.
        if (! $isCli && ! \App\Libraries\LogSalienceClassifier::isHighSalienceActivity($action)) {
            if ($this->shouldCoalesceBurst($action, $userId, $entityType, $entityId, $ipAddress)) {
                return false;
            }
        }

        $ok = $this->insert([
            'user_id'     => $userId,
            'action'      => $action,
            'entity_type' => $entityType,
            'entity_id'   => $entityId,
            'description' => $description,
            'ip_address'  => $ipAddress,
            'user_agent'  => $isCli ? 'CLI' : (string) $request->getUserAgent(),
            'created_at'  => date('Y-m-d H:i:s'),
        ]);

        if ($ok === false) {
            return false;
        }

        $insertId = (int) $this->getInsertID();
        return $insertId > 0 ? $insertId : false;
    }

    /**
     * Cek burst identik 5 detik via Redis. Gagal/tanpa Redis -> tidak coalesce (fail-open).
     */
    protected function shouldCoalesceBurst(
        string $action,
        ?int $userId,
        ?string $entityType,
        ?int $entityId,
        string $ipAddress
    ): bool {
        try {
            $redis = \App\Libraries\RedisClient::getInstance();
            if ($redis === null) {
                return false;
            }
            $fingerprint = sha1(implode('|', [
                strtolower(trim($action)),
                (string) ($userId ?? ''),
                (string) ($entityType ?? ''),
                (string) ($entityId ?? ''),
                $ipAddress,
            ]));
            $key = 'cbt:actlog_burst:' . $fingerprint;
            $acquired = $redis->set($key, '1', ['nx', 'ex' => 5]);
            return ! $acquired;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Get recent activities
     */
    public function getRecent(int $limit = 20): array
    {
        return $this->select('activity_logs.*, users.username, users.firstname')
                    ->join('users', 'users.id = activity_logs.user_id', 'left')
                    ->orderBy('activity_logs.created_at', 'DESC')
                    ->limit($limit)
                    ->findAll();
    }
}
