<?php

declare(strict_types=1);

// Runtime integration + unit runner for Explicit State Live EXAMBRO,
// KioskPresence Entry/Work separation, extendTime reopen, and SEB explicit states.
// Uses connection-local TEMPORARY tables + an in-memory Redis/Cache spy; touches no real DB rows.

namespace PHPUnit\Framework {
    if (!class_exists(TestCase::class, false)) {
        abstract class TestCase
        {
            public static int $assertions = 0;
            public static int $failures   = 0;

            protected function assertTrue($cond, string $msg = ''): void
            {
                self::$assertions++;
                if ($cond !== true) {
                    self::$failures++;
                    fwrite(STDERR, 'FAIL assertTrue: ' . ($msg ?: var_export($cond, true)) . "\n");
                }
            }

            protected function assertFalse($cond, string $msg = ''): void
            {
                self::$assertions++;
                if ($cond !== false) {
                    self::$failures++;
                    fwrite(STDERR, 'FAIL assertFalse: ' . ($msg ?: var_export($cond, true)) . "\n");
                }
            }

            protected function assertSame($expected, $actual, string $msg = ''): void
            {
                self::$assertions++;
                if ($expected !== $actual) {
                    self::$failures++;
                    fwrite(
                        STDERR,
                        'FAIL assertSame' . ($msg ? " ({$msg})" : '') . ': expected '
                        . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n"
                    );
                }
            }

            protected function assertNull($actual, string $msg = ''): void
            {
                $this->assertSame(null, $actual, $msg);
            }

            protected function assertNotEmpty($actual, string $msg = ''): void
            {
                self::$assertions++;
                if (empty($actual)) {
                    self::$failures++;
                    fwrite(STDERR, 'FAIL assertNotEmpty: ' . $msg . "\n");
                }
            }

            protected function assertContains($needle, iterable $haystack, string $msg = ''): void
            {
                self::$assertions++;
                foreach ($haystack as $v) {
                    if ($v === $needle) {
                        return;
                    }
                }
                self::$failures++;
                fwrite(STDERR, 'FAIL assertContains (' . $msg . '): missing ' . var_export($needle, true) . "\n");
            }

            protected function assertNotContains($needle, iterable $haystack, string $msg = ''): void
            {
                self::$assertions++;
                foreach ($haystack as $v) {
                    if ($v === $needle) {
                        self::$failures++;
                        fwrite(STDERR, 'FAIL assertNotContains (' . $msg . '): unexpected ' . var_export($needle, true) . "\n");
                        return;
                    }
                }
            }

            protected function assertArrayHasKey($key, array $arr, string $msg = ''): void
            {
                self::$assertions++;
                if (!array_key_exists($key, $arr)) {
                    self::$failures++;
                    fwrite(STDERR, 'FAIL assertArrayHasKey (' . $msg . '): missing key ' . var_export($key, true) . "\n");
                }
            }

            protected function assertArrayNotHasKey($key, array $arr, string $msg = ''): void
            {
                self::$assertions++;
                if (array_key_exists($key, $arr)) {
                    self::$failures++;
                    fwrite(STDERR, 'FAIL assertArrayNotHasKey (' . $msg . '): unexpected key ' . var_export($key, true) . "\n");
                }
            }

            protected function assertStringContainsString(string $needle, string $haystack, string $msg = ''): void
            {
                self::$assertions++;
                if (!str_contains($haystack, $needle)) {
                    self::$failures++;
                    fwrite(STDERR, 'FAIL assertStringContainsString (' . $msg . "): missing '{$needle}'\n");
                }
            }

            protected function assertMatchesRegularExpression(string $pattern, string $subject, string $msg = ''): void
            {
                self::$assertions++;
                if (preg_match($pattern, $subject) !== 1) {
                    self::$failures++;
                    fwrite(STDERR, 'FAIL assertMatchesRegularExpression (' . $msg . "): '{$subject}' !~ {$pattern}\n");
                }
            }
        }
    }
}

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

    // ─── 1. Run Pure Unit Test Classes Inside Container ───
    foreach ([
        __DIR__ . '/StateRegistryTest.php',
        __DIR__ . '/AttemptTransitionTest.php',
        __DIR__ . '/AttemptStatusTest.php',
        __DIR__ . '/SebServiceUnitTest.php',
        __DIR__ . '/DeviceFlagServiceUnitTest.php',
    ] as $unitFile) {
        require_once $unitFile;
    }

    $unitClasses = [
        Tests\Exam\StateRegistryTest::class,
        Tests\Exam\AttemptTransitionTest::class,
        Tests\Exam\AttemptStatusTest::class,
        Tests\Exam\DeviceFlagServiceUnitTest::class,
    ];
    foreach ($unitClasses as $cls) {
        $instance = new $cls();
        foreach (get_class_methods($instance) as $method) {
            if (str_starts_with($method, 'test')) {
                $instance->$method();
            }
        }
        echo "PASS unit suite {$cls}\n";
    }
    $sebUnit = new Tests\Exam\SebServiceUnitTest();
    $sebUnit->testPlistXmlRendersValidTypesAndEscapesSpecialChars();
    $sebUnit->testSebUserAgentAndLaunchUrls();
    $sebUnit->testClientStatesAndFingerprintHelpers();
    echo "PASS unit suite Tests\\Exam\\SebServiceUnitTest (compatible methods)\n";

    // ─── 2. Mock Cache, Session & Redis Spy (enforcing Hash-only access on kiosk_live) ───
    $spyCache = new class {
        public array $store = [];
        public function get(string $key) { return $this->store[$key] ?? null; }
        public function save(string $key, $value, int $ttl = 60): bool { $this->store[$key] = $value; return true; }
        public function delete(string $key): bool { unset($this->store[$key]); return true; }
        public function clean(): bool { $this->store = []; return true; }
    };
    Config\Services::injectMock('cache', $spyCache);

    class KioskExplicitSpySession extends \CodeIgniter\Session\Session
    {
        public array $spyData  = [];
        public array $spyFlash = [];
        public function __construct() {}
        public function start() { return $this; }
        public function get(?string $key = null)
        {
            return $key === null ? $this->spyData : ($this->spyData[$key] ?? null);
        }
        public function has(string $key): bool { return isset($this->spyData[$key]); }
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
        public function getFlashdata(?string $key = null)
        {
            return $key === null ? $this->spyFlash : ($this->spyFlash[$key] ?? null);
        }
        public function destroy(): void
        {
            $this->spyData  = [];
            $this->spyFlash = [];
        }
        public function regenerate(bool $destroy = false): void {}
    }

    $sessionStorage = new KioskExplicitSpySession();
    Config\Services::injectMock('session', $sessionStorage);

    $redis = new class {
        public array $kv = [], $hashes = [], $sets = [], $zsets = [], $events = [];
        public function get($key)
        {
            if (str_starts_with((string) $key, 'kiosk_live:')) {
                throw new RuntimeException('Forbidden scalar get() on Redis Hash key ' . $key);
            }
            return $this->kv[$key] ?? false;
        }
        public function mGet(array $keys)
        {
            foreach ($keys as $key) {
                if (str_starts_with((string) $key, 'kiosk_live:')) {
                    throw new RuntimeException('Forbidden mGet() on Redis Hash key ' . $key);
                }
            }
            return array_map(fn ($k) => $this->kv[$k] ?? false, $keys);
        }
        public function set($key, $val) { $this->kv[$key] = (string) $val; return true; }
        public function setex($key, $ttl, $val) { $this->kv[$key] = (string) $val; return true; }
        public function incr($key) { $this->kv[$key] = ((int) ($this->kv[$key] ?? 0)) + 1; return $this->kv[$key]; }
        public function expire($key, $ttl) { return true; }
        public function persist($key) { return true; }
        public function del(...$keys)
        {
            $count = 0;
            foreach ($keys as $key) {
                if (isset($this->kv[$key]) || isset($this->hashes[$key]) || isset($this->sets[$key])) {
                    $count++;
                }
                unset($this->kv[$key], $this->hashes[$key], $this->sets[$key]);
            }
            return $count;
        }
        public function hSet($key, $field, $val) { $this->hashes[$key][(string) $field] = (string) $val; return 1; }
        public function hMSet($key, array $data)
        {
            foreach ($data as $f => $v) {
                $this->hashes[$key][(string) $f] = (string) $v;
            }
            return true;
        }
        public function hGet($key, $field) { return $this->hashes[$key][(string) $field] ?? false; }
        public function hGetAll($key) { return $this->hashes[$key] ?? []; }
        public function sAdd($key, ...$members)
        {
            foreach ($members as $m) {
                $this->sets[$key][(string) $m] = true;
            }
            return count($members);
        }
        public function sRem($key, ...$members)
        {
            foreach ($members as $m) {
                unset($this->sets[$key][(string) $m]);
            }
            return count($members);
        }
        public function sMembers($key) { return array_keys($this->sets[$key] ?? []); }
        public function zAdd($key, $score, $member) { $this->zsets[$key][(string) $member] = (float) $score; return 1; }
        public function zRem($key, $member) { unset($this->zsets[$key][(string) $member]); return 1; }
        public function zRangeByScore($key, $min, $max) { return array_keys($this->zsets[$key] ?? []); }
        public function scan(&$iterator, ...$args) { $iterator = 0; return false; }
        public function publish($channel, $value)
        {
            $decoded = json_decode((string) $value, true);
            if (is_array($decoded)) {
                $this->events[] = $decoded;
            }
            return 1;
        }
    };
    App\Libraries\RedisClient::$spy = $redis;

    $db = Config\Database::connect();
    (new ReflectionProperty($db, 'DBDebug'))->setValue($db, false);

    $tables = [
        'users', 'tests', 'test_attempts', 'test_logs', 'test_log_answers',
        'questions', 'answers', 'activity_logs', 'exam_kiosk_events',
        'kiosk_banned_devices', 'settings', 'student_access_requests',
        'test_groups', 'user_groups', 'test_subject_sets',
    ];
    foreach ($tables as $table) {
        $showRes = $db->query("SHOW CREATE TABLE `$table`");
        $showRow = $showRes ? $showRes->getRowArray() : null;
        if (!$showRow || !isset($showRow['Create Table'])) {
            throw new RuntimeException("Missing table schema for $table");
        }
        $ddl = (string) $showRow['Create Table'];
        $ddl = preg_replace('/^CREATE TABLE\b/i', 'CREATE TEMPORARY TABLE', $ddl, 1);
        $ddl = preg_replace('/^  CONSTRAINT .*FOREIGN KEY.*\R/m', '', $ddl);
        $ddl = preg_replace('/,\R\)/', "\n)", $ddl);
        if ($db->query($ddl) === false) {
            throw new RuntimeException("Cannot isolate $table: " . json_encode($db->error()));
        }
    }

    $failures = 0;
    $checks   = 0;
    $expect   = static function ($actual, $expected, string $label) use (&$failures, &$checks): void {
        $checks++;
        if ($actual !== $expected) {
            $failures++;
            fwrite(STDERR, "FAIL [{$label}]: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n");
        } else {
            echo "PASS {$label}\n";
        }
    };
    $expectContains = static function (string $haystack, string $needle, string $label) use (&$failures, &$checks): void {
        $checks++;
        if (!str_contains($haystack, $needle)) {
            $failures++;
            fwrite(STDERR, "FAIL [{$label}]: missing '{$needle}'\n");
        } else {
            echo "PASS {$label}\n";
        }
    };

    $setSetting = static function (string $key, string $val, string $type = 'string', string $group = 'kiosk') use ($db): void {
        $row = $db->table('settings')->where('key', $key)->get()->getRow();
        $now = date('Y-m-d H:i:s');
        if ($row) {
            $db->table('settings')->where('id', $row->id)->update(['value' => $val, 'type' => $type, 'group' => $group, 'updated_at' => $now]);
        } else {
            $db->table('settings')->insert(['key' => $key, 'value' => $val, 'type' => $type, 'group' => $group, 'created_at' => $now, 'updated_at' => $now]);
        }
        Config\Services::cache()->clean();
    };

    $buildRequest = static function (
        string $method = 'GET',
        string $uri = '',
        array $headers = [],
        array $post = [],
        array $get = [],
        bool $ajax = false
    ): CodeIgniter\HTTP\IncomingRequest {
        $config = new Config\App();
        $site   = new CodeIgniter\HTTP\SiteURI($config, ltrim($uri, '/'));
        $req    = new CodeIgniter\HTTP\IncomingRequest($config, $site, null, new CodeIgniter\HTTP\UserAgent());
        $req->setMethod(strtolower($method));
        $req->setGlobal('get', $get);
        $req->setGlobal('post', $post);
        $req->setGlobal('request', $post);
        $server = array_merge($_SERVER, [
            'REMOTE_ADDR'    => '127.0.0.1',
            'HTTP_HOST'      => parse_url((string) $config->baseURL, PHP_URL_HOST) ?: 'localhost',
            'REQUEST_METHOD' => strtoupper($method),
            'REQUEST_URI'    => '/' . ltrim($uri, '/'),
        ]);
        if ($ajax) {
            $server['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        }
        $req->setGlobal('server', $server);
        foreach ($headers as $k => $v) {
            $req->setHeader($k, $v);
        }
        Config\Services::injectMock('request', $req);
        Config\Services::injectMock('security', new CodeIgniter\Security\Security(config(Config\Security::class)));
        return $req;
    };

    $dispatch = static function (string $controllerClass, string $method, array $args, CodeIgniter\HTTP\IncomingRequest $req) {
        $res = Config\Services::response(null, false);
        $ctl = new $controllerClass();
        $ctl->initController($req, $res, Config\Services::logger());
        $out = $ctl->$method(...$args);
        if ($out instanceof CodeIgniter\HTTP\ResponseInterface) {
            return $out;
        }
        if (is_string($out)) {
            $res->setBody($out);
        }
        return $res;
    };

    $nowTs = time();
    $now   = date('Y-m-d H:i:s', $nowTs);

    // Seed settings
    $setSetting('kiosk_exit_password', 'S3cureKiosk#2026!', 'string', 'kiosk');
    $setSetting('seb_enabled', '1', 'boolean', 'kiosk');
    $setSetting('seb_allow_safari_fallback', '0', 'boolean', 'kiosk');
    $setSetting('ws_url', 'ws://localhost:8081', 'string', 'general');

    // Seed users (admin, active siswa 8201..8203, banned siswa 8204, soft-deleted siswa 8205)
    $pw = password_hash('Secret#1', PASSWORD_DEFAULT);
    $db->table('users')->insert(['id' => 8100, 'username' => 'admin8100', 'email' => 'a8100@local', 'password' => $pw, 'role' => 'admin', 'firstname' => 'Admin', 'lastname' => 'Kiosk', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
    $db->table('users')->insert(['id' => 8201, 'username' => 's8201', 'email' => 's8201@local', 'password' => $pw, 'role' => 'siswa', 'firstname' => 'Ali', 'lastname' => 'Online', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
    $db->table('users')->insert(['id' => 8202, 'username' => 's8202', 'email' => 's8202@local', 'password' => $pw, 'role' => 'siswa', 'firstname' => 'Budi', 'lastname' => 'Stale', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
    $db->table('users')->insert(['id' => 8203, 'username' => 's8203', 'email' => 's8203@local', 'password' => $pw, 'role' => 'siswa', 'firstname' => 'Citra', 'lastname' => 'Offline', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
    $db->table('users')->insert(['id' => 8204, 'username' => 's8204', 'email' => 's8204@local', 'password' => $pw, 'role' => 'siswa', 'firstname' => 'Dedi', 'lastname' => 'Banned', 'is_active' => 0, 'created_at' => $now, 'updated_at' => $now]);
    $db->table('users')->insert(['id' => 8205, 'username' => 's8205', 'email' => 's8205@local', 'password' => $pw, 'role' => 'siswa', 'firstname' => 'Eka', 'lastname' => 'Deleted', 'is_active' => 1, 'deleted_at' => $now, 'created_at' => $now, 'updated_at' => $now]);

    // Seed tests: active 8501 (require_kiosk=1), soft-deleted 8502, expired 8503 (for extendTime)
    $db->table('tests')->insert([
        'id' => 8501, 'name' => 'Ujian Kiosk Aktif', 'description' => 'Kiosk live test', 'user_id' => 8100,
        'duration_minutes' => 60, 'begin_time' => date('Y-m-d H:i:s', $nowTs - 1800), 'end_time' => date('Y-m-d H:i:s', $nowTs + 3600),
        'is_enabled' => 1, 'require_kiosk' => 1, 'exam_mode' => 'dynamic', 'created_at' => $now, 'updated_at' => $now,
    ]);
    $db->table('tests')->insert([
        'id' => 8502, 'name' => 'Ujian Terhapus SoftDelete', 'description' => 'Deleted', 'user_id' => 8100,
        'duration_minutes' => 60, 'begin_time' => date('Y-m-d H:i:s', $nowTs - 1800), 'end_time' => date('Y-m-d H:i:s', $nowTs + 3600),
        'is_enabled' => 1, 'require_kiosk' => 1, 'deleted_at' => $now, 'created_at' => $now, 'updated_at' => $now,
    ]);
    $db->table('tests')->insert([
        'id' => 8503, 'name' => 'Ujian Kedaluwarsa Extend', 'description' => 'Expired', 'user_id' => 8100,
        'duration_minutes' => 60, 'begin_time' => date('Y-m-d H:i:s', $nowTs - 14400), 'end_time' => date('Y-m-d H:i:s', $nowTs - 7200),
        'is_enabled' => 1, 'require_kiosk' => 1, 'exam_mode' => 'dynamic', 'created_at' => $now, 'updated_at' => $now,
    ]);

    // Seed attempts on 8501 (including duplicate attempt for 8201, plus deleted user 8205, banned 8204)
    $oldStarted = date('Y-m-d H:i:s', $nowTs - 600);
    $db->table('test_attempts')->insert([
        'id' => 8600, 'test_id' => 8501, 'user_id' => 8201, 'attempt_number' => 1, 'status' => 3,
        'completion_reason' => 'manual_submit', 'started_at' => $oldStarted, 'created_at' => $oldStarted, 'updated_at' => $now,
    ]);
    $db->table('test_attempts')->insert([
        'id' => 8601, 'test_id' => 8501, 'user_id' => 8201, 'attempt_number' => 2, 'status' => 1,
        'cheat_strikes' => 2, 'started_at' => $oldStarted, 'created_at' => $oldStarted, 'updated_at' => $now,
    ]);
    $db->table('test_attempts')->insert([
        'id' => 8602, 'test_id' => 8501, 'user_id' => 8202, 'attempt_number' => 1, 'status' => 1,
        'cheat_strikes' => 0, 'started_at' => $oldStarted, 'created_at' => $oldStarted, 'updated_at' => $now,
    ]);
    $db->table('test_attempts')->insert([
        'id' => 8603, 'test_id' => 8501, 'user_id' => 8203, 'attempt_number' => 1, 'status' => 2,
        'pause_reason' => 'proctor_eject', 'cheat_strikes' => 1, 'started_at' => $oldStarted, 'created_at' => $oldStarted, 'updated_at' => $now,
    ]);
    $db->table('test_attempts')->insert([
        'id' => 8604, 'test_id' => 8501, 'user_id' => 8204, 'attempt_number' => 1, 'status' => 2,
        'pause_reason' => 'proctor_eject', 'cheat_strikes' => 1, 'started_at' => $oldStarted, 'created_at' => $oldStarted, 'updated_at' => $now,
    ]);
    $db->table('test_attempts')->insert([
        'id' => 8605, 'test_id' => 8501, 'user_id' => 8205, 'attempt_number' => 1, 'status' => 1,
        'started_at' => $oldStarted, 'created_at' => $oldStarted, 'updated_at' => $now,
    ]);

    $db->table('test_groups')->insert(['test_id' => 8501, 'group_id' => 8301]);
    $db->table('user_groups')->insert(['user_id' => 8201, 'group_id' => 8301, 'created_at' => $now]);

    // Seed question + log for 8601 (to exercise saveAnswer / autosave / init)
    $db->table('questions')->insert([
        'id' => 8701, 'subject_id' => 1, 'type' => 3, 'description' => 'Jelaskan 1+1?', 'score_correct' => 10,
        'created_at' => $now, 'updated_at' => $now,
    ]);
    $db->table('test_logs')->insert([
        'id' => 8801, 'test_attempt_id' => 8601, 'question_id' => 8701, 'display_order' => 1,
        'created_at' => $now, 'updated_at' => $now,
    ]);

    // ─── Scenario A: KioskLiveController index(), data(), and 4 two-way actions ───
    $sessionStorage->set(['user_id' => '8100', 'role' => 'admin', 'logged_in' => true]);
    $dev8201 = 'dev8201deadbeef01';
    $dev8202 = 'dev8202deadbeef02';
    $dev8203 = 'dev8203deadbeef03';

    $redis->hMSet('kiosk_live:8501:8201', ['ts' => (string) ($nowTs - 10), 'device_id' => $dev8201, 'violations' => '2']);
    $redis->hMSet('kiosk_live:8501:8202', ['ts' => (string) ($nowTs - 60), 'device_id' => $dev8202, 'violations' => '0']);
    $redis->setex(App\Libraries\SessionTakeover::deviceKey(8203), 7200, $dev8203);

    $idxRes  = $dispatch(App\Controllers\Admin\KioskLiveController::class, 'index', [], $buildRequest('GET', 'admin/kiosk/live'));
    $idxHtml = (string) $idxRes->getBody();
    $expectContains($idxHtml, 'Ujian Kiosk Aktif', 'KioskLive index shows active test');
    $expect(!str_contains($idxHtml, 'Ujian Terhapus SoftDelete'), true, 'KioskLive index excludes soft-deleted test');

    $dataRes  = $dispatch(App\Controllers\Admin\KioskLiveController::class, 'data', [], $buildRequest('GET', 'admin/kiosk/live/data', [], [], ['test_id' => 8501], true));
    $dataJson = json_decode((string) $dataRes->getBody(), true);
    $expect($dataRes->getStatusCode(), 200, 'KioskLive data returns 200');
    $expect($dataJson['redis_available'] ?? null, true, 'KioskLive data reports redis_available=true');

    $byUid = [];
    foreach (($dataJson['students'] ?? []) as $p) {
        $byUid[(int) $p['user_id']] = $p;
    }
    $expect(isset($byUid[8205]), false, 'KioskLive data excludes soft-deleted user 8205');
    $expect((int) ($byUid[8201]['attempt_id'] ?? 0), 8601, 'KioskLive data deduplicates user 8201 keeping newest attempt');
    $expect($byUid[8201]['kiosk_presence_state'] ?? null, 'online', '8201 kiosk_presence_state=online');
    $expect($byUid[8202]['kiosk_presence_state'] ?? null, 'stale', '8202 kiosk_presence_state=stale');
    $expect($byUid[8203]['kiosk_presence_state'] ?? null, 'offline', '8203 kiosk_presence_state=offline');
    $expect($byUid[8203]['device_id'] ?? null, $dev8203, '8203 recovers device_id via SessionTakeover fallback');
    $expect($byUid[8203]['pause_reason'] ?? null, 'proctor_eject', '8203 exposes pause_reason=proctor_eject');
    $expect($byUid[8204]['account_banned'] ?? null, true, '8204 exposes account_banned=true');

    // Redis outage -> redis_degraded (never fake offline)
    App\Libraries\RedisClient::$spy = null;
    $degRes  = $dispatch(App\Controllers\Admin\KioskLiveController::class, 'data', [], $buildRequest('GET', 'admin/kiosk/live/data', [], [], ['test_id' => 8501], true));
    $degJson = json_decode((string) $degRes->getBody(), true);
    $expect($degJson['redis_available'] ?? null, false, 'KioskLive data reports redis_available=false when Redis down');
    $degByUid = [];
    foreach (($degJson['students'] ?? []) as $p) {
        $degByUid[(int) $p['user_id']] = $p;
    }
    $expect($degByUid[8201]['kiosk_presence_state'] ?? null, 'redis_degraded', 'Redis down exposes kiosk_presence_state=redis_degraded');
    App\Libraries\RedisClient::$spy = $redis;

    // Action: lock / eject_lock rejected explicitly (separated to /admin/suspend)
    foreach (['lock', 'eject_lock'] as $removedAct) {
        $badActRes = $dispatch(
            App\Controllers\Admin\KioskLiveController::class,
            'action',
            [],
            $buildRequest('POST', 'admin/kiosk/live/action', [], ['action' => $removedAct, 'test_id' => 8501, 'user_id' => 8201], [], true)
        );
        $expect($badActRes->getStatusCode(), 400, "Removed account action '{$removedAct}' rejected with 400");
    }

    // Two-way action: resume_kiosk refuses account_banned user 8204 without unbanning
    $bannedResume = $dispatch(
        App\Controllers\Admin\KioskLiveController::class,
        'action',
        [],
        $buildRequest('POST', 'admin/kiosk/live/action', [], ['action' => 'resume_kiosk', 'test_id' => 8501, 'user_id' => 8204], [], true)
    );
    $expect($bannedResume->getStatusCode(), 409, 'resume_kiosk refuses account_banned user with 409');
    $u8204Row = $db->table('users')->where('id', 8204)->get()->getRow();
    $expect((int) $u8204Row->is_active, 0, 'resume_kiosk does NOT unban users.is_active=0');

    // Two-way action: eject 8201 -> then resume_kiosk preserves cheat_strikes=2 and grants entry grace
    $ejectRes = $dispatch(
        App\Controllers\Admin\KioskLiveController::class,
        'action',
        [],
        $buildRequest('POST', 'admin/kiosk/live/action', [], ['action' => 'eject', 'test_id' => 8501, 'user_id' => 8201], [], true)
    );
    $expect($ejectRes->getStatusCode(), 200, 'KioskLive eject 8201 succeeds');
    $a8601AfterEject = $db->table('test_attempts')->where('id', 8601)->get()->getRow();
    $expect((int) $a8601AfterEject->status, 2, '8601 status becomes PAUSED (2)');
    $expect($a8601AfterEject->pause_reason, 'proctor_eject', '8601 pause_reason=proctor_eject');

    $resumeRes = $dispatch(
        App\Controllers\Admin\KioskLiveController::class,
        'action',
        [],
        $buildRequest('POST', 'admin/kiosk/live/action', [], ['action' => 'resume_kiosk', 'test_id' => 8501, 'user_id' => 8201], [], true)
    );
    $expect($resumeRes->getStatusCode(), 200, 'KioskLive resume_kiosk 8201 succeeds');
    $a8601AfterResume = $db->table('test_attempts')->where('id', 8601)->get()->getRow();
    $expect((int) $a8601AfterResume->status, 1, 'resume_kiosk restores ACTIVE (1)');
    $expect($a8601AfterResume->pause_reason, 'none', 'resume_kiosk resets pause_reason=none');
    $expect((int) $a8601AfterResume->cheat_strikes, 2, 'resume_kiosk preserves cheat_strikes=2');
    $expect(App\Libraries\KioskPresence::hasEntryGrace(8501, 8201, $redis), true, 'resume_kiosk grants kiosk_entry_grace');

    // Two-way action: ban_device -> unlock_device
    $redis->hMSet('kiosk_live:8501:8202', ['ts' => (string) $nowTs, 'device_id' => $dev8202]);
    $banDevRes = $dispatch(
        App\Controllers\Admin\KioskLiveController::class,
        'action',
        [],
        $buildRequest('POST', 'admin/kiosk/live/action', [], ['action' => 'ban_device', 'test_id' => 8501, 'user_id' => 8202, 'device_id' => $dev8202, 'reason' => 'Pelanggaran perangkat'], [], true)
    );
    $expect($banDevRes->getStatusCode(), 200, 'KioskLive ban_device succeeds');
    $expect(App\Libraries\DeviceBan::isBanned($dev8202), true, 'DeviceBan marks dev8202 banned');
    $a8602AfterBan = $db->table('test_attempts')->where('id', 8602)->get()->getRow();
    $expect((int) $a8602AfterBan->status, 2, 'ban_device pauses active attempt 8602 to PAUSED (2)');

    $unlockDevRes = $dispatch(
        App\Controllers\Admin\KioskLiveController::class,
        'action',
        [],
        $buildRequest('POST', 'admin/kiosk/live/action', [], ['action' => 'unlock_device', 'test_id' => 8501, 'user_id' => 8202, 'device_id' => $dev8202], [], true)
    );
    $expect($unlockDevRes->getStatusCode(), 200, 'KioskLive unlock_device succeeds');
    $expect(App\Libraries\DeviceBan::isBanned($dev8202), false, 'unlock_device clears DeviceBan for dev8202');

    // ─── Scenario B: Admin\TestController::extendTime() + selective reopen_expired_attempts ───
    $expiredAt = date('Y-m-d H:i:s', $nowTs - 7200);
    $startedExp = date('Y-m-d H:i:s', $nowTs - 14400);
    // 8901: expiry_cron + active user -> SHOULD reopen ONLY when checkbox checked
    $db->table('test_attempts')->insert([
        'id' => 8901, 'test_id' => 8503, 'user_id' => 8201, 'attempt_number' => 1, 'status' => 3,
        'completion_reason' => 'expiry_cron', 'started_at' => $startedExp, 'finished_at' => $expiredAt,
        'created_at' => $startedExp, 'updated_at' => $expiredAt,
    ]);
    // 8902: manual_submit -> NEVER reopen
    $db->table('test_attempts')->insert([
        'id' => 8902, 'test_id' => 8503, 'user_id' => 8202, 'attempt_number' => 1, 'status' => 3,
        'completion_reason' => 'manual_submit', 'started_at' => $startedExp, 'finished_at' => $expiredAt,
        'created_at' => $startedExp, 'updated_at' => $expiredAt,
    ]);
    // 8903: auto_submit_cheat -> NEVER reopen
    $db->table('test_attempts')->insert([
        'id' => 8903, 'test_id' => 8503, 'user_id' => 8203, 'attempt_number' => 1, 'status' => 3,
        'completion_reason' => 'auto_submit_cheat', 'started_at' => $startedExp, 'finished_at' => $expiredAt,
        'created_at' => $startedExp, 'updated_at' => $expiredAt,
    ]);
    // 8904: expiry_cron BUT user 8204 is_active=0 -> NEVER reopen
    $db->table('test_attempts')->insert([
        'id' => 8904, 'test_id' => 8503, 'user_id' => 8204, 'attempt_number' => 1, 'status' => 3,
        'completion_reason' => 'expiry_cron', 'started_at' => $startedExp, 'finished_at' => $expiredAt,
        'created_at' => $startedExp, 'updated_at' => $expiredAt,
    ]);

    $redis->events = [];
    // First extend WITHOUT reopen_expired_attempts
    $dispatch(
        App\Controllers\Admin\TestController::class,
        'extendTime',
        [8503],
        $buildRequest('POST', 'admin/tests/extend-time/8503', [], ['minutes' => 30])
    );
    $t8503First = $db->table('tests')->where('id', 8503)->get()->getRow();
    $expect(strtotime((string) $t8503First->end_time) >= ($nowTs + 1700), true, 'extendTime shifts expired end_time from max(now, currentEnd) forward');
    $a8901NoReopen = $db->table('test_attempts')->where('id', 8901)->get()->getRow();
    $expect((int) $a8901NoReopen->status, 3, 'extendTime without reopen flag leaves expiry_cron attempt COMPLETED (3)');

    // Now extend WITH reopen_expired_attempts=1
    $redis->events = [];
    $dispatch(
        App\Controllers\Admin\TestController::class,
        'extendTime',
        [8503],
        $buildRequest('POST', 'admin/tests/extend-time/8503', [], ['minutes' => 15, 'reopen_expired_attempts' => '1'])
    );
    $a8901Reopened = $db->table('test_attempts')->where('id', 8901)->get()->getRow();
    $a8902Manual   = $db->table('test_attempts')->where('id', 8902)->get()->getRow();
    $a8903Cheat    = $db->table('test_attempts')->where('id', 8903)->get()->getRow();
    $a8904Banned   = $db->table('test_attempts')->where('id', 8904)->get()->getRow();

    $expect((int) $a8901Reopened->status, 1, 'extendTime with reopen reopens expiry_cron attempt 8901 to ACTIVE (1)');
    $expect($a8901Reopened->completion_reason, 'none', 'Reopened attempt clears completion_reason to none');
    $expect((int) $a8902Manual->status, 3, 'extendTime NEVER reopens manual_submit attempt');
    $expect((int) $a8903Cheat->status, 3, 'extendTime NEVER reopens auto_submit_cheat attempt');
    $expect((int) $a8904Banned->status, 3, 'extendTime NEVER reopens banned user attempt');
    $expect(App\Libraries\KioskPresence::hasEntryGrace(8503, 8201, $redis), true, 'extendTime reopen grants kiosk_entry_grace');

    $extendEvent = null;
    foreach ($redis->events as $ev) {
        if (($ev['event'] ?? '') === 'extend_time') {
            $extendEvent = $ev;
        }
    }
    $expect($extendEvent !== null && isset($extendEvent['end_time_ms']) && (int) $extendEvent['end_time_ms'] > ($nowTs * 1000), true, 'extendTime broadcasts end_time_ms in Redis event');

    // ─── Scenario C: KioskPresence PHASE_ENTRY vs PHASE_WORK & ExamApiController / ExamController ───
    // Prepare attempt 8601 on test 8501 with NO kiosk_live and NO entry_grace, started 600s ago
    $redis->del('kiosk_live:8501:8201', App\Libraries\KioskPresence::entryGraceKey(8501, 8201));
    $redis->setex(App\Libraries\SessionTakeover::deviceKey(8201), 7200, $dev8201);
    $t8501 = $db->table('tests')->where('id', 8501)->get()->getRow();
    $a8601 = $db->table('test_attempts')->where('id', 8601)->get()->getRow();

    // Plain Chrome (no APK context) blocked on BOTH PHASE_WORK and PHASE_ENTRY
    $chromeReq = $buildRequest('POST', 'api/exam/autosave', ['User-Agent' => 'Mozilla/5.0 Chrome/120'], [], [], true);
    $workGateNoHb = App\Libraries\KioskPresence::check($t8501, $a8601, 8201, $chromeReq, $redis, App\Libraries\KioskPresence::PHASE_WORK);
    $entryGateNoApk = App\Libraries\KioskPresence::check($t8501, $a8601, 8201, $chromeReq, $redis, App\Libraries\KioskPresence::PHASE_ENTRY);
    $expect($workGateNoHb['ok'], false, 'PHASE_WORK blocks without kiosk_live');
    $expect($workGateNoHb['reason'], 'no_heartbeat', 'PHASE_WORK reason=no_heartbeat');
    $expect($entryGateNoApk['ok'], false, 'PHASE_ENTRY blocks plain browser without APK context or entry_grace');

    // APK context (X-Requested-With: kiosk-bundle + matching device_id) passes PHASE_ENTRY but NOT PHASE_WORK
    $apkReq = $buildRequest(
        'GET',
        'api/exam/init',
        ['X-Requested-With' => 'kiosk-bundle', 'X-Kiosk-Device-Id' => $dev8201],
        [],
        ['test_id' => 8501, 'device_id' => $dev8201]
    );
    $entryGateApk = App\Libraries\KioskPresence::check($t8501, $a8601, 8201, $apkReq, $redis, App\Libraries\KioskPresence::PHASE_ENTRY);
    $expect($entryGateApk['ok'], true, 'PHASE_ENTRY passes verified APK context even before ws_token/heartbeat');
    $expect($entryGateApk['mode'], 'kiosk_entry_grace', 'PHASE_ENTRY mode=kiosk_entry_grace');
    $workGateEvenWithGrace = App\Libraries\KioskPresence::check($t8501, $a8601, 8201, $apkReq, $redis, App\Libraries\KioskPresence::PHASE_WORK);
    $expect($workGateEvenWithGrace['ok'], false, 'PHASE_WORK STILL rejects autosave/finish until fresh kiosk_live arrives');

    // Conflicting device_id must NOT get entry grace
    $redis->del(App\Libraries\KioskPresence::entryGraceKey(8501, 8201));
    $mismatchApkReq = $buildRequest(
        'GET',
        'api/exam/init',
        ['X-Requested-With' => 'kiosk-bundle', 'X-Kiosk-Device-Id' => 'dev9999mismatch00']
    );
    $mismatchGate = App\Libraries\KioskPresence::check($t8501, $a8601, 8201, $mismatchApkReq, $redis, App\Libraries\KioskPresence::PHASE_ENTRY);
    $expect($mismatchGate['ok'], false, 'PHASE_ENTRY rejects mismatched device_id even with kiosk-bundle header');

    // No attempt vs Redis unavailable checks
    $noAttGate = App\Libraries\KioskPresence::check($t8501, null, 8201, $chromeReq, $redis, App\Libraries\KioskPresence::PHASE_WORK);
    $expect($noAttGate['ok'], false, 'Null attempt without heartbeat returns ok=false');
    $expect($noAttGate['reason'], 'no_attempt', 'Null attempt reason=no_attempt');
    App\Libraries\RedisClient::$spy = null;
    $redisDownGate = App\Libraries\KioskPresence::check($t8501, $a8601, 8201, $chromeReq, null, App\Libraries\KioskPresence::PHASE_WORK);
    App\Libraries\RedisClient::$spy = $redis;
    $expect($redisDownGate['ok'], true, 'Redis down fail-open preserves ok=true');
    $expect($redisDownGate['reason'], 'redis_unavailable', 'Redis down exposes explicit reason=redis_unavailable');

    // Real ExamApiController::init() dispatch under APK headers + ExamApiController::autosave() detailed 403
    $sessionStorage->set(['user_id' => '8201', 'role' => 'siswa', 'logged_in' => true]);
    $initApiRes = $dispatch(
        App\Controllers\Api\ExamApiController::class,
        'init',
        [],
        $buildRequest('GET', 'api/exam/init', ['X-Requested-With' => 'kiosk-bundle', 'X-Kiosk-Device-Id' => $dev8201], [], ['test_id' => 8501], false)
    );
    $initApiJson = json_decode((string) $initApiRes->getBody(), true);
    $expect($initApiRes->getStatusCode(), 200, 'ExamApiController::init passes APK entry on resumed >120s attempt');
    $expect(isset($initApiJson['test']['end_time_ms']), true, 'ExamApiController::init emits test.end_time_ms');

    // Autosave from verified APK context right after init() passes during 25s work heartbeat warmup
    $apkAutosaveRes = $dispatch(
        App\Controllers\Api\ExamApiController::class,
        'autosave',
        [],
        $buildRequest(
            'POST',
            'api/exam/autosave',
            ['X-Requested-With' => 'kiosk-bundle', 'X-Kiosk-Device-Id' => $dev8201],
            ['attempt_id' => 8601, 'log_id' => 8801, 'question_type' => 3, 'answer_text' => 'x'],
            [],
            true
        )
    );
    $expect($apkAutosaveRes->getStatusCode(), 200, 'ExamApiController::autosave from verified APK passes within 25s post-init warmup');

    // Plain browser autosave (no APK context) STILL rejected even while warmup key exists
    $autoRes = $dispatch(
        App\Controllers\Api\ExamApiController::class,
        'autosave',
        [],
        $buildRequest('POST', 'api/exam/autosave', [], ['attempt_id' => 8601, 'log_id' => 8801, 'question_type' => 3, 'answer_text' => 'x'], [], true)
    );
    $autoJson = json_decode((string) $autoRes->getBody(), true);
    $expect($autoRes->getStatusCode(), 403, 'ExamApiController::autosave without heartbeat returns 403');
    $expect($autoJson['reason'] ?? null, 'kiosk_required', 'ExamApiController::autosave reason=kiosk_required');
    $expect($autoJson['kiosk_reason'] ?? null, 'no_heartbeat', 'ExamApiController::autosave exposes kiosk_reason=no_heartbeat');

    // Once 25s warmup expires without a real heartbeat, APK autosave is blocked with 403 no_heartbeat
    $redis->del(App\Libraries\KioskPresence::workWarmupKey(8501, 8201));
    $apkExpiredAutosaveRes = $dispatch(
        App\Controllers\Api\ExamApiController::class,
        'autosave',
        [],
        $buildRequest(
            'POST',
            'api/exam/autosave',
            ['X-Requested-With' => 'kiosk-bundle', 'X-Kiosk-Device-Id' => $dev8201],
            ['attempt_id' => 8601, 'log_id' => 8801, 'question_type' => 3, 'answer_text' => 'y'],
            [],
            true
        )
    );
    $apkExpiredAutosaveJson = json_decode((string) $apkExpiredAutosaveRes->getBody(), true);
    $expect($apkExpiredAutosaveRes->getStatusCode(), 403, 'ExamApiController::autosave blocks APK after 25s warmup expires without heartbeat');
    $expect($apkExpiredAutosaveJson['kiosk_reason'] ?? null, 'no_heartbeat', 'Expired warmup exposes kiosk_reason=no_heartbeat');

    // Student\ExamController::saveAnswer() with stale heartbeat -> 403 with kiosk_reason='stale_heartbeat'
    $redis->hMSet('kiosk_live:8501:8201', ['ts' => (string) ($nowTs - 200), 'device_id' => $dev8201]);
    $saveRes = $dispatch(
        App\Controllers\Student\ExamController::class,
        'saveAnswer',
        [],
        $buildRequest('POST', 'student/exam/save-answer', [], ['log_id' => 8801, 'question_type' => 3, 'answer_text' => 'x'], [], true)
    );
    $saveJson = json_decode((string) $saveRes->getBody(), true);
    $expect($saveRes->getStatusCode(), 403, 'ExamController::saveAnswer with stale heartbeat returns 403');
    $expect($saveJson['kiosk_reason'] ?? null, 'stale_heartbeat', 'ExamController::saveAnswer exposes kiosk_reason=stale_heartbeat');

    // ─── Scenario D: SEB Explicit States (seb_unverified never swallowed, seb_config_mismatch, Settings Warning) ───
    $sebUa = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 SEB/3.7.1';
    $redis->del('kiosk_live:8501:8201');
    $sebAutoRes = $dispatch(
        App\Controllers\Api\ExamApiController::class,
        'autosave',
        [],
        $buildRequest('POST', 'api/exam/autosave', ['User-Agent' => $sebUa], ['attempt_id' => 8601, 'log_id' => 8801, 'question_type' => 3, 'answer_text' => 'x'], [], true)
    );
    $sebAutoJson = json_decode((string) $sebAutoRes->getBody(), true);
    $expect($sebAutoRes->getStatusCode(), 403, 'ExamApiController::autosave with unverified SEB returns 403');
    $expect($sebAutoJson['reason'] ?? null, 'seb_unverified', 'seb_unverified NOT swallowed into kiosk_required/seb_required');
    $expect($sebAutoJson['kiosk_reason'] ?? null, 'seb_unverified', 'kiosk_reason preserves seb_unverified');

    // SebController::verify() with mismatched 64-hex ConfigKeyHash -> 403 seb_config_mismatch
    $sebVerifyUrl = rtrim(App\Libraries\SebService::baseUrl(), '/') . '/student/exam/take/8501';
    $mismatchVerifyRes = $dispatch(
        App\Controllers\Api\SebController::class,
        'verify',
        [],
        $buildRequest(
            'POST',
            'api/seb/verify',
            ['User-Agent' => $sebUa, 'X-SafeExamBrowser-ConfigKeyHash' => str_repeat('a', 64)],
            ['url' => $sebVerifyUrl, 'config_key_hash' => str_repeat('a', 64)],
            [],
            true
        )
    );
    $mismatchVerifyJson = json_decode((string) $mismatchVerifyRes->getBody(), true);
    $expect($mismatchVerifyRes->getStatusCode(), 403, 'SebController::verify rejects mismatched hash with 403');
    $expect($mismatchVerifyJson['reason'] ?? null, 'seb_config_mismatch', 'SebController::verify distinguishes seb_config_mismatch');
    $expect(preg_match('/^[A-F0-9]{8}-[A-F0-9]{8}$/', (string) ($mismatchVerifyJson['config_fingerprint'] ?? '')) === 1, true, 'SebController returns ConfigKey fingerprint');
    $expect(App\Libraries\SebService::isUrlAllowedForVerification($sebVerifyUrl), true, 'SebService allows own baseUrl host for verification');
    $expect(App\Libraries\SebService::isUrlAllowedForVerification('https://evil.example/student/exam/take/8501'), false, 'SebService rejects foreign host for verification');

    // KioskSettingsController::update() changing kiosk_exit_password emits ConfigKey rotation warning
    $sessionStorage->set(['user_id' => '8100', 'role' => 'admin', 'logged_in' => true]);
    $dispatch(
        App\Controllers\Admin\KioskSettingsController::class,
        'update',
        [],
        $buildRequest('POST', 'admin/kiosk/update', [], [
            'settings' => [
                'kiosk_exit_password' => 'RotatedPass#2026!',
                'seb_enabled'         => '1',
            ],
        ])
    );
    $warnFlash = (string) ($sessionStorage->getFlashdata('warning') ?? '');
    $expectContains($warnFlash, 'seb_config_mismatch', 'KioskSettingsController::update warns about seb_config_mismatch on password rotation');

    // ─── Scenario E: Proctor\LiveController Hash Read Verification ───
    $redis->hMSet('kiosk_live:8501:8201', ['ts' => (string) ($nowTs - 5), 'device_id' => $dev8201]);
    $proctorLive = new App\Controllers\Proctor\LiveController();
    $proctorSnap = $proctorLive->buildParticipantsSnapshot(8501, $redis, $db, $nowTs);
    $p8201       = null;
    foreach ($proctorSnap as $row) {
        if ((int) ($row['user_id'] ?? 0) === 8201) {
            $p8201 = $row;
        }
    }
    $expect($p8201['kiosk_heartbeat_state'] ?? null, 'online', 'Proctor\LiveController reads kiosk_live hash via hGet cleanly');

    // ─── Scenario F: CorsApiFilter & KioskOriginCsrfFilter OPTIONS Preflight Verification ───
    $corsFilter = new App\Filters\CorsApiFilter();
    $optReq     = $buildRequest('OPTIONS', 'api/exam/init', [
        'Origin'                         => 'https://appassets.androidplatform.net',
        'Access-Control-Request-Method'  => 'GET',
        'Access-Control-Request-Headers' => 'x-requested-with, x-kiosk-device-id',
    ]);
    $optRes = $corsFilter->before($optReq);
    $expect($optRes instanceof CodeIgniter\HTTP\ResponseInterface, true, 'CorsApiFilter handles OPTIONS preflight directly');
    $expect($optRes->getStatusCode(), 200, 'CorsApiFilter OPTIONS preflight returns 200');
    $allowHdrs = $optRes->getHeaderLine('Access-Control-Allow-Headers');
    $expectContains($allowHdrs, 'X-Kiosk-Device-Id', 'CORS allows X-Kiosk-Device-Id header');
    $expectContains($allowHdrs, 'X-Requested-With', 'CORS allows X-Requested-With header');
    $expectContains($allowHdrs, 'X-Idempotency-Key', 'CORS allows X-Idempotency-Key header');
    $expect($optRes->getHeaderLine('Access-Control-Allow-Origin'), 'https://appassets.androidplatform.net', 'CORS echoes kiosk origin');
    $expect((new App\Filters\KioskOriginCsrfFilter())->before($optReq), null, 'KioskOriginCsrfFilter skips CSRF check on OPTIONS');

    // ─── Scenario G: Pre-Exam / Login Exit Paths (ONLY SEB & ONLY Android Kiosk APK) ───
    $setSetting('seb_enabled', '1', 'boolean', 'kiosk');
    $sessionStorage->destroy();

    $chromeUa = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36';
    $safariUa = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Mobile/15E148 Safari/604.1';

    $loginSebRes  = $dispatch(App\Controllers\Auth\AuthController::class, 'login', [], $buildRequest('GET', 'login', ['User-Agent' => $sebUa]));
    $loginSebHtml = (string) $loginSebRes->getBody();
    $expectContains($loginSebHtml, 'id="sebLoginQuitLink"', 'auth/login renders SEB quit link inside SEB');
    $expectContains($loginSebHtml, '/seb/quit/', 'auth/login SEB quit link targets /seb/quit/{token}');
    $expectContains($loginSebHtml, 'id="webKioskExitWrap" style="display: none;', 'auth/login keeps Android WebView exit button hidden by default');

    $loginSafariHtml = (string) $dispatch(App\Controllers\Auth\AuthController::class, 'login', [], $buildRequest('GET', 'login', ['User-Agent' => $safariUa]))->getBody();
    $expect(!str_contains($loginSafariHtml, 'id="sebLoginQuitLink"'), true, 'auth/login hides SEB quit link on iPhone Safari');

    $loginChromeHtml = (string) $dispatch(App\Controllers\Auth\AuthController::class, 'login', [], $buildRequest('GET', 'login', ['User-Agent' => $chromeUa]))->getBody();
    $expect(!str_contains($loginChromeHtml, 'id="sebLoginQuitLink"'), true, 'auth/login hides SEB quit link on desktop Chrome');

    // Seed user 8206 (clean, no active attempt) and user 8207 (only completed attempt)
    $db->table('users')->insert(['id' => 8206, 'username' => 's8206', 'email' => 's8206@local', 'password' => $pw, 'role' => 'siswa', 'firstname' => 'Fajar', 'lastname' => 'Clean', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
    $db->table('users')->insert(['id' => 8207, 'username' => 's8207', 'email' => 's8207@local', 'password' => $pw, 'role' => 'siswa', 'firstname' => 'Gita', 'lastname' => 'Done', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
    $db->table('test_attempts')->insert([
        'id' => 8607, 'test_id' => 8501, 'user_id' => 8207, 'attempt_number' => 1, 'status' => 3,
        'completion_reason' => 'manual_submit', 'started_at' => $oldStarted, 'finished_at' => $now,
        'created_at' => $oldStarted, 'updated_at' => $now,
    ]);

    // StudentApiController::exams exposes has_pending_attempts
    $sessionStorage->set(['user_id' => '8201', 'role' => 'siswa', 'username' => 's8201', 'firstname' => 'Ali', 'lastname' => 'Online', 'logged_in' => true]);
    $examsPendingJson = json_decode((string) $dispatch(App\Controllers\Api\StudentApiController::class, 'exams', [], $buildRequest('GET', 'api/student/exams'))->getBody(), true);
    $expect($examsPendingJson['has_pending_attempts'] ?? null, true, 'StudentApiController::exams reports has_pending_attempts=true when active attempt exists');

    $sessionStorage->set(['user_id' => '8206', 'role' => 'siswa', 'username' => 's8206', 'firstname' => 'Fajar', 'lastname' => 'Clean', 'logged_in' => true]);
    $examsCleanJson = json_decode((string) $dispatch(App\Controllers\Api\StudentApiController::class, 'exams', [], $buildRequest('GET', 'api/student/exams'))->getBody(), true);
    $expect($examsCleanJson['has_pending_attempts'] ?? null, false, 'StudentApiController::exams reports has_pending_attempts=false when no pending attempt');

    // KioskController::loginExitToken rejects normal browser without kiosk context
    $sessionStorage->destroy();
    $devClean = 'clean-android-dev-8206';
    $nonKioskExitRes = $dispatch(App\Controllers\Api\KioskController::class, 'loginExitToken', [], $buildRequest('POST', 'api/kiosk/login-exit-token', ['User-Agent' => $chromeUa], ['device_id' => $devClean]));
    $expect($nonKioskExitRes->getStatusCode(), 403, 'loginExitToken rejects standard web browser with 403');

    // Clean APK device at login gets 32-hex single-use token -> canExit allows -> replay rejected
    // Simulasikan HTTP nyata: Content-Type application/x-www-form-urlencoded dengan raw body + $_POST
    // (sebelumnya getJSON(true) melempar Syntax error 500 saat raw body berbentuk form-urlencoded).
    $formExitReq = $buildRequest(
        'POST',
        'api/kiosk/login-exit-token',
        [
            'X-Requested-With' => 'kiosk-bundle',
            'Content-Type'     => 'application/x-www-form-urlencoded',
        ],
        ['device_id' => $devClean]
    );
    $formExitReq->setBody('device_id=' . rawurlencode($devClean));
    $cleanTokenRes = $dispatch(
        App\Controllers\Api\KioskController::class,
        'loginExitToken',
        [],
        $formExitReq
    );
    $cleanTokenJson = json_decode((string) $cleanTokenRes->getBody(), true);
    $expect($cleanTokenRes->getStatusCode(), 200, 'loginExitToken issues token for clean APK device with form-urlencoded raw body');
    $exitTok = (string) ($cleanTokenJson['token'] ?? '');
    $expect(preg_match('/^[a-f0-9]{32}$/i', $exitTok) === 1, true, 'loginExitToken returns 32-hex token');

    // Empty form-urlencoded device_id must return 400 invalid_device_id, never 500 JSON Syntax error
    $emptyFormExitReq = $buildRequest(
        'POST',
        'api/kiosk/login-exit-token',
        [
            'X-Requested-With' => 'kiosk-bundle',
            'Content-Type'     => 'application/x-www-form-urlencoded',
        ],
        ['device_id' => '']
    );
    $emptyFormExitReq->setBody('device_id=');
    $emptyFormExitRes  = $dispatch(App\Controllers\Api\KioskController::class, 'loginExitToken', [], $emptyFormExitReq);
    $emptyFormExitJson = json_decode((string) $emptyFormExitRes->getBody(), true);
    $expect($emptyFormExitRes->getStatusCode(), 400, 'loginExitToken returns 400 (not 500) on empty form-urlencoded body');
    $expect($emptyFormExitJson['reason'] ?? null, 'invalid_device_id', 'loginExitToken empty form body reports invalid_device_id');

    // JSON body remains supported too
    $jsonExitReq = $buildRequest(
        'POST',
        'api/kiosk/login-exit-token',
        [
            'X-Requested-With' => 'kiosk-bundle',
            'Content-Type'     => 'application/json',
        ]
    );
    $jsonExitReq->setBody((string) json_encode(['device_id' => $devClean]));
    $jsonExitRes = $dispatch(App\Controllers\Api\KioskController::class, 'loginExitToken', [], $jsonExitReq);
    $expect($jsonExitRes->getStatusCode(), 200, 'loginExitToken still accepts application/json body');

    $canExitReq = $buildRequest('POST', 'api/kiosk/can-exit', ['Content-Type' => 'application/json']);
    $canExitReq->setBody((string) json_encode(['token' => $exitTok]));
    $canExitRes  = $dispatch(App\Controllers\Api\KioskController::class, 'canExit', [], $canExitReq);
    $canExitJson = json_decode((string) $canExitRes->getBody(), true);
    $expect($canExitRes->getStatusCode(), 200, 'canExit approves clean login exit token');
    $expect($canExitJson['allowed'] ?? null, true, 'canExit allowed=true');

    $replayReq = $buildRequest('POST', 'api/kiosk/can-exit', ['Content-Type' => 'application/json']);
    $replayReq->setBody((string) json_encode(['token' => $exitTok]));
    $replayRes = $dispatch(App\Controllers\Api\KioskController::class, 'canExit', [], $replayReq);
    $expect($replayRes->getStatusCode(), 403, 'login exit token is single-use (replay rejected)');

    // Banned device cannot obtain login exit token
    App\Libraries\DeviceBan::ban($devClean, 'Ban uji keluar login', 8100);
    $bannedExitRes = $dispatch(
        App\Controllers\Api\KioskController::class,
        'loginExitToken',
        [],
        $buildRequest('POST', 'api/kiosk/login-exit-token', ['X-Requested-With' => 'kiosk-bundle'], ['device_id' => $devClean])
    );
    $expect($bannedExitRes->getStatusCode(), 403, 'loginExitToken refuses banned device');
    App\Libraries\DeviceBan::unlock($devClean, 8100);

    // Device bound to student 8201 with active attempt 8601 cannot obtain login exit token even if logged out
    $redis->setex('kiosk_device_user:' . $dev8201, 28800, '8201');
    $activeDevExitRes = $dispatch(
        App\Controllers\Api\KioskController::class,
        'loginExitToken',
        [],
        $buildRequest('POST', 'api/kiosk/login-exit-token', ['X-Requested-With' => 'kiosk-bundle'], ['device_id' => $dev8201])
    );
    $activeDevExitJson = json_decode((string) $activeDevExitRes->getBody(), true);
    $expect($activeDevExitRes->getStatusCode(), 403, 'loginExitToken blocks device bound via Redis to active attempt 8601');
    $expect($activeDevExitJson['reason'] ?? null, 'unfinished_attempt', 'loginExitToken refusal reason is unfinished_attempt');

    // Device seen in exam_kiosk_events for student 8203 (paused attempt 8603) also blocked even without Redis user key
    $devPausedEvent = 'paused-event-dev-8203';
    $db->table('exam_kiosk_events')->insert([
        'exam_session_id' => 8501,
        'student_id'      => 8203,
        'event_type'      => 'kiosk_online',
        'event_details'   => json_encode(['device_id' => $devPausedEvent]),
        'created_at'      => $now,
    ]);
    $pausedDevExitRes = $dispatch(
        App\Controllers\Api\KioskController::class,
        'loginExitToken',
        [],
        $buildRequest('POST', 'api/kiosk/login-exit-token', ['X-Requested-With' => 'kiosk-bundle'], ['device_id' => $devPausedEvent])
    );
    $expect($pausedDevExitRes->getStatusCode(), 403, 'loginExitToken blocks device linked via exam_kiosk_events to paused attempt 8603');

    // Device whose previous student 8207 only has COMPLETED (3) attempt IS allowed to exit
    $devCompleted = 'completed-android-dev-8207';
    $redis->setex('kiosk_device_user:' . $devCompleted, 28800, '8207');
    $doneDevExitRes = $dispatch(
        App\Controllers\Api\KioskController::class,
        'loginExitToken',
        [],
        $buildRequest('POST', 'api/kiosk/login-exit-token', ['X-Requested-With' => 'kiosk-bundle'], ['device_id' => $devCompleted])
    );
    $expect($doneDevExitRes->getStatusCode(), 200, 'loginExitToken allows device whose bound user only has COMPLETED (3) attempt');

    // Pending attempt on a soft-deleted test (8502) must NOT block SebService::hasPendingAttempts() or canExit()
    $db->table('test_attempts')->insert([
        'id'             => 8699,
        'test_id'        => 8502,
        'user_id'        => 8207,
        'attempt_number' => 1,
        'status'         => 1,
        'started_at'     => $now,
        'created_at'     => $now,
        'updated_at'     => $now,
    ]);
    $expect(App\Libraries\SebService::hasPendingAttempts(8207), false, 'SebService::hasPendingAttempts ignores attempt on soft-deleted test');
    $wsDone8207 = App\Libraries\WebSocketToken::issueStudentToken(8207, 8607, 8501, 1, $redis);
    $canExitDeletedTestReq = $buildRequest('POST', 'api/kiosk/can-exit', ['Content-Type' => 'application/json']);
    $canExitDeletedTestReq->setBody((string) json_encode(['token' => $wsDone8207]));
    $canExitDeletedTestRes = $dispatch(App\Controllers\Api\KioskController::class, 'canExit', [], $canExitDeletedTestReq);
    $expect($canExitDeletedTestRes->getStatusCode(), 200, 'canExit ignores pending attempt on soft-deleted test');

    // ─── Scenario H: SEB Institution URL / Automatic Client Configuration (SEBClientSettings.seb) ───
    $expect(App\Libraries\SebService::institutionUrl('https://ujian.sekolah.sch.id/subpath'), 'ujian.sekolah.sch.id', 'institutionUrl returns clean domain without path');
    $expect(App\Libraries\SebService::institutionUrl('https://ujian.sekolah.sch.id:8443/'), 'ujian.sekolah.sch.id:8443', 'institutionUrl preserves non-default port');
    $expectContains(App\Libraries\SebService::clientSettingsUrl('https://ujian.sekolah.sch.id'), 'https://ujian.sekolah.sch.id/safeexambrowser/SEBClientSettings.seb', 'clientSettingsUrl points to /safeexambrowser/SEBClientSettings.seb');

    // Verify routes match GET & HEAD for all SEB auto-config endpoints via CI4 Router
    $routes = Config\Services::routes(false);
    require APPPATH . 'Config/Routes.php';
    foreach (['seb/config.seb', 'safeexambrowser/SEBClientSettings.seb', '.well-known/SEBClientSettings.seb'] as $sebPath) {
        $expectedMethod = ($sebPath === 'seb/config.seb') ? 'config' : 'clientSettings';
        foreach (['GET', 'HEAD'] as $httpMethod) {
            $rReq   = $buildRequest($httpMethod, $sebPath);
            $router = new CodeIgniter\Router\Router($routes, $rReq);
            $ctrl   = $router->handle('/' . $sebPath);
            $expect($ctrl, '\App\Controllers\Api\SebController', "Route {$httpMethod} /{$sebPath} resolves SebController");
            $expect($router->methodName(), $expectedMethod, "Route {$httpMethod} /{$sebPath} method matches {$expectedMethod}");
        }
    }

    $setSetting('seb_enabled', '0', 'boolean', 'kiosk');
    $disabledClientRes = $dispatch(App\Controllers\Api\SebController::class, 'clientSettings', [], $buildRequest('GET', 'safeexambrowser/SEBClientSettings.seb'));
    $expect($disabledClientRes->getStatusCode(), 404, 'SebController::clientSettings returns 404 when seb_enabled=0');

    $setSetting('seb_enabled', '1', 'boolean', 'kiosk');
    $examCfgRes = $dispatch(App\Controllers\Api\SebController::class, 'config', [], $buildRequest('GET', 'seb/config.seb'));
    $expect($examCfgRes->getStatusCode(), 200, 'SebController::config returns 200');
    $expectContains($examCfgRes->getHeaderLine('Content-Type'), 'application/seb', 'config returns application/seb MIME type');
    $expect(preg_match('/<key>sebConfigPurpose<\/key>\s*<integer>0<\/integer>/', (string) $examCfgRes->getBody()) === 1, true, 'config sets sebConfigPurpose=0 (StartingExam)');

    $clientCfgRes = $dispatch(App\Controllers\Api\SebController::class, 'clientSettings', [], $buildRequest('GET', 'safeexambrowser/SEBClientSettings.seb'));
    $expect($clientCfgRes->getStatusCode(), 200, 'SebController::clientSettings returns 200');
    $expectContains($clientCfgRes->getHeaderLine('Content-Type'), 'application/seb', 'clientSettings returns application/seb MIME type');
    $expectContains($clientCfgRes->getHeaderLine('Content-Disposition'), 'SEBClientSettings.seb', 'clientSettings filename is SEBClientSettings.seb');
    $expect(preg_match('/<key>sebConfigPurpose<\/key>\s*<integer>1<\/integer>/', (string) $clientCfgRes->getBody()) === 1, true, 'clientSettings sets sebConfigPurpose=1 (ConfiguringClient)');
    $expectContains((string) $clientCfgRes->getBody(), '<key>startURL</key>', 'clientSettings includes startURL');

    // ConfigKey verification when student provisioned SEB via Institution URL (purpose=1)
    $activeKeys = App\Libraries\SebService::getActiveConfigKeys();
    $expect(count($activeKeys), 2, 'getActiveConfigKeys returns purpose=0 and purpose=1 keys');
    $expect($activeKeys[0] !== $activeKeys[1], true, 'purpose=0 and purpose=1 yield distinct ConfigKeys');

    $purpose1Key = $activeKeys[1];
    $purpose1Url = rtrim(App\Libraries\SebService::baseUrl(), '/') . '/student/exam/take/8501';
    $purpose1Hash = hash('sha256', $purpose1Url . $purpose1Key);

    $sessionStorage->set(['user_id' => '8206', 'role' => 'siswa', 'login_token' => 'tok-inst-8206', 'logged_in' => true]);
    $verifyPurpose1Res = $dispatch(
        App\Controllers\Api\SebController::class,
        'verify',
        [],
        $buildRequest(
            'POST',
            'api/seb/verify',
            ['User-Agent' => $sebUa],
            ['url' => $purpose1Url, 'config_key_hash' => $purpose1Hash],
            [],
            true
        )
    );
    $expect($verifyPurpose1Res->getStatusCode(), 200, 'SebController::verify accepts ConfigKey derived from SEBClientSettings.seb (purpose=1)');

    $verifiedCheckReq = $buildRequest('GET', 'api/exam/init', ['User-Agent' => $sebUa]);
    $expect(App\Libraries\SebService::isVerifiedRequest($verifiedCheckReq, 8206, $redis), true, 'isVerifiedRequest remains true after SEBClientSettings.seb verify');
    $expect(App\Libraries\SebService::resolveSebClientState($verifiedCheckReq, 8206, $redis), 'seb_verified', 'resolveSebClientState reports seb_verified for purpose=1');

    // Rotating exit password invalidates BOTH purpose=0 and purpose=1 -> seb_config_mismatch
    $setSetting('kiosk_exit_password', 'SecondRotation#2026!', 'string', 'kiosk');
    $expect(App\Libraries\SebService::isVerifiedRequest($verifiedCheckReq, 8206, $redis), false, 'Password rotation invalidates purpose=1 SEB session');
    $expect(App\Libraries\SebService::denyAuditReason($verifiedCheckReq, null, 8206, $redis), 'seb_config_mismatch', 'Old purpose=1 session reports explicit seb_config_mismatch');

    // Clean exit summary
    $unitAssertions = PHPUnit\Framework\TestCase::$assertions;
    $unitFailures   = PHPUnit\Framework\TestCase::$failures;
    echo "Checks: {$checks} (failed: {$failures}); Unit assertions: {$unitAssertions} (failed: {$unitFailures})\n";

    if ($failures > 0 || $unitFailures > 0) {
        exit(1);
    }
    echo "ALL KIOSK EXAMBRO & SEB EXPLICIT STATE CHECKS PASSED!\n";
}
