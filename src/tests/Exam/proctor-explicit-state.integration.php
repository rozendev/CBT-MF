<?php

declare(strict_types=1);

/**
 * Integration tests for @/proctor explicit states, multi-signal presence,
 * LOCKED (4) + explicit reason persistence/fallback, RolePolicy ('proctor'),
 * snapshot/eject/report APIs, and StateRegistry alignment.
 *
 * Strictly uses connection-local TEMPORARY tables and RedisClient::$spy so
 * live production tables and Redis keys are never mutated.
 */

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
    $source = realpath(__DIR__ . '/../..') ?: '/var/www/html';
    require $source . '/app/Config/Paths.php';
    $paths = new Config\Paths();
    require $paths->systemDirectory . '/Boot.php';
    CodeIgniter\Boot::bootConsole($paths);
    Config\Services::injectMock('cache', new CodeIgniter\Cache\Handlers\DummyHandler(new Config\Cache()));

    $sessionStorage = new class extends CodeIgniter\Session\Session {
        public bool $destroyed = false;
        public array $data = [];
        public function __construct() {}
        public function start() { return $this; }
        public function close() {}
        public function get(?string $key = null) {
            if ($key === null) return $this->data;
            return $this->data[$key] ?? null;
        }
        public function has(string $key): bool { return array_key_exists($key, $this->data) && $this->data[$key] !== null; }
        public function set($key, $val = null) {
            if (is_array($key)) {
                foreach ($key as $k => $v) $this->data[$k] = $v;
            } else {
                $this->data[(string) $key] = $val;
            }
        }
        public function remove($key) { foreach ((array) $key as $k) unset($this->data[$k]); }
        public function setFlashdata($data, $val = null) {}
        public function getFlashdata($key = null) { return null; }
        public function destroy() { $this->destroyed = true; $this->data = []; }
        public function regenerate(bool $destroy = false) {}
    };
    Config\Services::injectMock('session', $sessionStorage);

$redis = new class {
    public array $kv = [], $events = [], $sets = [], $zsets = [], $hashes = [];
    public function get($key) { return $this->kv[$key] ?? false; }
    public function mGet(array $keys) { return array_map(fn ($k) => $this->kv[$k] ?? false, $keys); }
    public function setex($key, $ttl, $value) { $this->kv[$key] = (string) $value; return true; }
    public function incr($key) { $this->kv[$key] = ((int) ($this->kv[$key] ?? 0)) + 1; return $this->kv[$key]; }
    public function expire($key, $ttl) { return true; }
    public function del(...$keys) {
        foreach ($keys as $key) {
            unset($this->kv[$key], $this->sets[$key], $this->hashes[$key]);
        }
        return count($keys);
    }
    public function sAdd($key, ...$members) {
        foreach ($members as $member) {
            $this->sets[$key][(string) $member] = true;
        }
        return count($members);
    }
    public function sMembers($key) { return array_keys($this->sets[$key] ?? []); }
    public function zAdd($key, $score, $member) { $this->zsets[$key][(string) $member] = (float) $score; return 1; }
    public function zRem($key, $member) { unset($this->zsets[$key][(string) $member]); return 1; }
    public function zRangeByScore($key, $min, $max) {
        $minScore = is_numeric($min) ? (float) $min : -INF;
        $maxScore = is_numeric($max) ? (float) $max : INF;
        $out = [];
        foreach ($this->zsets[$key] ?? [] as $m => $s) {
            if ($s >= $minScore && $s <= $maxScore) {
                $out[] = $m;
            }
        }
        return $out;
    }
    public function hSet($key, $field, $value) { $this->hashes[$key][(string) $field] = (string) $value; return 1; }
    public function hGet($key, $field) { return $this->hashes[$key][(string) $field] ?? false; }
    public function hGetAll($key) { return $this->hashes[$key] ?? []; }
    public function scan(&$iterator, ...$args) { $iterator = 0; return false; }
    public function publish($channel, $value) {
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

foreach (['users', 'tests', 'test_attempts', 'test_logs', 'test_log_answers', 'activity_logs', 'exam_kiosk_events', 'student_access_requests', 'settings', 'kiosk_banned_devices'] as $table) {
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
$expect = static function ($actual, $expected, string $label) use (&$failures): void {
    if ($actual !== $expected) {
        $failures++;
        fwrite(STDERR, "FAIL [{$label}]: expected " . var_export($expected, true) . ", got " . var_export($actual, true) . "\n");
    } else {
        echo "PASS {$label}\n";
    }
};

$expectContains = static function (string $haystack, string $needle, string $label) use (&$failures): void {
    if (!str_contains($haystack, $needle)) {
        $failures++;
        fwrite(STDERR, "FAIL [{$label}]: missing '{$needle}'\n");
    } else {
        echo "PASS {$label}\n";
    }
};

$expectNotContains = static function (string $haystack, string $needle, string $label) use (&$failures): void {
    if (str_contains($haystack, $needle)) {
        $failures++;
        fwrite(STDERR, "FAIL [{$label}]: unexpected '{$needle}'\n");
    } else {
        echo "PASS {$label}\n";
    }
};

$buildRequest = static function (string $method = 'GET', string $uri = '', array $post = [], array $get = [], bool $ajax = false): CodeIgniter\HTTP\IncomingRequest {
    $config = new Config\App();
    $site   = new CodeIgniter\HTTP\SiteURI($config, ltrim($uri, '/'));
    $req    = new CodeIgniter\HTTP\IncomingRequest($config, $site, null, new CodeIgniter\HTTP\UserAgent());
    $req->setMethod(strtolower($method));
    $req->setGlobal('get', $get);
    $req->setGlobal('post', $post);
    $req->setGlobal('request', $post);
    $req->setGlobal('server', array_merge($_SERVER, [
        'REMOTE_ADDR'    => '127.0.0.1',
        'HTTP_HOST'      => parse_url((string) $config->baseURL, PHP_URL_HOST) ?: 'localhost',
        'REQUEST_METHOD' => strtoupper($method),
    ]));
    if ($ajax) {
        $req->setHeader('X-Requested-With', 'XMLHttpRequest');
        $req->setHeader('Accept', 'application/json');
    }
    Config\Services::injectMock('request', $req);
    return $req;
};

Config\Services::injectMock('request', $buildRequest());

$dispatch = static function (string $controllerClass, string $method, array $args, CodeIgniter\HTTP\IncomingRequest $req) {
    $ctrl = new $controllerClass();
    $resp = new CodeIgniter\HTTP\Response(new Config\App());
    $ctrl->initController($req, $resp, service('logger'));
    return $ctrl->$method(...$args);
};

// Seed test fixture users, settings, tests
$nowTs = time();
$now   = date('Y-m-d H:i:s', $nowTs);
$db->table('settings')->insert(['key' => 'max_cheat_strikes', 'value' => '3', 'type' => 'integer', 'group' => 'security']);
$db->table('settings')->insert(['key' => 'anti_cheat_enabled', 'value' => '1', 'type' => 'boolean', 'group' => 'security']);

$pwHash = password_hash('Secret123!', PASSWORD_BCRYPT);
$db->table('users')->insert(['id' => 9101, 'username' => 'admin_test', 'email' => 'admin_test@local', 'password' => $pwHash, 'firstname' => 'Admin', 'lastname' => 'Utama', 'role' => 'admin', 'is_active' => 1, 'auth_version' => 1, 'cred_version' => 1, 'created_at' => $now, 'updated_at' => $now]);
$db->table('users')->insert(['id' => 9102, 'username' => 'guru_a', 'email' => 'guru_a@local', 'password' => $pwHash, 'firstname' => 'Guru', 'lastname' => 'Alpha', 'role' => 'guru', 'is_active' => 1, 'auth_version' => 1, 'cred_version' => 1, 'created_at' => $now, 'updated_at' => $now]);
$db->table('users')->insert(['id' => 9103, 'username' => 'guru_b', 'email' => 'guru_b@local', 'password' => $pwHash, 'firstname' => 'Guru', 'lastname' => 'Beta', 'role' => 'guru', 'is_active' => 1, 'auth_version' => 1, 'cred_version' => 1, 'created_at' => $now, 'updated_at' => $now]);
$db->table('users')->insert(['id' => 9104, 'username' => 'proctor_u', 'email' => 'proctor_u@local', 'password' => $pwHash, 'firstname' => 'Pengawas', 'lastname' => 'Ruang', 'role' => 'proctor', 'is_active' => 1, 'auth_version' => 1, 'cred_version' => 1, 'created_at' => $now, 'updated_at' => $now]);

foreach ([9201 => 'siswa_ws', 9202 => 'siswa_kiosk', 9203 => 'siswa_http', 9204 => 'siswa_offline', 9205 => 'siswa_ban'] as $uid => $uname) {
    $db->table('users')->insert([
        'id' => $uid, 'username' => $uname, 'email' => "{$uname}@local", 'password' => $pwHash,
        'firstname' => 'Peserta', 'lastname' => strtoupper($uname), 'role' => 'siswa', 'is_active' => 1,
        'auth_version' => 1, 'cred_version' => 1,
        'last_active_at' => ($uid === 9203 ? date('Y-m-d H:i:s', $nowTs - 60) : date('Y-m-d H:i:s', $nowTs - 3600)),
        'created_at' => $now, 'updated_at' => $now,
    ]);
}
$db->table('users')->insert([
    'id' => 9206, 'username' => 'siswa_deleted', 'email' => 'deleted@local', 'password' => $pwHash,
    'firstname' => 'Deleted', 'lastname' => 'User', 'role' => 'siswa', 'is_active' => 1,
    'deleted_at' => $now, 'created_at' => $now, 'updated_at' => $now,
]);

// Tests with explicit schedule states (running vs scheduled) owned by guru_a and guru_b
$db->table('tests')->insert(['id' => 9501, 'name' => 'Ujian Running A', 'description' => 'Desc A', 'user_id' => 9102, 'duration_minutes' => 60, 'begin_time' => date('Y-m-d H:i:s', $nowTs - 600), 'end_time' => date('Y-m-d H:i:s', $nowTs + 3600), 'is_enabled' => 1, 'is_repeatable' => 0, 'created_at' => $now, 'updated_at' => $now]);
$db->table('tests')->insert(['id' => 9502, 'name' => 'Ujian Terjadwal B', 'description' => 'Desc B', 'user_id' => 9103, 'duration_minutes' => 60, 'begin_time' => date('Y-m-d H:i:s', $nowTs + 3600), 'end_time' => date('Y-m-d H:i:s', $nowTs + 7200), 'is_enabled' => 1, 'is_repeatable' => 0, 'created_at' => $now, 'updated_at' => $now]);

// 1) Drop pause_reason/completion_reason on TEMPORARY TABLE to verify pre-migration fallback cleanly
App\Libraries\AttemptReasonSchema::reset();
if (App\Libraries\AttemptReasonSchema::hasColumns($db)) {
    $db->query('ALTER TABLE test_attempts DROP COLUMN pause_reason, DROP COLUMN completion_reason');
    App\Libraries\AttemptReasonSchema::reset();
}
$expect(App\Libraries\AttemptReasonSchema::hasColumns($db), false, 'AttemptReasonSchema detects pre-migration schema cleanly');

// Seed attempts across all presence signals + deleted + duplicate attempt for 9201 (older attempt 9600 completed, newer 9601 active)
$db->table('test_attempts')->insert(['id' => 9600, 'test_id' => 9501, 'user_id' => 9201, 'attempt_number' => 1, 'status' => 3, 'cheat_strikes' => 0, 'started_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
$db->table('test_attempts')->insert(['id' => 9601, 'test_id' => 9501, 'user_id' => 9201, 'attempt_number' => 2, 'status' => 1, 'cheat_strikes' => 1, 'started_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
$db->table('test_attempts')->insert(['id' => 9602, 'test_id' => 9501, 'user_id' => 9202, 'attempt_number' => 1, 'status' => 1, 'cheat_strikes' => 0, 'started_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
$db->table('test_attempts')->insert(['id' => 9603, 'test_id' => 9501, 'user_id' => 9203, 'attempt_number' => 1, 'status' => 1, 'cheat_strikes' => 0, 'started_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
$db->table('test_attempts')->insert(['id' => 9604, 'test_id' => 9501, 'user_id' => 9204, 'attempt_number' => 1, 'status' => 3, 'cheat_strikes' => 2, 'started_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
$db->table('test_attempts')->insert(['id' => 9605, 'test_id' => 9501, 'user_id' => 9205, 'attempt_number' => 1, 'status' => 4, 'cheat_strikes' => 3, 'started_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
$db->table('test_attempts')->insert(['id' => 9606, 'test_id' => 9501, 'user_id' => 9206, 'attempt_number' => 1, 'status' => 1, 'cheat_strikes' => 0, 'started_at' => $now, 'created_at' => $now, 'updated_at' => $now]);

// Hydrate multi-signal Redis state
$redis->hSet(App\Libraries\WebSocketServerHandler::wsPresenceKey(9501), '9201', (string) ($nowTs - 10));
$redis->hSet('kiosk_live:9501:9202', 'ts', (string) ($nowTs - 12)); // kiosk online (<=30s)
$redis->hSet('kiosk_live:9501:9204', 'ts', (string) ($nowTs - 200)); // kiosk expired (>90s)
$redis->zAdd('active_sessions', $nowTs - 20, '9203');

$liveCtrl = new App\Controllers\Proctor\LiveController();
$snap     = $liveCtrl->buildParticipantsSnapshot(9501, $redis, $db, $nowTs);
$byUser   = [];
foreach ($snap as $row) {
    $byUser[(int) $row['user_id']] = $row;
}

$expect(isset($byUser[9206]), false, 'buildParticipantsSnapshot excludes deleted user 9206');
$expect($byUser[9201]['attempt_id'] ?? null, 9601, 'buildParticipantsSnapshot deduplicates per user keeping latest attempt');
$expect($byUser[9201]['presence_state'] ?? null, 'live_ws', '9201 has presence_state live_ws');
$expect($byUser[9202]['presence_state'] ?? null, 'kiosk_only', '9202 has presence_state kiosk_only');
$expect($byUser[9202]['kiosk_heartbeat_state'] ?? null, 'online', '9202 kiosk_heartbeat_state online');
$expect($byUser[9203]['presence_state'] ?? null, 'http_recent', '9203 has presence_state http_recent');
$expect($byUser[9204]['presence_state'] ?? null, 'offline', '9204 expired kiosk resolves to offline');
$expect($byUser[9205]['status'] ?? null, 4, '9205 status LOCKED=4 preserved');
$expect($byUser[9205]['pause_reason'] ?? null, 'cheat_ban', 'pre-migration 9205 infers pause_reason cheat_ban');

// Degraded Redis presence when $redis = null
$snapDegraded = $liveCtrl->buildParticipantsSnapshot(9501, null, $db, $nowTs);
$expect($snapDegraded[0]['presence_state'] ?? null, 'unknown_degraded', 'Redis down returns unknown_degraded instead of false offline');

// 2) Post-migration schema check on TEMPORARY table
$db->query("ALTER TABLE test_attempts ADD COLUMN pause_reason VARCHAR(32) NOT NULL DEFAULT 'none', ADD COLUMN completion_reason VARCHAR(32) NOT NULL DEFAULT 'none'");
App\Libraries\AttemptReasonSchema::reset();
$expect(App\Libraries\AttemptReasonSchema::hasColumns($db), true, 'AttemptReasonSchema detects new reason columns after reset');

// Test StudentApiController::results excludes LOCKED (4)
$sessionStorage->set(['user_id' => 9205, 'role' => 'siswa', 'logged_in' => true]);
$stuApiRes = $dispatch(App\Controllers\Api\StudentApiController::class, 'results', [], $buildRequest('GET', 'api/student/results', [], [], true));
$stuApiJson = json_decode($stuApiRes->getBody(), true);
$expect($stuApiJson['results'] ?? null, [], 'StudentApiController::results excludes LOCKED(4) attempts');

// Test DashboardController for proctor vs guru
$sessionStorage->set(['user_id' => 9104, 'username' => 'proctor_u', 'role' => 'proctor', 'logged_in' => true]);
$proctorDashHtml = $dispatch(App\Controllers\Proctor\DashboardController::class, 'index', [], $buildRequest('GET', 'proctor'));
$expectContains($proctorDashHtml, 'Ujian Running A', 'proctor sees all enabled tests (9501)');
$expectContains($proctorDashHtml, 'Ujian Terjadwal B', 'proctor sees all enabled tests (9502)');
$expectContains($proctorDashHtml, 'data-schedule-state="running"', 'dashboard renders running schedule_state');
$expectContains($proctorDashHtml, 'data-schedule-state="scheduled"', 'dashboard renders scheduled schedule_state');
$expectNotContains($proctorDashHtml, 'Panel Admin', 'proctor layout hides Panel Admin link');
$expectNotContains($proctorDashHtml, 'CbtAccessRequestNotifier', 'proctor layout skips _access_request_notifier');
$expectContains($proctorDashHtml, 'id="proctor-logout-form"', 'proctor layout uses POST logout form');

$sessionStorage->set(['user_id' => 9102, 'username' => 'guru_a', 'role' => 'guru', 'logged_in' => true]);
$guruDashHtml = $dispatch(App\Controllers\Proctor\DashboardController::class, 'index', [], $buildRequest('GET', 'proctor'));
$expectContains($guruDashHtml, 'Ujian Running A', 'guru_a sees own test');
$expectNotContains($guruDashHtml, 'Ujian Terjadwal B', 'guru_a does not see guru_b test');

// RoleFilter & MultiLoginFilter checks for 'proctor'
$sessionStorage->set(['user_id' => 9104, 'username' => 'proctor_u', 'role' => 'proctor', 'logged_in' => true, 'login_token' => 'any']);
$roleFilter = new App\Filters\RoleFilter();
$mlFilter   = new App\Filters\MultiLoginFilter();
$expect($mlFilter->before($buildRequest('GET', 'proctor')), null, 'MultiLoginFilter exempts proctor role');
$denyAdminRes = $roleFilter->before($buildRequest('GET', 'admin/dashboard', [], [], true), ['admin', 'guru']);
$expect($denyAdminRes instanceof CodeIgniter\HTTP\ResponseInterface ? $denyAdminRes->getStatusCode() : 200, 403, 'RoleFilter denies proctor access to admin route with 403 JSON');
$allowProctorRes = $roleFilter->before($buildRequest('GET', 'proctor'), ['guru', 'admin', 'proctor']);
$expect($allowProctorRes, null, 'RoleFilter allows proctor access to /proctor route');

// Test LiveController::monitor & snapshot with and without Redis
$proctorViewHtml = $dispatch(App\Controllers\Proctor\LiveController::class, 'monitor', [9501], $buildRequest('GET', 'proctor/live/9501'));
$expectContains($proctorViewHtml, 'Lapor Admin', 'proctor role sees Lapor Admin action');
$expectNotContains($proctorViewHtml, 'Suspend Menu', 'proctor role does not see Suspend Menu link');
$expectNotContains($proctorViewHtml, 'bi-door-open-fill', 'proctor role does not see quick Eject button');

App\Libraries\RedisClient::$spy = null;
$degradedViewHtml = $dispatch(App\Controllers\Proctor\LiveController::class, 'monitor', [9501], $buildRequest('GET', 'proctor/live/9501'));
$expectContains($degradedViewHtml, "'down' !== 'down'", 'Live view boots cleanly even when Redis is null');

$snapNoRedisRes = $dispatch(App\Controllers\Proctor\LiveController::class, 'snapshot', [9501], $buildRequest('GET', 'proctor/live/9501/snapshot', [], ['refresh_token' => '1'], true));
$snapNoRedisBody = json_decode($snapNoRedisRes->getBody(), true);
$expect($snapNoRedisBody['redis_available'] ?? null, false, 'snapshot reports redis_available=false cleanly');
$expect(array_key_exists('proctor_token', $snapNoRedisBody) && $snapNoRedisBody['proctor_token'] === null, true, 'snapshot returns null proctor_token when Redis down');

App\Libraries\RedisClient::$spy = $redis;
$snapWithRedisRes = $dispatch(App\Controllers\Proctor\LiveController::class, 'snapshot', [9501], $buildRequest('GET', 'proctor/live/9501/snapshot', [], ['refresh_token' => '1'], true));
$snapWithRedisBody = json_decode($snapWithRedisRes->getBody(), true);
$expect($snapWithRedisBody['redis_available'] ?? null, true, 'snapshot reports redis_available=true with Redis');
$expect(is_string($snapWithRedisBody['proctor_token'] ?? null) && strlen((string) $snapWithRedisBody['proctor_token']) === 32, true, 'snapshot refresh_token=1 issues 32-hex proctor_token');
$expect($snapWithRedisBody['max_strikes'] ?? null, 3, 'snapshot exposes configured max_strikes');

// Admin Quick Eject RBAC + transition checks
$redis->events = [];
$proctorEjectDeny = $dispatch(App\Controllers\Proctor\LiveController::class, 'ejectStudent', [], $buildRequest('POST', 'proctor/live/eject-student', ['test_id' => 9501, 'user_id' => 9201, 'reason' => 'Should fail'], [], true));
$expect($proctorEjectDeny->getStatusCode(), 403, 'proctor cannot call ejectStudent (403)');

$sessionStorage->set(['user_id' => 9101, 'username' => 'admin_test', 'role' => 'admin', 'logged_in' => true]);
$adminViewHtml = $dispatch(App\Controllers\Proctor\LiveController::class, 'monitor', [9501], $buildRequest('GET', 'proctor/live/9501'));
$expectContains($adminViewHtml, 'Eject', 'admin sees quick Eject button in Live Proctor');
$expectContains($adminViewHtml, 'Suspend Menu', 'admin sees Suspend Menu link in Live Proctor');

$ejectLockedConflict = $dispatch(App\Controllers\Proctor\LiveController::class, 'ejectStudent', [], $buildRequest('POST', 'proctor/live/eject-student', ['test_id' => 9501, 'user_id' => 9205], [], true));
$expect($ejectLockedConflict->getStatusCode(), 409, 'ejectStudent rejects already LOCKED(4) attempt with 409');

$ejectOk = $dispatch(App\Controllers\Proctor\LiveController::class, 'ejectStudent', [], $buildRequest('POST', 'proctor/live/eject-student', ['test_id' => 9501, 'user_id' => 9201, 'reason' => 'Tab switch manual'], [], true));
$expect($ejectOk->getStatusCode(), 200, 'admin ejectStudent returns 200');
$ejectedRow = $db->query('SELECT status, pause_reason FROM test_attempts WHERE id = 9601')->getRowArray();
$expect(['status' => (int) $ejectedRow['status'], 'pause_reason' => $ejectedRow['pause_reason']], ['status' => 2, 'pause_reason' => 'proctor_eject'], 'ejectStudent sets status=2 and pause_reason=proctor_eject');

// Verify AttemptTransition release unlocks LOCKED (4) and resets pause_reason='none'
$redis->events = [];
$rel = App\Libraries\AttemptTransition::resetStrikesForAttempt($db, new App\Models\TestAttemptModel(), 9605, 9101);
$expect($rel['ok'], true, 'AttemptTransition::resetStrikesForAttempt unlocks LOCKED(4)');
$releasedRow = $db->query('SELECT status, pause_reason, cheat_strikes FROM test_attempts WHERE id = 9605')->getRowArray();
$expect(['status' => (int) $releasedRow['status'], 'pause_reason' => $releasedRow['pause_reason'], 'cheat_strikes' => (int) $releasedRow['cheat_strikes']], ['status' => 1, 'pause_reason' => 'none', 'cheat_strikes' => 0], 'Released LOCKED(4) attempt returns to status=1 pause_reason=none');

// Proctor report + after_id cursor in NotificationController
$sessionStorage->set(['user_id' => 9104, 'username' => 'proctor_u', 'role' => 'proctor', 'logged_in' => true]);
$rep1Res = $dispatch(App\Controllers\Proctor\LiveController::class, 'reportStudent', [], $buildRequest('POST', 'proctor/live/report-student', ['test_id' => 9501, 'user_id' => 9202, 'student_username' => 'spoofed_attacker', 'action' => 'ban', 'reason' => 'Laporan 1'], [], true));
$expect($rep1Res->getStatusCode(), 200, 'proctor reportStudent succeeds');
$rep1Body = json_decode($rep1Res->getBody(), true);
$rep1Id   = (int) ($rep1Body['report_id'] ?? 0);
$expect($rep1Id > 0, true, 'reportStudent returns persisted numeric report_id');

$rep2Res  = $dispatch(App\Controllers\Proctor\LiveController::class, 'reportStudent', [], $buildRequest('POST', 'proctor/live/report-student', ['test_id' => 9501, 'user_id' => 9203, 'action' => 'reset', 'reason' => 'Laporan 2'], [], true));
$rep2Body = json_decode($rep2Res->getBody(), true);
$rep2Id   = (int) ($rep2Body['report_id'] ?? 0);

// Proctor calling admin NotificationController::proctorReports must be rejected 403
$proctorNotifDeny = $dispatch(App\Controllers\Admin\NotificationController::class, 'proctorReports', [], $buildRequest('GET', 'admin/notifications/proctor-reports', [], [], true));
$expect($proctorNotifDeny->getStatusCode(), 403, 'proctor role cannot poll NotificationController::proctorReports (403)');

// Admin polls with after_id=$rep1Id -> gets ONLY $rep2Id and student_username is DB username (not spoofed)
$sessionStorage->set(['user_id' => 9101, 'username' => 'admin_test', 'role' => 'admin', 'logged_in' => true]);
$adminPollRes  = $dispatch(App\Controllers\Admin\NotificationController::class, 'proctorReports', [], $buildRequest('GET', 'admin/notifications/proctor-reports', [], ['after_id' => (string) $rep1Id], true));
$adminPollBody = json_decode($adminPollRes->getBody(), true);
$expect(count($adminPollBody['reports'] ?? []), 1, 'NotificationController::proctorReports after_id cursor returns only newer report');
$expect((int) ($adminPollBody['reports'][0]['id'] ?? 0), $rep2Id, 'Returned report id matches rep2Id');
$expect((int) ($adminPollBody['last_report_id'] ?? 0), $rep2Id, 'last_report_id tracks latest seen id');
$expect($adminPollBody['reports'][0]['student_username'] ?? null, 'siswa_http', 'report preserves DB username rather than spoofed input');

// Theme Customizer + UI Consistency on Proctor Dashboard & Live Monitor
$customSettings = [
    ['key' => 'app_name',        'value' => 'Ujian Madrasah Custom',         'type' => 'string',  'group' => 'general'],
    ['key' => 'app_description', 'value' => 'Portal CBT Terpadu',            'type' => 'string',  'group' => 'general'],
    ['key' => 'site_author',     'value' => 'MIN 1 Pringsewu',               'type' => 'string',  'group' => 'general'],
    ['key' => 'app_logo',        'value' => 'uploads/custom-logo.png',       'type' => 'string',  'group' => 'logo'],
    ['key' => 'app_favicon',     'value' => 'uploads/custom-favicon.png',    'type' => 'string',  'group' => 'logo'],
    ['key' => 'primary_color',   'value' => '#009912',                       'type' => 'string',  'group' => 'logo'],
    ['key' => 'secondary_color', 'value' => '#f4f6f9',                       'type' => 'string',  'group' => 'logo'],
    ['key' => 'text_color',      'value' => '#212529',                       'type' => 'string',  'group' => 'logo'],
    ['key' => 'font_family',     'value' => 'Inter',                         'type' => 'string',  'group' => 'logo'],
    ['key' => 'border_radius',   'value' => '10',                            'type' => 'integer', 'group' => 'logo'],
];
foreach ($customSettings as $row) {
    $db->table('settings')->insert($row);
}

$customDashHtml = $dispatch(App\Controllers\Proctor\DashboardController::class, 'index', [], $buildRequest('GET', 'proctor'));
$expectContains($customDashHtml, 'Ujian Madrasah Custom', 'proctor dashboard reflects custom app_name');
$expectContains($customDashHtml, 'MIN 1 Pringsewu', 'proctor dashboard reflects custom site_author in footer');
$expectContains($customDashHtml, 'Portal CBT Terpadu', 'proctor dashboard reflects custom app_description in footer');
$expectContains($customDashHtml, 'uploads/custom-logo.png', 'proctor dashboard renders custom app_logo');
$expectContains($customDashHtml, 'uploads/custom-favicon.png', 'proctor dashboard renders custom app_favicon');
$expectContains($customDashHtml, '--brand-base: #009912', 'proctor layout binds custom primary_color');
$expectContains($customDashHtml, '--bg-body: #f4f6f9', 'proctor layout binds custom secondary_color');
$expectContains($customDashHtml, '--text-primary: #212529', 'proctor layout binds custom text_color');
$expectContains($customDashHtml, 'assets/css/inter.css', 'proctor layout loads local Inter font CSS when customized');
$expectContains($customDashHtml, "--font-sans: 'Inter'", 'proctor layout sets Inter font-family token');
$expectContains($customDashHtml, '--custom-radius: 10px', 'proctor layout binds custom border_radius');
$expectContains($customDashHtml, 'id="btnThemeToggle"', 'proctor layout includes dark/light theme toggle');
$expectContains($customDashHtml, 'class="page-head rise"', 'proctor dashboard uses consistent page-head component');

$customLiveHtml = $dispatch(App\Controllers\Proctor\LiveController::class, 'monitor', [9501], $buildRequest('GET', 'proctor/live/9501'));
$expectContains($customLiveHtml, 'class="statgrid mb-4 rise"', 'proctor live monitor uses consistent hairline statgrid');
$expectContains($customLiveHtml, 'class="filter-pills"', 'proctor live monitor uses consistent filter pills');

// Sanitization guard: invalid CSS/font/radius settings fall back safely without injecting raw values
$db->table('settings')->where('key', 'primary_color')->update(['value' => 'red; background:url(evil)']);
$db->table('settings')->where('key', 'font_family')->update(['value' => 'ComicEvil']);
$db->table('settings')->where('key', 'border_radius')->update(['value' => '999']);

$sanitizedHtml = $dispatch(App\Controllers\Proctor\DashboardController::class, 'index', [], $buildRequest('GET', 'proctor'));
$expectNotContains($sanitizedHtml, 'background:url(evil)', 'invalid primary_color is not injected into CSS');
$expectContains($sanitizedHtml, '--brand-base: #0e8a6b', 'invalid primary_color falls back to safe hex default');
$expectContains($sanitizedHtml, 'assets/css/outfit.css', 'invalid font_family falls back to local Outfit CSS');
$expectContains($sanitizedHtml, '--custom-radius: 24px', 'out-of-range border_radius clamps to max 24px');

if ($failures > 0) {
    fwrite(STDERR, "\nTotal failures: {$failures}\n");
    exit(1);
}

echo "\nALL PROCTOR EXPLICIT STATE INTEGRATION CHECKS PASSED!\n";
}

