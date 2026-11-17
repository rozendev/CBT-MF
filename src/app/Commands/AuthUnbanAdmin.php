<?php

namespace App\Commands;

use App\Libraries\LoginThrottle;
use App\Libraries\RedisClient;
use App\Libraries\SessionTakeover;
use App\Libraries\UserAuthState;
use App\Models\ActivityLogModel;
use App\Models\TestAttemptModel;
use App\Models\UserModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Break-glass: pulihkan akun admin yang diban (is_active=0) atau terkunci
 * percobaan login dari shell walau panel admin tidak bisa diakses.
 *
 *   php spark auth:unban-admin --user admin  → pulihkan satu akun admin
 *   php spark auth:unban-admin --all         → pulihkan semua admin yang diban/terkunci
 *   php spark auth:unban-admin --list        → daftar status akun admin
 */
class AuthUnbanAdmin extends BaseCommand
{
    protected $group       = 'Auth';
    protected $name        = 'auth:unban-admin';
    protected $description = 'Buka ban (is_active=0) dan reset lockout akun admin.';
    protected $usage       = 'auth:unban-admin [--user USERNAME | --all | --list]';
    protected $options     = [
        '--user' => 'Username admin yang akan di-unban / dibuka kuncinya.',
        '--all'  => 'Pulihkan semua akun admin yang sedang diban atau terkunci.',
        '--list' => 'Tampilkan status akun admin tanpa melakukan perubahan.',
    ];

    public function run(array $params)
    {
        $parsed = $this->parseArguments($params);
        if ($parsed['error'] !== null) {
            CLI::error($parsed['error']);
            return EXIT_ERROR;
        }

        if ($parsed['mode'] === 'list') {
            return $this->listAdmins();
        }

        if ($parsed['mode'] === 'all') {
            return $this->unbanAll();
        }

        if ($parsed['mode'] === 'user') {
            return $this->unbanByUsername((string) $parsed['user']);
        }

        // Tanpa argumen: mode diagnostik aman (sama seperti auth:unblock).
        return $this->listAdmins();
    }

    /**
     * @return array{mode:string, user:?string, error:?string}
     */
    private function parseArguments(array $params): array
    {
        $allowedOptionKeys = ['user', 'all', 'list', 'no-header', 'quiet', 'verbose'];
        foreach (array_keys($params) as $key) {
            if (is_string($key) && !in_array($key, $allowedOptionKeys, true)) {
                return ['mode' => '', 'user' => null, 'error' => "Opsi tidak dikenal: --{$key}"];
            }
        }

        $hasList = array_key_exists('list', $params) || CLI::getOption('list') !== null;
        $hasAll  = array_key_exists('all', $params) || CLI::getOption('all') !== null;
        $hasUser = array_key_exists('user', $params) || CLI::getOption('user') !== null;

        $listOpt = $params['list'] ?? CLI::getOption('list');
        if ($hasList && is_string($listOpt) && trim($listOpt) !== '') {
            return ['mode' => '', 'user' => null, 'error' => 'Opsi --list tidak menerima argumen tambahan.'];
        }

        $allOpt = $params['all'] ?? CLI::getOption('all');
        if ($hasAll && is_string($allOpt) && trim($allOpt) !== '') {
            return ['mode' => '', 'user' => null, 'error' => 'Opsi --all tidak menerima argumen tambahan.'];
        }

        $userOpt        = $params['user'] ?? CLI::getOption('user');
        $positionalUser = isset($params[0]) && is_string($params[0]) ? trim($params[0]) : null;

        if ($hasUser && (!is_string($userOpt) || trim($userOpt) === '')) {
            return ['mode' => '', 'user' => null, 'error' => 'Nilai --user wajib diisi.'];
        }

        if ($hasUser && $positionalUser !== null) {
            return ['mode' => '', 'user' => null, 'error' => 'Argumen berlebih. Gunakan salah satu: --user <username> atau posisi <username>.'];
        }

        if (isset($params[1])) {
            return ['mode' => '', 'user' => null, 'error' => 'Terlalu banyak argumen. Pemakaian: ' . $this->usage];
        }

        $username = $hasUser ? trim((string) $userOpt) : $positionalUser;
        if ($username === '') {
            $username = null;
        }

        $activeModes = (int) $hasList + (int) $hasAll + (int) ($username !== null);
        if ($activeModes > 1) {
            return ['mode' => '', 'user' => null, 'error' => 'Gunakan salah satu: --user <username>, --all, atau --list.'];
        }

        if ($hasList) {
            return ['mode' => 'list', 'user' => null, 'error' => null];
        }
        if ($hasAll) {
            return ['mode' => 'all', 'user' => null, 'error' => null];
        }
        if ($username !== null) {
            return ['mode' => 'user', 'user' => $username, 'error' => null];
        }

        return ['mode' => 'list', 'user' => null, 'error' => null];
    }

    private function listAdmins(): int
    {
        $userModel = new UserModel();
        $admins    = $userModel->where('role', 'admin')->orderBy('id', 'ASC')->findAll();

        if (empty($admins)) {
            CLI::write('Tidak ada akun admin aktif di database.', 'yellow');
            return EXIT_SUCCESS;
        }

        $redis = $this->safeRedis();
        $rows  = [];
        $needs = 0;

        foreach ($admins as $admin) {
            $status = $this->describeAdminStatus($admin, $userModel, $redis);
            if ($status !== 'AKTIF') {
                $needs++;
            }
            $rows[] = [
                (string) $admin->username,
                $status,
                (string) ((int) ($admin->login_attempts ?? 0)),
                !empty($admin->locked_until) ? (string) $admin->locked_until : '-',
            ];
        }

        CLI::write('Daftar akun admin:', 'cyan');
        CLI::table($rows, ['Username', 'Status', 'Gagal Login', 'Locked Until']);

        if ($needs === 0) {
            CLI::write('Tidak ada akun admin yang berstatus ban atau terkunci.', 'green');
        } else {
            CLI::write("Ditemukan {$needs} akun admin yang perlu dipulihkan.", 'yellow');
        }

        return EXIT_SUCCESS;
    }

    private function unbanByUsername(string $username): int
    {
        $userModel = new UserModel();
        $admin     = $userModel->where('username', $username)->where('role', 'admin')->first();

        if (!$admin) {
            $other = $userModel->where('username', $username)->first();
            if ($other) {
                CLI::error("Akun '{$username}' bukan admin (role: {$other->role}). Gunakan halaman Suspend/Pengguna untuk role non-admin.");
                return EXIT_ERROR;
            }

            $deleted = $userModel->onlyDeleted()->where('username', $username)->where('role', 'admin')->first();
            if ($deleted) {
                CLI::error("Akun admin '{$username}' berstatus terhapus (soft-deleted), bukan diban.");
                return EXIT_ERROR;
            }

            CLI::error("Akun admin '{$username}' tidak ditemukan.");
            return EXIT_ERROR;
        }

        try {
            $result = $this->restoreAdminAccount($admin, $userModel);
        } catch (\Throwable $e) {
            CLI::error("Gagal memulihkan akun admin '{$username}': " . $e->getMessage());
            return EXIT_ERROR;
        }

        foreach ($result['warnings'] as $warning) {
            CLI::write('Peringatan: ' . $warning, 'yellow');
        }

        if ($result['had_db_changes']) {
            CLI::write("Akun admin '{$admin->username}' berhasil di-unban dan dibuka kuncinya.", 'green');
        } else {
            CLI::write("Akun admin '{$admin->username}' sudah aktif; penanda ban/kunci di cache dibersihkan.", 'green');
        }

        return EXIT_SUCCESS;
    }

    private function unbanAll(): int
    {
        $userModel = new UserModel();
        $admins    = $userModel->where('role', 'admin')->orderBy('id', 'ASC')->findAll();
        $redis     = $this->safeRedis();

        $restored = 0;
        $failed   = 0;

        foreach ($admins as $admin) {
            if (!$this->needsUnban($admin, $userModel, $redis)) {
                continue;
            }

            try {
                $result = $this->restoreAdminAccount($admin, $userModel);
                foreach ($result['warnings'] as $warning) {
                    CLI::write('Peringatan: ' . $warning, 'yellow');
                }
                CLI::write("Akun admin '{$admin->username}' dipulihkan.", 'green');
                $restored++;
            } catch (\Throwable $e) {
                CLI::error("Gagal memulihkan akun admin '{$admin->username}': " . $e->getMessage());
                $failed++;
            }
        }

        if ($failed > 0) {
            return EXIT_ERROR;
        }

        if ($restored === 0) {
            CLI::write('Tidak ada akun admin yang berstatus ban atau terkunci.', 'green');
        } else {
            CLI::write("Selesai — {$restored} akun admin dipulihkan.", 'green');
        }

        return EXIT_SUCCESS;
    }

    private function describeAdminStatus(object $admin, UserModel $userModel, ?object $redis): string
    {
        $flags = [];
        if ((int) ($admin->is_active ?? 0) !== 1) {
            $flags[] = 'BAN (is_active=0)';
        }
        if ($userModel->isLocked($admin)) {
            $flags[] = 'TERKUNCI';
        } elseif ((int) ($admin->login_attempts ?? 0) > 0) {
            $flags[] = 'PERINGATAN LOGIN';
        }
        if ($this->hasLockedAttempts((int) $admin->id)) {
            $flags[] = 'ATTEMPT TERKUNCI';
        }
        if ($this->hasRedisBanState((int) $admin->id, $redis)) {
            $flags[] = 'CACHE BAN/IP';
        }

        return empty($flags) ? 'AKTIF' : implode(', ', $flags);
    }

    private function needsUnban(object $admin, UserModel $userModel, ?object $redis): bool
    {
        if ((int) ($admin->is_active ?? 0) !== 1) {
            return true;
        }
        if ($userModel->isLocked($admin) || (int) ($admin->login_attempts ?? 0) > 0 || !empty($admin->locked_until)) {
            return true;
        }
        if ($this->hasLockedAttempts((int) $admin->id)) {
            return true;
        }

        return $this->hasRedisBanState((int) $admin->id, $redis);
    }

    private function hasLockedAttempts(int $userId): bool
    {
        $db  = \Config\Database::connect();
        $row = $db->table('test_attempts')
            ->select('id')
            ->where('user_id', $userId)
            ->groupStart()
                ->whereIn('status', [2, 4])
                ->orWhere('cheat_strikes >', 0)
            ->groupEnd()
            ->limit(1)
            ->get()
            ->getRow();

        return $row !== null;
    }

    private function hasRedisBanState(int $userId, ?object $redis): bool
    {
        if (!$redis) {
            return false;
        }

        try {
            if ($redis->get("user_login_token:{$userId}") === 'BANNED') {
                return true;
            }
            $banSignal = $redis->get("ban_signal:{$userId}");
            if ($banSignal !== false && $banSignal !== null && $banSignal !== '') {
                return true;
            }
            $failedIp = $redis->get("last_failed_login_ip:{$userId}");
            if (is_string($failedIp) && $failedIp !== '') {
                return true;
            }
            $rawState = $redis->get("user_auth_state:{$userId}");
            if (is_string($rawState) && $rawState !== '') {
                $decoded = json_decode($rawState, true);
                if (is_array($decoded) && empty($decoded['is_active'])) {
                    return true;
                }
            }
        } catch (\Throwable $e) {
            return false;
        }

        return false;
    }

    /**
     * @return array{had_db_changes:bool, warnings:list<string>}
     */
    private function restoreAdminAccount(object $admin, UserModel $userModel): array
    {
        $db           = \Config\Database::connect();
        $adminId      = (int) $admin->id;
        $now          = date('Y-m-d H:i:s');
        $wasInactive  = (int) ($admin->is_active ?? 0) !== 1;
        $wasLocked    = $userModel->isLocked($admin)
            || (int) ($admin->login_attempts ?? 0) > 0
            || !empty($admin->locked_until)
            || !empty($admin->cred_grace_until);
        $attemptRows  = [];
        $hadDbChanges = false;
        $warnings     = [];

        if (!$db->transBegin()) {
            throw new \RuntimeException('Tidak dapat memulai transaksi database.');
        }

        try {
            if ($wasInactive || $wasLocked) {
                $update = [
                    'is_active'        => 1,
                    'login_attempts'   => 0,
                    'locked_until'     => null,
                    'cred_grace_until' => null,
                    'updated_at'       => $now,
                ];
                if ($wasInactive) {
                    $update['unbanned_at'] = $now;
                }

                $ok = $db->table('users')
                    ->where('id', $adminId)
                    ->where('role', 'admin')
                    ->update($update);
                if ($ok === false) {
                    throw new \RuntimeException('Gagal memperbarui baris users.');
                }
                $hadDbChanges = true;
            }

            $attemptRows = $db->table('test_attempts')
                ->select('id, test_id, user_id')
                ->where('user_id', $adminId)
                ->groupStart()
                    ->whereIn('status', [2, 4])
                    ->orWhere('cheat_strikes >', 0)
                ->groupEnd()
                ->get()
                ->getResult();

            if (!empty($attemptRows)) {
                $reopenAdmin = ['status' => 1, 'cheat_strikes' => 0, 'updated_at' => $now];
                if (\App\Libraries\AttemptReasonSchema::hasColumns($db)) {
                    $reopenAdmin['pause_reason'] = 'none';
                }
                $ok1 = $db->table('test_attempts')
                    ->where('user_id', $adminId)
                    ->whereIn('status', [2, 4])
                    ->update($reopenAdmin);
                $ok2 = $db->table('test_attempts')
                    ->where('user_id', $adminId)
                    ->where('cheat_strikes >', 0)
                    ->update(['cheat_strikes' => 0, 'updated_at' => $now]);

                if ($ok1 === false || $ok2 === false) {
                    throw new \RuntimeException('Gagal mereset status test_attempts admin.');
                }
                $hadDbChanges = true;
            }

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Status transaksi database gagal.');
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }

        // Invalidasi cache & Redis hanya dilakukan sesudah commit database berhasil.
        UserAuthState::invalidateCache($adminId);

        if (!empty($attemptRows)) {
            try {
                $attemptModel = new TestAttemptModel();
                $attemptModel->clearCacheWhereIn('user_id', $adminId);
                foreach ($attemptRows as $row) {
                    $attemptModel->clearCacheForAttempt((int) $row->id, (int) $row->test_id, (int) $row->user_id);
                }
            } catch (\Throwable $e) {
                $warnings[] = 'Gagal membersihkan cache attempt: ' . $e->getMessage();
            }
        }

        try {
            $redis = RedisClient::getInstance();
            if ($redis) {
                $redis->del("ban_signal:{$adminId}");

                $storedToken = $redis->get("user_login_token:{$adminId}");
                if ($wasInactive || $storedToken === 'BANNED') {
                    $redis->del("user_login_token:{$adminId}");
                    $redis->del(SessionTakeover::deviceKey($adminId));
                }

                $failedIp = $redis->get("last_failed_login_ip:{$adminId}");
                if (is_string($failedIp) && $failedIp !== '') {
                    LoginThrottle::clearForIp($failedIp);
                    $redis->del("last_failed_login_ip:{$adminId}");
                }
            } else {
                $warnings[] = 'Redis tidak tersedia; cache sesi atau blokir IP belum dibersihkan.';
            }
        } catch (\Throwable $e) {
            $warnings[] = 'Gagal membersihkan kunci Redis: ' . $e->getMessage();
        }

        try {
            (new ActivityLogModel())->log(
                'unban_admin',
                null,
                'user',
                $adminId,
                "Unban/unlock akun admin '{$admin->username}' melalui CLI"
            );
        } catch (\Throwable $e) {
            $warnings[] = 'Gagal mencatat audit log: ' . $e->getMessage();
        }

        return [
            'had_db_changes' => $hadDbChanges,
            'warnings'       => $warnings,
        ];
    }

    private function safeRedis(): ?object
    {
        try {
            return RedisClient::getInstance();
        } catch (\Throwable $e) {
            return null;
        }
    }
}
