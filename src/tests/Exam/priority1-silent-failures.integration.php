<?php

declare(strict_types=1);

// Runtime integration checks for Priority 1 implicit-state & silent-failure fixes.
// Run inside php container: php tests/Exam/priority1-silent-failures.integration.php

namespace App\Libraries {
    if (!class_exists(RedisClient::class, false)) {
        final class RedisClient
        {
            public static ?object $spy = null;
            public static function getInstance(): ?object
            {
                return self::$spy;
            }
        }
    }
}

namespace {
    define('ENVIRONMENT', 'production');
    define('FCPATH', '/var/www/html/public/');
    require '/var/www/html/app/Config/Paths.php';
    $paths = new Config\Paths();
    require $paths->systemDirectory . '/Boot.php';
    CodeIgniter\Boot::bootConsole($paths);

    // Lightweight in-memory Cache spy
    $spyCache = new class {
        public array $store = [];
        public array $deleted = [];
        public function get(string $key)
        {
            return $this->store[$key] ?? null;
        }
        public function save(string $key, $value, int $ttl = 60): bool
        {
            $this->store[$key] = $value;
            return true;
        }
        public function delete(string $key): bool
        {
            $this->deleted[] = $key;
            unset($this->store[$key]);
            return true;
        }
        public function clean(): bool
        {
            $this->store = [];
            return true;
        }
    };
    Config\Services::injectMock('cache', $spyCache);

    class Priority1SpySession extends \CodeIgniter\Session\Session
    {
        public array $spyData = [
            'user_id'   => 920001,
            'username'  => 'p1_student',
            'firstname' => 'Priority',
            'lastname'  => 'One',
            'role'      => 'siswa',
        ];
        public array $spyFlash = [];
        public function __construct() {}
        public function start() { return $this; }
        public function get(?string $key = null)
        {
            return $key === null ? $this->spyData : ($this->spyData[$key] ?? null);
        }
        public function has(string $key): bool
        {
            return isset($this->spyData[$key]);
        }
        public function set($data, $value = null): void
        {
            if (is_array($data)) {
                $this->spyData = array_merge($this->spyData, $data);
            } elseif ($data !== null) {
                $this->spyData[$data] = $value;
            }
        }
        public function remove($key): void
        {
            foreach ((array) $key as $k) {
                unset($this->spyData[$k]);
            }
        }
        public function setFlashdata($data, $value = null): void
        {
            if (is_string($data)) {
                $this->spyFlash[$data] = $value;
            }
        }
        public function destroy(): void {}
    }
    $testSession = new Priority1SpySession();
    Config\Services::injectMock('session', $testSession);

    $checks = 0;
    $failures = 0;
    $expect = static function ($actual, $expected, string $label) use (&$checks): void {
        $checks++;
        if ($actual !== $expected) {
            throw new RuntimeException($label . ': expected ' . json_encode($expected) . ', got ' . json_encode($actual));
        }
    };
    $assertTrue = static function (bool $cond, string $label) use (&$checks): void {
        $checks++;
        if (!$cond) {
            throw new RuntimeException($label . ': assertion failed');
        }
    };
    $run = static function (string $label, callable $fn) use (&$failures): void {
        try {
            $fn();
            echo "PASS {$label}\n";
        } catch (Throwable $e) {
            $failures++;
            echo "FAIL {$label}: {$e->getMessage()}\n";
        }
    };

    // -------------------------------------------------------------------------
    // 1. StateRegistry consistency & new Priority 1 state machines
    // -------------------------------------------------------------------------
    $run('StateRegistry registers Priority 1 machines and verifies consistency', static function () use ($expect, $assertTrue): void {
        $payload = App\Libraries\StateRegistry::toArray();
        $expect($payload['consistency']['ok'] ?? false, true, 'StateRegistry consistency ok');
        $expect($payload['consistency']['errors'] ?? null, [], 'StateRegistry errors empty');
        foreach (['environment_installer_gate', 'kiosk_session_phase', 'answer_sync_finalization'] as $m) {
            $assertTrue(isset($payload['machines'][$m]), "StateRegistry contains {$m}");
        }
        $assertTrue(
            isset($payload['machines']['kiosk_session_phase']['states']['post_submit_review']),
            'kiosk_session_phase has post_submit_review'
        );
        $assertTrue(
            isset($payload['machines']['answer_sync_finalization']['states']['sync_pending_retry']),
            'answer_sync_finalization has sync_pending_retry'
        );
    });

    // -------------------------------------------------------------------------
    // 2. EnvironmentGate explicit states, parser tolerances, and permissions
    // -------------------------------------------------------------------------
    $run('EnvironmentGate parses INSTALLER_LOCKED variants and rejects comments', static function () use ($expect): void {
        $expect(App\Libraries\EnvironmentGate::isInstallerLocked("INSTALLER_LOCKED=true\n"), true, 'exact true');
        $expect(App\Libraries\EnvironmentGate::isInstallerLocked("INSTALLER_LOCKED= true\n"), true, 'space after equals');
        $expect(App\Libraries\EnvironmentGate::isInstallerLocked("INSTALLER_LOCKED = 'true'\n"), true, 'single quoted true');
        $expect(App\Libraries\EnvironmentGate::isInstallerLocked("INSTALLER_LOCKED = \"TRUE\" # locked\n"), true, 'double quoted uppercase + inline comment');
        $expect(App\Libraries\EnvironmentGate::isInstallerLocked("INSTALLER_LOCKED = 1\n"), true, 'numeric 1');
        $expect(App\Libraries\EnvironmentGate::isInstallerLocked("# INSTALLER_LOCKED=true\n"), false, 'commented line');
        $expect(App\Libraries\EnvironmentGate::isInstallerLocked("   # INSTALLER_LOCKED = true\n"), false, 'indented comment line');
        $expect(App\Libraries\EnvironmentGate::isInstallerLocked("INSTALLER_LOCKED=false\n"), false, 'explicit false');
        $expect(App\Libraries\EnvironmentGate::isInstallerLocked("OTHER_INSTALLER_LOCKED=true\n"), false, 'prefix mismatch');
        $expect(App\Libraries\EnvironmentGate::isInstallerLocked("INSTALLER_LOCKED=true\nINSTALLER_LOCKED=false\n"), false, 'last value wins');
    });

    $run('EnvironmentGate::resolve skips unreadable env and resolves explicit states', static function () use ($expect, $assertTrue): void {
        $tmpBase = sys_get_temp_dir() . '/p1_env_' . bin2hex(random_bytes(4));
        $appRoot = $tmpBase . '/app';
        $volDir  = $tmpBase . '/vol';
        $ovrDir  = $tmpBase . '/ovr';
        @mkdir($appRoot, 0755, true);
        @mkdir($volDir, 0755, true);
        @mkdir($ovrDir, 0755, true);

        try {
            // Missing everywhere -> missing_or_unreadable
            $resMissing = App\Libraries\EnvironmentGate::resolve($appRoot, '', $volDir . '/.env');
            $expect($resMissing['state'], App\Libraries\EnvironmentGate::STATE_MISSING_OR_UNREADABLE, 'missing state');
            $expect($resMissing['installer_locked'], false, 'missing locked');

            // Host bind exists with space after '=' -> locked_ready
            file_put_contents($appRoot . '/.env', "INSTALLER_LOCKED= true\n");
            $resHost = App\Libraries\EnvironmentGate::resolve($appRoot, '', $volDir . '/.env');
            $expect($resHost['state'], App\Libraries\EnvironmentGate::STATE_LOCKED_READY, 'host locked_ready');
            $expect($resHost['source'], 'host_bind', 'host source');

            // Container volume exists and is readable with false -> takes precedence as unlocked_needs_install
            file_put_contents($volDir . '/.env', "INSTALLER_LOCKED=false\n");
            $resVol = App\Libraries\EnvironmentGate::resolve($appRoot, '', $volDir . '/.env');
            $expect($resVol['state'], App\Libraries\EnvironmentGate::STATE_UNLOCKED_NEEDS_INSTALL, 'vol unlocked');
            $expect($resVol['source'], 'container_volume', 'vol source');

            // Unreadable container volume (chmod 0000 when running as non-root www-data UID 33) falls through to host_bind
            chmod($volDir . '/.env', 0000);
            if (function_exists('posix_geteuid') && posix_geteuid() !== 0) {
                $resFallback = App\Libraries\EnvironmentGate::resolve($appRoot, '', $volDir . '/.env');
                $expect($resFallback['state'], App\Libraries\EnvironmentGate::STATE_LOCKED_READY, 'fallback past unreadable');
                $expect($resFallback['source'], 'host_bind', 'fallback source');
            }
            chmod($volDir . '/.env', 0640);

            // Override dir takes highest precedence
            file_put_contents($ovrDir . '/.env', "INSTALLER_LOCKED = 'true'\n");
            $resOvr = App\Libraries\EnvironmentGate::resolve($appRoot, $ovrDir, $volDir . '/.env');
            $expect($resOvr['state'], App\Libraries\EnvironmentGate::STATE_LOCKED_READY, 'override locked');
            $expect($resOvr['source'], 'cbt_env_dir', 'override source');

            $pathsObj = new Config\Paths();
            $assertTrue(is_dir(rtrim($pathsObj->envDirectory, '/\\')), 'Config\\Paths resolves valid envDirectory');
        } finally {
            @chmod($volDir . '/.env', 0644);
            @unlink($appRoot . '/.env');
            @unlink($volDir . '/.env');
            @unlink($ovrDir . '/.env');
            @rmdir($appRoot);
            @rmdir($volDir);
            @rmdir($ovrDir);
            @rmdir($tmpBase);
        }
    });

    // -------------------------------------------------------------------------
    // 3. Kiosk Heartbeat post_submit_review (real HTTP loopback against MariaDB + Redis)
    // -------------------------------------------------------------------------
    $run('kiosk-heartbeat.php handles post_submit_review without 401 trap and enforces DeviceBan/user inactive', static function () use ($expect, $assertTrue): void {
        $cfg   = App\Libraries\RedisConnectionConfig::fromEnvironment();
        $dbCfg = config('Database')->default;

        $realRedis = new Redis();
        $assertTrue($realRedis->connect($cfg->host, $cfg->port, 2.0), 'real Redis connect');
        if ($cfg->password !== '') {
            $assertTrue($realRedis->auth($cfg->password), 'real Redis auth');
        }

        $ext = Config\Database::connect('default', false);
        $tag = bin2hex(random_bytes(5));
        $now = date('Y-m-d H:i:s');
        $devId = 'p1hbdev_' . $tag;
        $ids = [];
        $wsTok = null;
        $proc = null;

        try {
            $ext->table('users')->insert([
                'username'     => 'p1hb_' . $tag,
                'email'        => 'p1hb_' . $tag . '@example.test',
                'password'     => password_hash('Secret123!', PASSWORD_BCRYPT, ['cost' => 4]),
                'role'         => 'siswa',
                'firstname'    => 'Hb',
                'lastname'     => $tag,
                'is_active'    => 1,
                'auth_version' => 1,
                'cred_version' => 1,
                'created_at'   => $now,
                'updated_at'   => $now,
            ]);
            $ids['siswa'] = (int) $ext->insertID();

            $ext->table('tests')->insert([
                'name'             => 'p1hb_test_' . $tag,
                'begin_time'       => date('Y-m-d H:i:s', time() - 600),
                'end_time'         => date('Y-m-d H:i:s', time() + 600),
                'duration_minutes' => 30,
                'max_score'        => 100,
                'is_enabled'       => 1,
                'user_id'          => $ids['siswa'],
                'exam_mode'        => 'dynamic',
                'created_at'       => $now,
                'updated_at'       => $now,
            ]);
            $ids['test'] = (int) $ext->insertID();

            $ext->table('test_attempts')->insert([
                'test_id'        => $ids['test'],
                'user_id'        => $ids['siswa'],
                'attempt_number' => 1,
                'status'         => 1,
                'started_at'     => $now,
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);
            $ids['attempt'] = (int) $ext->insertID();

            $wsTok = App\Libraries\WebSocketToken::issueStudentToken(
                $ids['siswa'],
                $ids['attempt'],
                $ids['test'],
                1,
                $realRedis,
                false
            );
            $assertTrue(is_string($wsTok) && strlen($wsTok) === 32, 'ws token issued');

            $sock = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
            $assertTrue($sock !== false, 'ephemeral socket bind');
            $addr = stream_socket_get_name($sock, false);
            fclose($sock);
            [, $port] = explode(':', $addr);

            $docRoot = '/var/www/html/public';
            $env = array_merge($_ENV, [
                'REDIS_HOST'                 => $cfg->host,
                'REDIS_PORT'                 => (string) $cfg->port,
                'REDIS_PASSWORD'             => $cfg->password,
                'DB_HOST'                    => (string) ($dbCfg['hostname'] ?? '127.0.0.1'),
                'DB_PORT'                    => (string) ($dbCfg['port'] ?? '3306'),
                'DB_DATABASE'                => (string) ($dbCfg['database'] ?? 'cbt-mf'),
                'DB_USERNAME'                => (string) ($dbCfg['username'] ?? 'root'),
                'DB_PASSWORD'                => (string) ($dbCfg['password'] ?? ''),
                'RATE_LIMIT_TRUSTED_PROXIES' => '',
            ]);

            $proc = proc_open(
                [PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', $docRoot],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                '/var/www/html',
                $env
            );
            $assertTrue(is_resource($proc), 'php -S started');

            $ready = false;
            for ($i = 0; $i < 40; $i++) {
                $conn = @fsockopen('127.0.0.1', (int) $port, $e1, $e2, 0.2);
                if ($conn !== false) {
                    fclose($conn);
                    $ready = true;
                    break;
                }
                usleep(50000);
            }
            $assertTrue($ready, 'php -S ready');

            $postHb = static function (array $payload) use ($port): array {
                $ctx = stream_context_create([
                    'http' => [
                        'method'        => 'POST',
                        'header'        => "Content-Type: application/json\r\n",
                        'content'       => json_encode($payload),
                        'ignore_errors' => true,
                        'timeout'       => 5,
                    ],
                ]);
                $raw = file_get_contents("http://127.0.0.1:{$port}/kiosk-heartbeat.php", false, $ctx);
                $code = 0;
                if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
                    $code = (int) $m[1];
                }
                return [$code, json_decode($raw ?: '{}', true) ?: []];
            };

            $liveKey = "kiosk_live:{$ids['test']}:{$ids['siswa']}";
            $ctxKey  = "kiosk_hb_ctx:{$ids['attempt']}";

            // 3a. Active exam (status = 1) -> 200 phase=in_exam, kiosk_live written
            [$c1, $b1] = $postHb(['token' => $wsTok, 'device_id' => $devId, 'battery' => 90, 'network' => 'wifi']);
            $expect($c1, 200, 'active attempt heartbeat code');
            $expect($b1['phase'] ?? null, 'in_exam', 'active attempt heartbeat phase');
            $assertTrue((int) $realRedis->exists($liveKey) === 1, 'kiosk_live created for active exam');

            // 3b. Student finishes (status = 3) and 30s context cache expires -> 200 phase=post_submit_review (NOT 401!) and kiosk_live deleted
            $ext->table('test_attempts')->where('id', $ids['attempt'])->update(['status' => 3, 'finished_at' => $now]);
            $realRedis->del($ctxKey);

            [$c2, $b2] = $postHb(['token' => $wsTok, 'device_id' => $devId, 'battery' => 90, 'network' => 'wifi']);
            $expect($c2, 200, 'completed attempt heartbeat code');
            $expect($b2['phase'] ?? null, 'post_submit_review', 'completed attempt heartbeat phase');
            $expect((int) $realRedis->exists($liveKey), 0, 'kiosk_live cleared on post_submit_review');

            // 3c. Cached context hit for post_submit_review still returns 200 post_submit_review
            [$c3, $b3] = $postHb(['token' => $wsTok, 'device_id' => $devId]);
            $expect($c3, 200, 'cached post_submit_review code');
            $expect($b3['phase'] ?? null, 'post_submit_review', 'cached post_submit_review phase');

            // 3d. Device ban still enforces 403 even during post_submit_review
            $assertTrue((bool) $ext->table('kiosk_banned_devices')->insert([
                'device_id'  => $devId,
                'reason'     => 'Test ban',
                'banned_by'  => $ids['siswa'],
                'banned_at'  => $now,
            ]), 'insert kiosk_banned_devices for heartbeat test');
            $realRedis->del('kiosk_device_ban:' . $devId, 'kiosk_device_ban_reason:' . $devId);
            [$c4, $b4] = $postHb(['token' => $wsTok, 'device_id' => $devId]);
            $expect($c4, 403, 'banned device in post_submit_review returns 403');
            $expect($b4['status'] ?? null, 'device_banned', 'banned device status');

            // 3e. Deactivated user returns 401
            $ext->table('kiosk_banned_devices')->where('device_id', $devId)->delete();
            $realRedis->del('kiosk_device_ban:' . $devId, 'kiosk_device_ban_reason:' . $devId, $ctxKey);
            $ext->table('users')->where('id', $ids['siswa'])->update(['is_active' => 0]);
            [$c5] = $postHb(['token' => $wsTok, 'device_id' => $devId]);
            $expect($c5, 401, 'inactive user heartbeat returns 401');

            // 3f. Token revoked by proctor_eject (recoverable pause) returns 200 post_submit_review once (no 401 block trap), then 401 on replay
            $ext->table('users')->where('id', $ids['siswa'])->update(['is_active' => 1]);
            $ext->table('test_attempts')->where('id', $ids['attempt'])->update(['status' => 2]);
            $realRedis->setex('user_auth_state:' . $ids['siswa'], 60, (string) json_encode(['is_active' => 1, 'auth_version' => 1]));
            $ejectedTok = bin2hex(random_bytes(16));
            $realRedis->setex('kiosk_hb_ejected_token:' . $ejectedTok, 60, (string) json_encode([
                'user_id'      => $ids['siswa'],
                'attempt_id'   => $ids['attempt'],
                'test_id'      => $ids['test'],
                'auth_version' => 1,
                'pause_reason' => 'proctor_eject',
            ]));
            $realRedis->hMSet($liveKey, ['ts' => (string) time()]);
            [$c6, $b6] = $postHb(['token' => $ejectedTok, 'device_id' => $devId]);
            $expect($c6, 200, 'proctor_eject revoked token heartbeat returns 200 (not 401 trap)');
            $expect($b6['phase'] ?? null, 'post_submit_review', 'proctor_eject revoked token stops heartbeat cleanly');
            $expect((int) $realRedis->exists($liveKey), 0, 'kiosk_live cleared on ejected token stop');
            [$c7] = $postHb(['token' => $ejectedTok, 'device_id' => $devId]);
            $expect($c7, 401, 'proctor_eject marker is single-use (replay returns 401)');
            // 3g. Explicit kiosk_hb_token stays valid across proctor_eject (PAUSED=2), returns 200 phase=paused & clears kiosk_live without 401 trap
            $hbTok = bin2hex(random_bytes(16));
            $realRedis->setex('kiosk_hb_token:' . $hbTok, 60, (string) json_encode([
                'user_id'      => $ids['siswa'],
                'attempt_id'   => $ids['attempt'],
                'test_id'      => $ids['test'],
                'auth_version' => 1,
                'purpose'      => 'kiosk_heartbeat',
            ]));
            $realRedis->del($ctxKey);
            $realRedis->hMSet($liveKey, ['ts' => (string) time()]);
            [$c8, $b8] = $postHb(['token' => $hbTok, 'device_id' => $devId]);
            $expect($c8, 200, 'kiosk_hb_token on PAUSED attempt returns 200 (not 401)');
            $expect($b8['phase'] ?? null, 'paused', 'kiosk_hb_token on PAUSED attempt returns explicit phase=paused');
            $expect((int) $realRedis->exists($liveKey), 0, 'kiosk_live cleared on paused phase');
            $realRedis->del('kiosk_hb_token:' . $hbTok);

            // (9) Eject -> Request Unban approved -> AttemptTransition::releaseSuspendedUser():
            //     user masih is_active=1 dengan login_token aktif. Release TIDAK boleh menghapus
            //     user_login_token/device binding aktif, harus invalidasi kiosk_hb_ctx & beri entry grace,
            //     lalu heartbeat pasca-reload wajib 200 phase=in_exam (bukan 401 invalid_token).
            $activeLoginTok = 'active_login_tok_' . bin2hex(random_bytes(8));
            $realRedis->setex("user_login_token:{$ids['siswa']}", 3600, $activeLoginTok);
            $realRedis->setex(App\Libraries\SessionTakeover::deviceKey($ids['siswa']), 3600, $devId);
            $realRedis->setex($ctxKey, 30, json_encode([
                'ok'           => true,
                'phase'        => 'paused',
                'user_id'      => $ids['siswa'],
                'test_id'      => $ids['test'],
                'auth_version' => 1,
            ]));
            $prevSpy = App\Libraries\RedisClient::$spy;
            App\Libraries\RedisClient::$spy = $realRedis;
            try {
                $relOk = App\Libraries\AttemptTransition::releaseSuspendedUser($ext, new App\Models\TestAttemptModel(), $ids['siswa']);
                $expect($relOk, true, 'releaseSuspendedUser succeeds for ejected active user');
                $expect($realRedis->get("user_login_token:{$ids['siswa']}"), $activeLoginTok, 'releaseSuspendedUser preserves active non-BANNED user_login_token');
                $expect($realRedis->get(App\Libraries\SessionTakeover::deviceKey($ids['siswa'])), $devId, 'releaseSuspendedUser preserves active device binding');
                $expect($realRedis->get($ctxKey), false, 'releaseSuspendedUser invalidates stale kiosk_hb_ctx');
                $expect((int) $realRedis->exists(App\Libraries\KioskPresence::entryGraceKey($ids['test'], $ids['siswa'])), 1, 'releaseSuspendedUser grants kiosk entry grace');

                // Rotasi hb_token saat reload memberi grace TTL singkat (<=30s) agar heartbeat in-flight tidak 401
                $hbRot1 = App\Libraries\WebSocketToken::issueHeartbeatToken($ids['siswa'], $ids['attempt'], $ids['test'], 1, $realRedis, false, $activeLoginTok);
                $hbRot2 = App\Libraries\WebSocketToken::issueHeartbeatToken($ids['siswa'], $ids['attempt'], $ids['test'], 1, $realRedis, false, $activeLoginTok);
                $rot1Ttl = $realRedis->ttl('kiosk_hb_token:' . $hbRot1);
                $assertTrue($rot1Ttl > 0 && $rot1Ttl <= App\Libraries\WebSocketToken::HEARTBEAT_ROTATION_GRACE_SECONDS, 'previous rotated kiosk_hb_token gets short grace TTL instead of instant 401');

                [$c9, $b9] = $postHb(['token' => $hbRot2, 'device_id' => $devId]);
                $expect($c9, 200, 'heartbeat immediately after eject->unban release returns 200 (not 401)');
                $expect($b9['phase'] ?? null, 'in_exam', 'heartbeat after eject->unban release returns phase=in_exam');
                $expect((int) $realRedis->exists($liveKey), 1, 'kiosk_live restored after eject->unban release');
                $realRedis->del('kiosk_hb_token:' . $hbRot1, 'kiosk_hb_token:' . $hbRot2, App\Libraries\WebSocketToken::attemptHeartbeatTokenKey($ids['attempt']));

                // (10) Account ban (is_active=0, user_login_token=BANNED) -> releaseSuspendedUser():
                //      sentinel BANNED & device binding HARUS dihapus bersih.
                $ext->table('users')->where('id', $ids['siswa'])->update(['is_active' => 0]);
                $ext->table('test_attempts')->where('id', $ids['attempt'])->update(['status' => 4]);
                $realRedis->setex("user_login_token:{$ids['siswa']}", 3600, 'BANNED');
                $realRedis->setex(App\Libraries\SessionTakeover::deviceKey($ids['siswa']), 3600, $devId);
                $realRedis->setex("ban_signal:{$ids['siswa']}", 120, '1');
                $realRedis->setex($ctxKey, 15, json_encode(['ok' => false, 'phase' => 'invalid', 'user_id' => $ids['siswa'], 'test_id' => $ids['test'], 'auth_version' => 1]));

                $relBanOk = App\Libraries\AttemptTransition::releaseSuspendedUser($ext, new App\Models\TestAttemptModel(), $ids['siswa']);
                $expect($relBanOk, true, 'releaseSuspendedUser succeeds for banned user');
                $expect($realRedis->get("user_login_token:{$ids['siswa']}"), false, 'releaseSuspendedUser clears BANNED user_login_token');
                $expect($realRedis->get(App\Libraries\SessionTakeover::deviceKey($ids['siswa'])), false, 'releaseSuspendedUser clears device binding on banned release');
                $expect($realRedis->get("ban_signal:{$ids['siswa']}"), false, 'releaseSuspendedUser clears ban_signal');
                $expect($realRedis->get($ctxKey), false, 'releaseSuspendedUser clears invalid kiosk_hb_ctx after account unban');
            } finally {
                App\Libraries\RedisClient::$spy = $prevSpy;
                $realRedis->del(
                    "user_login_token:{$ids['siswa']}",
                    App\Libraries\SessionTakeover::deviceKey($ids['siswa']),
                    "ban_signal:{$ids['siswa']}",
                    App\Libraries\KioskPresence::entryGraceKey($ids['test'], $ids['siswa'])
                );
            }
        } finally {
            if (is_resource($proc)) {
                proc_terminate($proc);
                proc_close($proc);
            }
            if (!empty($ids['test']) && !empty($ids['siswa'])) {
                $ext->table('exam_kiosk_events')->where('exam_session_id', $ids['test'])->where('student_id', $ids['siswa'])->delete();
            }
            $ext->table('kiosk_banned_devices')->where('device_id', $devId)->delete();
            if (!empty($ids['attempt'])) {
                $ext->table('test_attempts')->where('id', $ids['attempt'])->delete();
                $realRedis->del("kiosk_hb_ctx:{$ids['attempt']}");
            }
            if (!empty($ids['test'])) {
                $ext->table('tests')->where('id', $ids['test'])->delete();
            }
            if (!empty($ids['siswa'])) {
                $ext->table('users')->where('id', $ids['siswa'])->delete();
                $realRedis->del("user_auth_state:{$ids['siswa']}", "user_ws_tokens:{$ids['siswa']}");
            }
            if (!empty($ids['test']) && !empty($ids['siswa'])) {
                $realRedis->del("kiosk_live:{$ids['test']}:{$ids['siswa']}");
            }
            if (is_string($wsTok)) {
                $realRedis->del("ws_student_token:{$wsTok}");
            }
            $realRedis->del(
                'kiosk_device_ban:' . $devId,
                'kiosk_device_ban_reason:' . $devId,
                'kiosk_hb_rl:' . hash('sha256', '127.0.0.1|' . $devId),
                'kiosk_hb_ip_rl:' . hash('sha256', '127.0.0.1')
            );
            $realRedis->close();
            $ext->close();
        }
    });

    // -------------------------------------------------------------------------
    // Isolate MariaDB tables via connection-local TEMPORARY TABLEs + Redis spy
    // -------------------------------------------------------------------------
    $redisSpy = new class {
        public array $kv = [];
        public array $hashes = [];
        public array $events = [];
        public bool $throwOnRead = false;
        public bool $throwOnFlush = false;

        public function get($key)
        {
            if ($this->throwOnRead) {
                throw new \RedisException('Simulated Redis read failure');
            }
            return $this->kv[$key] ?? false;
        }
        public function setex($key, $ttl, $value)
        {
            if ($this->throwOnRead) {
                throw new \RedisException('Simulated Redis write failure');
            }
            $this->kv[$key] = (string) $value;
            return true;
        }
        public function del(...$keys)
        {
            foreach ($keys as $key) {
                unset($this->kv[$key], $this->hashes[$key]);
            }
            return 1;
        }
        public function hGet($key, $field)
        {
            if ($this->throwOnRead) {
                throw new \RedisException('Simulated Redis hGet failure');
            }
            return $this->hashes[$key][$field] ?? false;
        }
        public function hSet($key, $field, $value)
        {
            $this->hashes[$key][$field] = $value;
            return 1;
        }
        public function hGetAll($key)
        {
            if ($this->throwOnFlush) {
                throw new \RedisException('Simulated Redis hGetAll failure');
            }
            return $this->hashes[$key] ?? [];
        }
        public function hLen($key)
        {
            return count($this->hashes[$key] ?? []);
        }
        public function eval($script, $args = [], $numKeys = 0)
        {
            if ($numKeys >= 1 && isset($args[0])) {
                $key = $args[0];
                for ($i = 1; $i < count($args); $i += 2) {
                    $field = $args[$i];
                    $val   = $args[$i + 1] ?? null;
                    if (($this->hashes[$key][$field] ?? null) === $val) {
                        unset($this->hashes[$key][$field]);
                    }
                }
            }
            return 1;
        }
        public function publish($channel, $value)
        {
            $this->events[] = json_decode($value, true);
            return 1;
        }
    };
    App\Libraries\RedisClient::$spy = $redisSpy;

    $db = Config\Database::connect();
    (new ReflectionProperty($db, 'DBDebug'))->setValue($db, false);
    foreach ([
        'users',
        'tests',
        'test_groups',
        'user_groups',
        'test_attempts',
        'test_logs',
        'test_log_answers',
        'questions',
        'activity_logs',
        'settings',
        'kiosk_banned_devices',
        'exam_kiosk_events',
    ] as $table) {
        $schema = $db->query("SHOW CREATE TABLE `{$table}`")->getRowArray()['Create Table'];
        $schema = preg_replace('/^CREATE TABLE/', 'CREATE TEMPORARY TABLE', $schema);
        $schema = preg_replace('/^  CONSTRAINT .*FOREIGN KEY.*\R/m', '', $schema);
        $schema = preg_replace('/,\R\)/', "\n)", $schema);
        if ($db->query($schema) === false) {
            throw new RuntimeException('Cannot isolate ' . $table . ': ' . json_encode($db->error()));
        }
    }

    $uid = 920001;
    $gid = 920001;
    $tid = 920001;
    $aid = 920001;
    $qid = 920001;
    $lid = 920001;
    $now = date('Y-m-d H:i:s');

    $db->table('users')->insert([
        'id'           => $uid,
        'username'     => 'p1_student',
        'password'     => password_hash('Secret123!', PASSWORD_BCRYPT, ['cost' => 4]),
        'firstname'    => 'Priority',
        'lastname'     => 'One',
        'role'         => 'siswa',
        'is_active'    => 1,
        'auth_version' => 1,
        'cred_version' => 1,
        'created_at'   => $now,
        'updated_at'   => $now,
    ]);
    $db->table('user_groups')->insert(['user_id' => $uid, 'group_id' => $gid]);
    $db->table('test_groups')->insert(['test_id' => $tid, 'group_id' => $gid]);
    $db->table('tests')->insert([
        'id'               => $tid,
        'name'             => 'Priority 1 Fixture Exam',
        'user_id'          => $uid,
        'begin_time'       => date('Y-m-d H:i:s', time() - 300),
        'end_time'         => date('Y-m-d H:i:s', time() + 3600),
        'duration_minutes' => 60,
        'max_score'        => 100,
        'passing_score'    => 70,
        'score_right'      => 1,
        'score_wrong'      => 0,
        'score_unanswered' => 0,
        'is_enabled'       => 1,
        'require_kiosk'    => 0,
        'exam_mode'        => 'static',
        'created_at'       => $now,
        'updated_at'       => $now,
    ]);
    $db->table('questions')->insert([
        'id'            => $qid,
        'subject_id'    => 1,
        'question_text' => '<p>1 + 1 = ?</p>',
        'question_type' => 1,
        'answer_mode'   => 'exact',
        'created_at'    => $now,
        'updated_at'    => $now,
    ]);
    $db->table('test_attempts')->insert([
        'id'             => $aid,
        'test_id'        => $tid,
        'user_id'        => $uid,
        'attempt_number' => 1,
        'status'         => 1,
        'started_at'     => date('Y-m-d H:i:s', time() - 60),
        'created_at'     => $now,
        'updated_at'     => $now,
    ]);
    $db->table('test_logs')->insert([
        'id'              => $lid,
        'test_attempt_id' => $aid,
        'question_id'     => $qid,
        'question_text'   => '<p>1 + 1 = ?</p>',
        'question_type'   => 1,
        'display_order'   => 1,
        'num_answers'     => 2,
        'created_at'      => $now,
        'updated_at'      => $now,
    ]);
    $db->table('test_log_answers')->insert([
        'id'            => 920001,
        'test_log_id'   => $lid,
        'answer_id'     => 5001,
        'answer_text'   => '2',
        'is_correct'    => 1,
        'is_selected'   => 0,
        'display_order' => 1,
    ]);
    $db->table('test_log_answers')->insert([
        'id'            => 920002,
        'test_log_id'   => $lid,
        'answer_id'     => 5002,
        'answer_text'   => '3',
        'is_correct'    => 0,
        'is_selected'   => 0,
        'display_order' => 2,
    ]);

    $makeRequest = static function (array $post = [], array $headers = [], bool $ajax = true) {
        $req = new CodeIgniter\HTTP\IncomingRequest(
            new Config\App(),
            new CodeIgniter\HTTP\SiteURI(new Config\App(), 'api/exam/finish'),
            null,
            new CodeIgniter\HTTP\UserAgent()
        );
        $req->setMethod('POST');
        $req->setGlobal('post', $post);
        $req->setGlobal('request', $post);
        foreach ($headers as $k => $v) {
            $req->setHeader($k, $v);
        }
        if ($ajax) {
            $req->setHeader('X-Requested-With', 'XMLHttpRequest');
        }
        Config\Services::injectMock('request', $req);
        return $req;
    };

    // -------------------------------------------------------------------------
    // 4. ExamApiController::verifyKioskStartContext() — DeviceBan 1-arg & degraded audit
    // -------------------------------------------------------------------------
    $run('ExamApiController::verifyKioskStartContext enforces DeviceBan, mismatch, and degraded_audited', static function () use ($db, $redisSpy, $uid, $tid, $now, $makeRequest, $expect, $assertTrue): void {
        App\Libraries\RedisClient::$spy = $redisSpy;
        $redisSpy->throwOnRead = false;
        $redisSpy->kv = [];
        $redisSpy->hashes = [];

        $ctrl = new App\Controllers\Api\ExamApiController();
        $method = new ReflectionMethod($ctrl, 'verifyKioskStartContext');

        $kioskHeaders = [
            'Origin'           => 'https://appassets.androidplatform.net',
            'X-Requested-With' => 'kiosk-bundle',
            'User-Agent'       => 'Mozilla/5.0 (Linux; Android 13) AppleWebKit/537.36',
        ];

        // 4a. Banned incoming device_id must return 'device_banned' (previously bypassed via TypeError!)
        $assertTrue((bool) $db->table('kiosk_banned_devices')->insert([
            'device_id'  => 'dev_banned_in',
            'reason'     => 'Banned start device',
            'banned_by'  => $uid,
            'banned_at'  => $now,
        ]), 'insert dev_banned_in');
        $ctrl->initController($makeRequest(['device_id' => 'dev_banned_in'], $kioskHeaders), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
        $expect($method->invoke($ctrl, $tid, $uid), 'device_banned', 'banned incoming device blocked');

        // 4b. Banned bound device (even when incoming device_id omitted) must return 'device_banned'
        $assertTrue((bool) $db->table('kiosk_banned_devices')->insert([
            'device_id'  => 'dev_banned_bound',
            'reason'     => 'Banned bound device',
            'banned_by'  => $uid,
            'banned_at'  => $now,
        ]), 'insert dev_banned_bound');
        $redisSpy->kv[App\Libraries\SessionTakeover::deviceKey($uid)] = 'dev_banned_bound';
        $ctrl->initController($makeRequest([], $kioskHeaders), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
        $expect($method->invoke($ctrl, $tid, $uid), 'device_banned', 'banned bound device blocked');

        // 4c. Valid bound device mismatch -> 'device_mismatch'
        $redisSpy->kv[App\Libraries\SessionTakeover::deviceKey($uid)] = 'dev_ok_bound';
        $ctrl->initController($makeRequest(['device_id' => 'dev_other'], $kioskHeaders), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
        $expect($method->invoke($ctrl, $tid, $uid), 'device_mismatch', 'device mismatch blocked');

        // 4d. Valid matching device + fresh heartbeat -> allowed (null)
        $redisSpy->hashes["kiosk_live:{$tid}:{$uid}"]['ts'] = (string) time();
        $ctrl->initController($makeRequest(['device_id' => 'dev_ok_bound'], $kioskHeaders), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
        $expect($method->invoke($ctrl, $tid, $uid), null, 'matching valid kiosk session allowed');

        // 4e. Missing heartbeat and missing bound device -> 'no_kiosk_session'
        $redisSpy->kv = [];
        $redisSpy->hashes = [];
        $ctrl->initController($makeRequest(['device_id' => 'dev_ok_bound'], $kioskHeaders), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
        $expect($method->invoke($ctrl, $tid, $uid), 'no_kiosk_session', 'no kiosk session rejected');

        // 4f. Redis exception -> degraded_audited logged; empty device_id rejected, non-empty allowed
        $db->table('exam_kiosk_events')->truncate();
        $redisSpy->throwOnRead = true;
        $ctrl->initController($makeRequest([], $kioskHeaders), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
        $expect($method->invoke($ctrl, $tid, $uid), 'no_kiosk_session', 'redis degraded without device_id rejected');

        $ctrl->initController($makeRequest(['device_id' => 'dev_ok_bound'], $kioskHeaders), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));
        $expect($method->invoke($ctrl, $tid, $uid), null, 'redis degraded with device_id allowed under audit');

        $redisSpy->throwOnRead = false;
        $auditCount = $db->table('exam_kiosk_events')
            ->where('exam_session_id', $tid)
            ->where('student_id', $uid)
            ->like('event_details', 'redis_degraded_start')
            ->countAllResults();
        $assertTrue($auditCount >= 2, 'redis_degraded_start audit entries recorded');
    });

    // -------------------------------------------------------------------------
    // 5. SettingController::BOOLEAN_KEYS isolation
    // -------------------------------------------------------------------------
    $run('SettingController::update preserves kiosk_* and allow_registration booleans and ignores installer_locked', static function () use ($db, $now, $makeRequest, $expect): void {
        $db->table('settings')->truncate();
        $initialSettings = [
            ['key' => 'app_name',                    'value' => 'CBT Lama', 'type' => 'string',  'group' => 'general'],
            ['key' => 'anti_cheat_enabled',          'value' => '1',        'type' => 'boolean', 'group' => 'security'],
            ['key' => 'allow_registration',          'value' => '1',        'type' => 'boolean', 'group' => 'security'],
            ['key' => 'kiosk_siren_enabled',         'value' => '1',        'type' => 'boolean', 'group' => 'kiosk'],
            ['key' => 'kiosk_siren_max_volume',      'value' => '1',        'type' => 'boolean', 'group' => 'kiosk'],
            ['key' => 'kiosk_enforce_home_launcher', 'value' => '1',        'type' => 'boolean', 'group' => 'kiosk'],
            ['key' => 'kiosk_block_clipboard',       'value' => '1',        'type' => 'boolean', 'group' => 'kiosk'],
            ['key' => 'kiosk_overlay_guard_enabled', 'value' => '1',        'type' => 'boolean', 'group' => 'kiosk'],
            ['key' => 'kiosk_enforce_dnd',           'value' => '1',        'type' => 'boolean', 'group' => 'kiosk'],
        ];
        foreach ($initialSettings as $row) {
            $row['created_at'] = $now;
            $row['updated_at'] = $now;
            $db->table('settings')->insert($row);
        }

        $ctrl = new App\Controllers\Admin\SettingController();
        // Post /admin/settings without kiosk_* keys, without allow_registration, without installer_locked, and with anti_cheat_enabled unchecked
        $ctrl->initController(
            $makeRequest(['settings' => ['app_name' => 'CBT Baru']], [], false),
            new CodeIgniter\HTTP\Response(new Config\App()),
            service('logger')
        );
        $ctrl->update();

        $rows = [];
        foreach ($db->table('settings')->get()->getResultArray() as $r) {
            $rows[$r['key']] = $r['value'];
        }

        $expect($rows['app_name'] ?? null, 'CBT Baru', 'app_name updated');
        $expect($rows['anti_cheat_enabled'] ?? null, '0', 'rendered unchecked boolean updated to 0');
        foreach ([
            'allow_registration',
            'kiosk_siren_enabled',
            'kiosk_siren_max_volume',
            'kiosk_enforce_home_launcher',
            'kiosk_block_clipboard',
            'kiosk_overlay_guard_enabled',
            'kiosk_enforce_dnd',
        ] as $preservedKey) {
            $expect($rows[$preservedKey] ?? null, '1', "{$preservedKey} preserved");
        }
    });

    // -------------------------------------------------------------------------
    // 6. Fail-closed flushRedisAnswersToDb() & transactional ScoringEngine
    // -------------------------------------------------------------------------
    $run('flushRedisAnswersToDb failure blocks finish/autoSync/checkScore with HTTP 503 and preserves attempt status=1', static function () use ($db, $redisSpy, $spyCache, $uid, $tid, $aid, $lid, $makeRequest, $expect): void {
        App\Libraries\RedisClient::$spy = $redisSpy;
        $redisSpy->hashes = [
            "exam_answers:{$aid}" => [
                (string) $lid => json_encode(['selected_answers' => [5001]]),
            ],
        ];
        $redisSpy->throwOnFlush = true;
        $spyCache->store = [];

        $apiCtrl = new App\Controllers\Api\ExamApiController();
        $apiCtrl->initController($makeRequest(['test_id' => $tid, 'attempt_id' => $aid]), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));

        $rFinish = $apiCtrl->finish();
        $expect($rFinish->getStatusCode(), 503, 'ExamApiController::finish HTTP 503 on flush failure');
        $expect(json_decode($rFinish->getBody(), true)['state'] ?? null, 'sync_pending_retry', 'api finish state');

        $rSync = $apiCtrl->autoSync();
        $expect($rSync->getStatusCode(), 503, 'ExamApiController::autoSync HTTP 503 on flush failure');

        $rCheck = $apiCtrl->checkScore();
        $expect($rCheck->getStatusCode(), 503, 'ExamApiController::checkScore HTTP 503 on flush failure');

        $webCtrl = new App\Controllers\Student\ExamController();
        $webCtrl->initController($makeRequest(['attempt_id' => $aid]), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));

        $wFinish = $webCtrl->finish($tid);
        $expect($wFinish->getStatusCode(), 503, 'Student ExamController::finish AJAX HTTP 503 on flush failure');
        $expect(json_decode($wFinish->getBody(), true)['state'] ?? null, 'sync_pending_retry', 'web finish state');

        $wSync = $webCtrl->autoSync();
        $expect($wSync->getStatusCode(), 503, 'Student ExamController::autoSync HTTP 503 on flush failure');

        $wCheck = $webCtrl->checkCurrentScore();
        $expect($wCheck->getStatusCode(), 503, 'Student ExamController::checkCurrentScore HTTP 503 on flush failure');

        $row = $db->table('test_attempts')->where('id', $aid)->get()->getRow();
        $expect((int) $row->status, 1, 'attempt remains ACTIVE (1) after flush failures');
        $expect($row->score, null, 'attempt score remains NULL after flush failures');

        // Also verify RedisClient returning null fails closed
        $redisSpy->throwOnFlush = false;
        App\Libraries\RedisClient::$spy = null;
        $rFinishNull = $apiCtrl->finish();
        $expect($rFinishNull->getStatusCode(), 503, 'ExamApiController::finish HTTP 503 when RedisClient is null');
        App\Libraries\RedisClient::$spy = $redisSpy;
    });

    $run('ScoringEngine rolls back status=3 when scoring fails mid-transaction', static function () use ($db, $aid, $tid, $expect): void {
        // Simulate mid-scoring failure: test is soft-deleted right after optimistic lock or missing when TestModel reads it
        $db->table('tests')->where('id', $tid)->update(['deleted_at' => date('Y-m-d H:i:s')]);
        $scorer = new App\Libraries\ScoringEngine();
        $ok = $scorer->calculateAndSaveScore($aid);
        $expect($ok, false, 'ScoringEngine returns false on missing/soft-deleted test');

        $row = $db->table('test_attempts')->where('id', $aid)->get()->getRow();
        $expect((int) $row->status, 1, 'status rolled back to ACTIVE (1) instead of stuck at 3');
        $expect($row->finished_at, null, 'finished_at rolled back to NULL');

        $db->table('tests')->where('id', $tid)->update(['deleted_at' => null]);
    });

    $run('ExamApiController::finish flushes Redis answers, scores atomically, and clears Redis key', static function () use ($db, $redisSpy, $spyCache, $aid, $tid, $lid, $makeRequest, $expect): void {
        App\Libraries\RedisClient::$spy = $redisSpy;
        $redisSpy->throwOnFlush = false;
        $redisSpy->hashes = [
            "exam_answers:{$aid}" => [
                (string) $lid => json_encode(['selected_answers' => [5001]]),
            ],
        ];
        $spyCache->store = [];

        $apiCtrl = new App\Controllers\Api\ExamApiController();
        $apiCtrl->initController($makeRequest(['test_id' => $tid, 'attempt_id' => $aid]), new CodeIgniter\HTTP\Response(new Config\App()), service('logger'));

        $res = $apiCtrl->finish();
        $expect($res->getStatusCode(), 200, 'ExamApiController::finish HTTP 200 on success');
        $expect(json_decode($res->getBody(), true)['status'] ?? null, 'success', 'finish body status=success');

        $attempt = $db->table('test_attempts')->where('id', $aid)->get()->getRow();
        $expect((int) $attempt->status, 3, 'attempt status committed as COMPLETED (3)');
        $expect((float) $attempt->score, 100.0, 'Redis answer 5001 flushed before scoring yielding score 100');
        $expect($redisSpy->hashes["exam_answers:{$aid}"] ?? [], [], 'Redis answer hash cleared post-flush');
    });

    // -------------------------------------------------------------------------
    // 7. Static/contract checks on JS, Bundle views, and Kotlin files
    // -------------------------------------------------------------------------
    $run('Client JS, Bundle views, take.php, and Kotlin contracts align with Priority 1 states', static function () use ($assertTrue): void {
        $examApp = file_get_contents('/var/www/html/public/assets/exam-app.js');
        $assertTrue(is_string($examApp) && str_contains($examApp, "setExamClientPhase('active')"), 'exam-app.js sets active phase');
        $assertTrue(str_contains($examApp, 'hydrateAntiCheatConfig('), 'exam-app.js hydrates antiCheat config');
        $assertTrue(str_contains($examApp, "res.status !== 'success'"), 'exam-app.js checks res.status === success in finish');
        $assertTrue(preg_match('/function promptUnbanOrRedirect\([^)]*\)\s*\{[^}]*setExamActive\(false\)/s', $examApp) === 1, 'exam-app.js stops kiosk heartbeat inside promptUnbanOrRedirect');

        $bundleExam = file_get_contents('/var/www/html/app/Views/bundle/exam.php');
        $assertTrue(is_string($bundleExam) && str_contains($bundleExam, 'auto_submit_on_cheat'), 'bundle/exam.php propagates auto_submit_on_cheat');
        $assertTrue(str_contains($bundleExam, 'r.status === 401'), 'bundle/exam.php maps 401 init response to login redirect');

        $resultsPhp = file_get_contents('/var/www/html/app/Views/bundle/results.php');
        $reviewPhp  = file_get_contents('/var/www/html/app/Views/bundle/review.php');
        $assertTrue(is_string($resultsPhp) && str_contains($resultsPhp, 'setExamActive(false)'), 'bundle/results.php calls setExamActive(false)');
        $assertTrue(is_string($reviewPhp) && str_contains($reviewPhp, 'setExamActive(false)'), 'bundle/review.php calls setExamActive(false)');

        $takePhp = file_get_contents('/var/www/html/app/Views/student/exam/take.php');
        $assertTrue(is_string($takePhp) && str_contains($takePhp, "res.status !== 'success'"), 'take.php checks res.status === success in finish');
    });

    echo "Checks: {$checks}; failed scenarios: {$failures}\n";
    exit($failures > 0 ? 1 : 0);
}
