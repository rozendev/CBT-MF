<?php

namespace App\Models;

use CodeIgniter\Model;

class UserModel extends Model
{
    protected $table            = 'users';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'object';
    protected $useSoftDeletes   = true;
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';
    protected $deletedField     = 'deleted_at';

    protected $allowedFields = [
        'username', 'email', 'password', 'role',
        'firstname', 'lastname', 'birthdate', 'birthplace',
        'registration_number', 'ssn', 'is_active', 'unbanned_at',
        'auth_version', 'cred_version', 'cred_grace_until',
        'last_login_at', 'last_login_ip',
        'login_attempts', 'locked_until',
    ];

    protected $validationRules = [
        'id'                  => 'permit_empty|is_natural_no_zero',
        'username'            => 'required|min_length[3]|max_length[100]|is_unique[users.active_username,id,{id}]',
        'password'            => 'required|min_length[6]',
        'role'                => 'required|in_list[admin,guru,siswa,proctor]',
        'email'               => 'permit_empty|valid_email|max_length[255]|is_unique[users.active_email,id,{id}]',
        'registration_number' => 'permit_empty|max_length[100]|is_unique[users.active_registration_number,id,{id}]',
        'ssn'                 => 'permit_empty|max_length[100]|is_unique[users.active_ssn,id,{id}]',
    ];

    protected $validationMessages = [
        'username' => [
            'required'   => 'Username wajib diisi.',
            'min_length' => 'Username minimal 3 karakter.',
            'is_unique'  => 'Username sudah digunakan.',
        ],
        'password' => [
            'required'   => 'Password wajib diisi.',
            'min_length' => 'Password minimal 6 karakter.',
        ],
        'email' => [
            'valid_email' => 'Format email tidak valid.',
            'is_unique'   => 'Email sudah digunakan.',
        ],
        'registration_number' => [
            'is_unique' => 'Nomor registrasi / NISN / NIP sudah digunakan.',
        ],
        'ssn' => [
            'is_unique' => 'Nomor identitas (NIK) sudah digunakan.',
        ],
    ];

    protected $beforeInsert = ['hashPassword'];
    protected $beforeUpdate = ['protectPrimaryAdminUpdate', 'hashPassword'];
    protected $beforeDelete = ['protectPrimaryAdminDelete'];

    /**
     * Find soft-deleted user by username
     */
    public function findDeletedByUsername(string $username): ?object
    {
        return $this->onlyDeleted()->where('username', $username)->first();
    }

    /**
     * Hash password manually using Argon2ID
     */
    public function hashPasswordManually(string $password): string
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
        $options = $algo === PASSWORD_ARGON2ID 
            ? ['memory_cost' => 65536, 'time_cost' => 4, 'threads' => 2]
            : ['cost' => 12];
        return password_hash($password, $algo, $options);
    }

    /**
     * Restore and reuse a soft-deleted user row
     */
    public function reuseDeletedUser(int $id, array $data): bool
    {
        $data = array_intersect_key($data, array_flip($this->allowedFields));
        unset($data['auth_version'], $data['cred_version'], $data['cred_grace_until']);

        if (isset($data['password'])) {
            $data['password'] = $this->hashPasswordManually($data['password']);
        }
        $data['deleted_at']       = null;
        $data['login_attempts']   = 0;
        $data['locked_until']     = null;
        $data['unbanned_at']      = null;
        $data['cred_version']     = 1;
        $data['cred_grace_until'] = null;
        $data['updated_at']       = date('Y-m-d H:i:s');

        $updated = $this->builder()
            ->set('auth_version', 'auth_version + 1', false)
            ->where('id', $id)
            ->update($data);

        if ($updated) {
            \App\Libraries\UserAuthState::invalidateCache($id);
            try {
                $redis = \App\Libraries\RedisClient::getInstance();
                if ($redis) {
                    $redis->del("user_login_token:{$id}");
                    $redis->del(\App\Libraries\SessionTakeover::deviceKey($id));
                    $redis->del(\App\Libraries\StudentIdleSession::idleKey($id));
                    $redis->del("ban_signal:{$id}");
                    $redis->del("last_failed_login_ip:{$id}");
                }
            } catch (\Throwable $e) {
                // Best-effort cleanup
            }
        }

        return $updated;
    }

    /**
     * Clean up all pointers/relations for a user to allow safe reuse
     */
    public function cleanPointers(int $userId): void
    {
        $db = \Config\Database::connect();
        
        // 1. Delete user group memberships
        $db->table('user_groups')->where('user_id', $userId)->delete();
        
        // 2. Delete test attempts (this cascades to test_logs and test_log_answers)
        // Query builder melewati callback model, jadi simpan identitas cache dan
        // invalidasi di kedua sisi operasi delete.
        $attempts = $db->table('test_attempts')
            ->select('id, test_id, user_id')
            ->where('user_id', $userId)
            ->get()
            ->getResult();
        $attemptModel = new TestAttemptModel();
        $attemptModel->clearCacheWhereIn('user_id', $userId);

        if ($db->table('test_attempts')->where('user_id', $userId)->delete()) {
            try {
                $redis = \App\Libraries\RedisClient::getInstance();
            } catch (\Throwable $e) {
                $redis = null;
                log_message('error', 'Gagal membuka Redis saat membersihkan user: ' . $e->getMessage());
            }

            foreach ($attempts as $attempt) {
                $attemptModel->clearCacheForAttempt($attempt->id, $attempt->test_id, $attempt->user_id);
                if ($redis) {
                    try {
                        $redis->del("exam_answers:{$attempt->id}");
                    } catch (\Throwable $e) {
                        log_message('error', 'Gagal menghapus jawaban realtime saat membersihkan user: ' . $e->getMessage());
                    }
                }
            }
        }
    }

    /**
     * Defense-in-depth: pada mode demo (DEMO_INSTANCE=true), larang perubahan
     * password, username, role, atau penonaktifan pada Administrator utama (ID #1),
     * sementara pembaruan telemetri login (last_login_at, login_attempts, dsb.)
     * tetap diperbolehkan.
     */
    protected function protectPrimaryAdminUpdate(array $data): array
    {
        if (! \App\Libraries\DemoMode::isEnabled()) {
            return $data;
        }

        $ids = array_map('intval', (array) ($data['id'] ?? []));
        $payload = is_array($data['data'] ?? null) ? $data['data'] : [];
        if (isset($payload['id'])) {
            $ids[] = (int) $payload['id'];
        }

        if (! in_array(\App\Libraries\DemoMode::PRIMARY_ADMIN_ID, $ids, true)) {
            return $data;
        }

        if (array_key_exists('password', $payload) && (string) $payload['password'] !== '') {
            throw new \RuntimeException('Mode Demo: Kata sandi Administrator utama tidak dapat diubah.');
        }

        if (
            array_key_exists('username', $payload)
            && strtolower(trim((string) $payload['username'])) !== \App\Libraries\DemoMode::PRIMARY_ADMIN_USER
        ) {
            throw new \RuntimeException('Mode Demo: Username Administrator utama tidak dapat diubah.');
        }

        if (array_key_exists('role', $payload) && (string) $payload['role'] !== 'admin') {
            throw new \RuntimeException('Mode Demo: Role Administrator utama tidak dapat diubah.');
        }

        if (array_key_exists('is_active', $payload) && (int) $payload['is_active'] !== 1) {
            throw new \RuntimeException('Mode Demo: Akun Administrator utama tidak dapat dinonaktifkan.');
        }

        return $data;
    }

    /**
     * Defense-in-depth: pada mode demo, larang penghapusan Administrator utama (ID #1).
     */
    protected function protectPrimaryAdminDelete(array $data): array
    {
        if (! \App\Libraries\DemoMode::isEnabled()) {
            return $data;
        }

        $ids = array_map('intval', (array) ($data['id'] ?? []));
        if (in_array(\App\Libraries\DemoMode::PRIMARY_ADMIN_ID, $ids, true)) {
            throw new \RuntimeException('Mode Demo: Akun Administrator utama tidak dapat dihapus.');
        }

        return $data;
    }

    /**
     * Hash password before insert/update using Argon2ID
     */
    protected function hashPassword(array $data): array
    {
        if (isset($data['data']['password'])) {
            $password = $data['data']['password'];
            // Use password_get_info to robustly check if string is already a valid hash
            $info = password_get_info($password);
            if ($info['algo'] === 0 || $info['algoName'] === 'unknown') {
                $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
                $options = $algo === PASSWORD_ARGON2ID 
                    ? ['memory_cost' => 65536, 'time_cost' => 4, 'threads' => 2]
                    : ['cost' => 12];
                $data['data']['password'] = password_hash($password, $algo, $options);
            }
        }
        return $data;
    }

    /**
     * Verify a plain-text password against stored hash
     */
    public function verifyPassword(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    /**
     * Check if user account is currently locked
     */
    public function isLocked(object $user): bool
    {
        if (empty($user->locked_until)) {
            return false;
        }
        return strtotime($user->locked_until) > time();
    }

    /**
     * Increment failed login attempts (capped at TINYINT UNSIGNED max 255).
     */
    public function incrementLoginAttempts(int $userId): void
    {
        $this->set('login_attempts', 'LEAST(255, COALESCE(login_attempts, 0) + 1)', false)
             ->where('id', $userId)
             ->update();
    }

    /**
     * Record a failed password attempt, resetting the counter to 1 if a previous
     * lockout window has already expired so waiting out a lockout grants a fresh quota.
     */
    public function recordFailedLoginAttempt(object $user): int
    {
        $userId = (int) $user->id;
        if (!empty($user->locked_until) && !$this->isLocked($user)) {
            $this->update($userId, [
                'login_attempts' => 1,
                'locked_until'   => null,
            ]);
            return 1;
        }

        $this->incrementLoginAttempts($userId);
        $fresh = $this->select('login_attempts')->find($userId);
        return (int) ($fresh->login_attempts ?? min(255, (int) ($user->login_attempts ?? 0) + 1));
    }

    /**
     * Reset login attempts after successful login
     */
    public function resetLoginAttempts(int $userId): void
    {
        $this->update($userId, [
            'login_attempts' => 0,
            'locked_until'   => null,
        ]);
    }

    /**
     * Lock account for specified minutes
     */
    public function lockAccount(int $userId, int $minutes = 15): void
    {
        $this->update($userId, [
            'locked_until' => date('Y-m-d H:i:s', strtotime("+{$minutes} minutes")),
        ]);
    }

    /**
     * Record successful login metadata
     */
    public function recordLogin(int $userId, string $ip): void
    {
        $this->update($userId, [
            'last_login_at' => date('Y-m-d H:i:s'),
            'last_login_ip' => $ip,
            'login_attempts' => 0,
            'locked_until'   => null,
        ]);
    }

    /**
     * Find user by username
     */
    public function getByUsername(string $username): ?object
    {
        return $this->where('username', $username)->first();
    }

    /**
     * Get users belonging to a group
     */
    public function getUsersInGroup(int $groupId): array
    {
        return $this->select('users.*')
                    ->join('user_groups', 'user_groups.user_id = users.id')
                    ->where('user_groups.group_id', $groupId)
                    ->findAll();
    }

    /**
     * Get user count by role
     */
    public function countByRole(string $role): int
    {
        return $this->where('role', $role)->countAllResults();
    }
}
