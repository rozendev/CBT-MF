<?php

declare(strict_types=1);

/**
 * Integration test for `php spark auth:unban-admin` against REAL MariaDB + REAL Redis.
 *
 * Designed to run inside an isolated ephemeral container/DB:
 *   CBT_ALLOW_DESTRUCTIVE_TEST_DB=1 php tests/Throttling/admin-unban.integration.php
 */

use App\Controllers\Auth\AuthController;
use App\Filters\SessionGuardFilter;
use App\Libraries\LoginThrottle;
use App\Libraries\RedisClient;
use App\Libraries\SessionInvalidation;
use App\Libraries\SessionTakeover;
use CodeIgniter\Boot;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\UserAgent;
use Config\App;
use Config\Database;
use Config\Paths;
use Config\Services;

if (getenv('CBT_ALLOW_DESTRUCTIVE_TEST_DB') !== '1') {
    fwrite(STDERR, "Refusing to run: set CBT_ALLOW_DESTRUCTIVE_TEST_DB=1 on an isolated test DB.\n");
    exit(2);
}

$srcRoot = realpath(__DIR__ . '/../..');
if ($srcRoot === false) {
    fwrite(STDERR, "Failed to resolve src root.\n");
    exit(2);
}

if (! defined('ENVIRONMENT')) {
    define('ENVIRONMENT', getenv('CI_ENVIRONMENT') ?: 'production');
}
if (! defined('FCPATH')) {
    define('FCPATH', $srcRoot . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR);
}
chdir(FCPATH);

require $srcRoot . '/app/Config/Paths.php';
$paths = new Paths();
require $paths->systemDirectory . '/Boot.php';
Boot::bootConsole($paths);

final class IntegrationFailure extends RuntimeException {}

function check(bool $cond, string $message): void
{
    if (! $cond) {
        throw new IntegrationFailure($message);
    }
}

function checkSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new IntegrationFailure(
            $message . ' (expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . ')'
        );
    }
}

/**
 * @param list<string>          $args
 * @param array<string, string> $envOverrides
 * @return array{code:int, stdout:string, stderr:string, output:string}
 */
function runSpark(string $srcRoot, array $args, array $envOverrides = []): array
{
    $cmd = array_merge([PHP_BINARY, $srcRoot . '/spark', 'auth:unban-admin'], $args);

    $env = getenv();
    if (! is_array($env)) {
        $env = [];
    }
    foreach ($envOverrides as $k => $v) {
        $env[$k] = $v;
    }

    $spec = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open($cmd, $spec, $pipes, $srcRoot, $env);
    if (! is_resource($proc)) {
        throw new IntegrationFailure('proc_open gagal menjalankan php spark.');
    }

    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]) ?: '';
    $stderr = stream_get_contents($pipes[2]) ?: '';
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);

    return [
        'code'   => $code,
        'stdout' => $stdout,
        'stderr' => $stderr,
        'output' => $stdout . "\n" . $stderr,
    ];
}

function makeMockSession(array $initial = []): object
{
    return new class ($initial) {
        public array $data;
        public array $flash = [];
        public bool $destroyed = false;

        public function __construct(array $initial)
        {
            $this->data = $initial;
        }

        public function get(?string $key = null): mixed
        {
            if ($key === null) {
                return $this->data;
            }
            return $this->data[$key] ?? null;
        }

        public function set(array|string $data, mixed $value = null): void
        {
            if (is_array($data)) {
                foreach ($data as $k => $v) {
                    $this->data[$k] = $v;
                }
                return;
            }
            $this->data[$data] = $value;
        }

        public function has(string $key): bool
        {
            return array_key_exists($key, $this->data);
        }

        public function remove(array|string $keys): void
        {
            foreach ((array) $keys as $k) {
                unset($this->data[$k]);
            }
        }

        public function regenerate(bool $destroy = false): bool
        {
            return true;
        }

        public function setFlashdata(array|string $data, mixed $value = null): void
        {
            if (is_array($data)) {
                foreach ($data as $k => $v) {
                    $this->flash[$k] = $v;
                }
                return;
            }
            $this->flash[$data] = $value;
        }

        public function getFlashdata(?string $key = null): mixed
        {
            if ($key === null) {
                return $this->flash;
            }
            return $this->flash[$key] ?? null;
        }

        public function destroy(): void
        {
            $this->data      = [];
            $this->destroyed = true;
        }
    };
}

/**
 * Simulate web POST /login through AuthController::attemptLogin().
 */
function attemptWebLogin(string $username, string $password): array
{
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REMOTE_ADDR']    = '198.51.100.10';
    $_SERVER['HTTP_REFERER']   = 'http://localhost/login';
    $_POST = [
        'username' => $username,
        'password' => $password,
    ];
    $_REQUEST = $_POST;

    Services::resetSingle('superglobals');
    Services::resetSingle('validation');
    Services::resetSingle('uri');
    Services::resetSingle('request');
    Services::resetSingle('response');
    Services::resetSingle('redirectresponse');
    Services::resetSingle('session');

    $session = makeMockSession();
    Services::injectMock('session', $session);

    $app     = new App();
    $uri     = new SiteURI($app, 'login', 'localhost', 'http');
    $request = new IncomingRequest($app, $uri, null, new UserAgent());
    $request->setMethod('post');
    $request->setGlobal('post', $_POST);
    $request->setGlobal('request', $_REQUEST);
    Services::injectMock('uri', $uri);
    Services::injectMock('request', $request);

    $response   = Services::response();
    $controller = new AuthController();
    $controller->initController($request, $response, Services::logger());

    $result = $controller->attemptLogin();

    return [
        'response' => $result,
        'session'  => $session,
    ];
}

function checkSessionGuard(array $sessionData): mixed
{
    Services::resetSingle('uri');
    Services::resetSingle('request');
    Services::resetSingle('response');
    Services::resetSingle('redirectresponse');
    Services::resetSingle('session');

    $session = makeMockSession($sessionData);
    Services::injectMock('session', $session);

    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REMOTE_ADDR']    = '198.51.100.10';
    $app     = new App();
    $uri     = new SiteURI($app, 'admin/dashboard', 'localhost', 'http');
    $request = new IncomingRequest($app, $uri, null, new UserAgent());
    Services::injectMock('uri', $uri);
    Services::injectMock('request', $request);

    $filter = new SessionGuardFilter();
    return $filter->before($request);
}

function insertUser(\CodeIgniter\Database\BaseConnection $db, array $overrides): int
{
    $now  = date('Y-m-d H:i:s');
    $base = [
        'username'         => 'user_' . bin2hex(random_bytes(4)),
        'password'         => password_hash('Secret#123', PASSWORD_BCRYPT),
        'firstname'        => 'Test',
        'lastname'         => 'User',
        'role'             => 'admin',
        'is_active'        => 1,
        'auth_version'     => 1,
        'cred_version'     => 1,
        'cred_grace_until' => null,
        'login_attempts'   => 0,
        'locked_until'     => null,
        'unbanned_at'      => null,
        'created_at'       => $now,
        'updated_at'       => $now,
        'deleted_at'       => null,
    ];

    $ok = $db->table('users')->insert(array_merge($base, $overrides));
    check($ok !== false, 'Insert user gagal: ' . ($db->error()['message'] ?? 'unknown'));

    return (int) $db->insertID();
}

$db    = Database::connect();
$redis = RedisClient::getInstance();
check($redis !== null, 'Redis harus aktif untuk integration test.');

$triggerName = 'trg_fail_unban_test_attempt';

try {
    // Bersihkan database & Redis test sebelum skenario dimulai.
    $db->query('SET FOREIGN_KEY_CHECKS = 0');
    foreach (['activity_logs', 'test_attempts', 'tests', 'users'] as $table) {
        $db->table($table)->truncate();
    }
    $db->query('SET FOREIGN_KEY_CHECKS = 1');
    $redis->flushDB();

    $now    = date('Y-m-d H:i:s');
    $future = date('Y-m-d H:i:s', time() + 1800);

    // Seed pengguna lintasan admin & non-admin & soft-deleted terlebih dahulu (untuk FK tests.user_id).
    $admBanId     = insertUser($db, [
        'username'         => 'adm_ban',
        'role'             => 'admin',
        'is_active'        => 0,
        'auth_version'     => 3,
        'login_attempts'   => 5,
        'locked_until'     => $future,
        'cred_grace_until' => $future,
        'unbanned_at'      => null,
    ]);
    $admLockId    = insertUser($db, [
        'username'       => 'adm_lock',
        'role'           => 'admin',
        'is_active'      => 1,
        'login_attempts' => 5,
        'locked_until'   => $future,
        'unbanned_at'    => null,
    ]);
    $admActiveId  = insertUser($db, ['username' => 'adm_active', 'role' => 'admin', 'is_active' => 1]);
    $admDeletedId = insertUser($db, [
        'username'   => 'adm_deleted',
        'role'       => 'admin',
        'is_active'  => 0,
        'deleted_at' => $now,
    ]);
    $stuBanId     = insertUser($db, ['username' => 'stu_ban', 'role' => 'siswa', 'is_active' => 0, 'login_attempts' => 4]);
    $guruBanId    = insertUser($db, ['username' => 'guru_ban', 'role' => 'guru', 'is_active' => 0]);
    $procBanId    = insertUser($db, ['username' => 'proc_ban', 'role' => 'proctor', 'is_active' => 0]);

    // Seed dummy exam test row untuk FK test_attempts.
    $okTest = $db->table('tests')->insert([
        'name'             => 'Ujian Uji',
        'description'      => 'Fixture ujian',
        'duration_minutes' => 60,
        'user_id'          => $admActiveId,
        'created_at'       => $now,
        'updated_at'       => $now,
    ]);
    check($okTest !== false, 'Insert test fixture gagal: ' . ($db->error()['message'] ?? 'unknown'));
    $testId = (int) $db->insertID();

    // Locked test_attempts untuk adm_ban & stu_ban.
    $db->table('test_attempts')->insert([
        'test_id'       => $testId,
        'user_id'       => $admBanId,
        'status'        => 2,
        'cheat_strikes' => 3,
        'created_at'    => $now,
        'updated_at'    => $now,
    ]);
    $admAttemptId = (int) $db->insertID();

    $db->table('test_attempts')->insert([
        'test_id'       => $testId,
        'user_id'       => $stuBanId,
        'status'        => 2,
        'cheat_strikes' => 4,
        'created_at'    => $now,
        'updated_at'    => $now,
    ]);
    $stuAttemptId = (int) $db->insertID();

    // Seed Redis state untuk adm_ban & stu_ban.
    $bannedIp = '203.0.113.55';
    $redis->setex(SessionInvalidation::stateKey($admBanId), 7200, json_encode([
        'auth_version'        => 3,
        'cred_version'        => 1,
        'cred_grace_until_ts' => null,
        'is_active'           => 0,
        'role'                => 'admin',
    ]));
    $redis->setex("user_login_token:{$admBanId}", 3600, 'BANNED');
    $redis->setex(SessionTakeover::deviceKey($admBanId), 3600, 'device-ban-1');
    $redis->setex("ban_signal:{$admBanId}", 300, '1');
    $redis->setex("last_failed_login_ip:{$admBanId}", 900, $bannedIp);
    for ($i = 0; $i < 6; $i++) {
        LoginThrottle::hit($bannedIp);
    }

    $redis->setex("ban_signal:{$stuBanId}", 300, '1');
    $redis->setex("user_login_token:{$stuBanId}", 3600, 'BANNED');

    // ------------------------------------------------------------------
    // Skenario A: --list dan baseline sebelum unban
    // ------------------------------------------------------------------
    $resList = runSpark($srcRoot, ['--list']);
    checkSame(0, $resList['code'], '--list harus exit 0: ' . $resList['output']);
    check(str_contains($resList['output'], 'adm_ban'), '--list harus menampilkan adm_ban');
    check(str_contains($resList['output'], 'BAN (is_active=0)'), '--list harus menampilkan status BAN');
    check(str_contains($resList['output'], 'TERKUNCI'), '--list harus menampilkan status TERKUNCI');
    check(str_contains($resList['output'], 'ATTEMPT TERKUNCI'), '--list harus menampilkan status ATTEMPT TERKUNCI');
    check(str_contains($resList['output'], 'CACHE BAN/IP'), '--list harus menampilkan status CACHE BAN/IP');
    check(str_contains($resList['output'], 'adm_active'), '--list harus menampilkan adm_active');
    check(! str_contains($resList['output'], 'stu_ban'), '--list tidak boleh menampilkan siswa');
    check(! str_contains($resList['output'], 'adm_deleted'), '--list tidak boleh menampilkan soft-deleted admin');

    // Baseline login & SessionGuardFilter harus gagal sebelum unban.
    $beforeLogin = attemptWebLogin('adm_ban', 'Secret#123');
    check(empty($beforeLogin['session']->get('logged_in')), 'adm_ban tidak boleh bisa login sebelum unban');
    $beforeErr = (string) ($beforeLogin['session']->getFlashdata('error') ?? '');
    check($beforeErr !== '', 'Login sebelum unban harus menghasilkan error flashdata');
    check(
        empty($beforeLogin['session']->getFlashdata('_ci_validation_errors')),
        'Login sebelum unban harus gagal karena status ban, bukan validasi input: ' . $beforeErr
    );

    $beforeGuard = checkSessionGuard([
        'logged_in'    => true,
        'user_id'      => $admBanId,
        'role'         => 'admin',
        'auth_version' => 3,
        'cred_version' => 1,
    ]);
    check($beforeGuard !== null, 'SessionGuardFilter harus memblokir sesi adm_ban sebelum unban');

    // Eksekusi CLI unban --user adm_ban.
    $resUnban = runSpark($srcRoot, ['--user', 'adm_ban']);
    checkSame(0, $resUnban['code'], '--user adm_ban harus exit 0: ' . $resUnban['output']);
    check(str_contains($resUnban['output'], 'berhasil di-unban'), 'Output unban tidak sesuai: ' . $resUnban['output']);

    $admRow = $db->table('users')->where('id', $admBanId)->get()->getRowArray();
    checkSame(1, (int) $admRow['is_active'], 'is_active harus menjadi 1');
    checkSame(0, (int) $admRow['login_attempts'], 'login_attempts harus menjadi 0');
    check($admRow['locked_until'] === null, 'locked_until harus null');
    check($admRow['cred_grace_until'] === null, 'cred_grace_until harus null');
    check(! empty($admRow['unbanned_at']), 'unbanned_at harus terisi saat memulihkan is_active=0');

    $admAttRow = $db->table('test_attempts')->where('id', $admAttemptId)->get()->getRowArray();
    checkSame(1, (int) $admAttRow['status'], 'test_attempts status harus kembali ke 1');
    checkSame(0, (int) $admAttRow['cheat_strikes'], 'cheat_strikes harus menjadi 0');

    // Verifikasi Redis untuk adm_ban dibersihkan.
    checkSame(false, $redis->get(SessionInvalidation::stateKey($admBanId)), 'user_auth_state harus dihapus');
    checkSame(false, $redis->get("user_login_token:{$admBanId}"), 'user_login_token BANNED harus dihapus');
    checkSame(false, $redis->get(SessionTakeover::deviceKey($admBanId)), 'user_login_device harus dihapus');
    checkSame(false, $redis->get("ban_signal:{$admBanId}"), 'ban_signal harus dihapus');
    checkSame(false, $redis->get("last_failed_login_ip:{$admBanId}"), 'last_failed_login_ip harus dihapus');
    checkSame(false, $redis->get(LoginThrottle::key($bannedIp)), 'LoginThrottle IP admin harus dibersihkan');

    // Non-admin & soft-deleted tidak boleh tersentuh.
    checkSame(0, (int) $db->table('users')->where('id', $stuBanId)->get()->getRowArray()['is_active'], 'stu_ban harus tetap is_active=0');
    checkSame(2, (int) $db->table('test_attempts')->where('id', $stuAttemptId)->get()->getRowArray()['status'], 'attempt siswa tidak boleh berubah');
    checkSame('1', $redis->get("ban_signal:{$stuBanId}"), 'ban_signal siswa tidak boleh dihapus');

    // Verifikasi audit log tertulis.
    $logRow = $db->table('activity_logs')
        ->where('action', 'unban_admin')
        ->where('entity_type', 'user')
        ->where('entity_id', $admBanId)
        ->get()
        ->getRowArray();
    check($logRow !== null, 'activity_logs unban_admin harus tercatat');

    // Login web & SessionGuardFilter harus berhasil setelah unban!
    $afterLogin = attemptWebLogin('adm_ban', 'Secret#123');
    checkSame(
        true,
        $afterLogin['session']->get('logged_in'),
        'adm_ban harus berhasil login setelah unban (flash=' . var_export($afterLogin['session']->getFlashdata(), true) . ')'
    );
    checkSame($admBanId, (int) $afterLogin['session']->get('user_id'), 'session user_id harus sesuai');
    $location = $afterLogin['response']->getHeaderLine('Location');
    check(str_contains($location, '/admin/dashboard'), 'Redirect setelah login harus ke /admin/dashboard, got: ' . $location);

    $afterGuard = checkSessionGuard($afterLogin['session']->data);
    check($afterGuard === null, 'SessionGuardFilter harus meloloskan sesi adm_ban setelah unban');

    // ------------------------------------------------------------------
    // Skenario B: Argumen posisional & penolakan non-admin / soft-deleted
    // ------------------------------------------------------------------
    foreach (
        [
            'stu_ban'     => 'bukan admin',
            'guru_ban'    => 'bukan admin',
            'proc_ban'    => 'bukan admin',
            'adm_deleted' => 'soft-deleted',
            'tidak_ada'   => 'tidak ditemukan',
        ] as $target => $expectedMsg
    ) {
        $r = runSpark($srcRoot, [$target]);
        checkSame(1, $r['code'], "Target {$target} harus gagal (exit 1): " . $r['output']);
        check(str_contains($r['output'], $expectedMsg), "Pesan error {$target} harus memuat '{$expectedMsg}': " . $r['output']);
    }

    // Pastikan role non-admin tetap is_active=0.
    foreach ([$stuBanId, $guruBanId, $procBanId, $admDeletedId] as $uid) {
        checkSame(0, (int) $db->table('users')->where('id', $uid)->get()->getRowArray()['is_active'], "User #{$uid} harus tetap nonaktif");
    }

    // Argumen posisional untuk adm_lock (terkunci login saja, bukan is_active=0).
    $resLock = runSpark($srcRoot, ['adm_lock']);
    checkSame(0, $resLock['code'], 'Positional adm_lock harus exit 0: ' . $resLock['output']);
    $admLockRow = $db->table('users')->where('id', $admLockId)->get()->getRowArray();
    checkSame(0, (int) $admLockRow['login_attempts'], 'adm_lock login_attempts harus direset ke 0');
    check($admLockRow['locked_until'] === null, 'adm_lock locked_until harus null');
    check($admLockRow['unbanned_at'] === null, 'unbanned_at tidak boleh diset bila sebelumnya is_active=1');

    // ------------------------------------------------------------------
    // Skenario C: --all + preserve non-BANNED session token saat is_active=1
    // ------------------------------------------------------------------
    $admAll1Id = insertUser($db, ['username' => 'adm_all_1', 'role' => 'admin', 'is_active' => 0]);
    $admAll2Id = insertUser($db, ['username' => 'adm_all_2', 'role' => 'admin', 'is_active' => 1, 'login_attempts' => 2]);
    $admCacheId = insertUser($db, ['username' => 'adm_all_cache', 'role' => 'admin', 'is_active' => 1]);
    $redis->setex(SessionInvalidation::stateKey($admCacheId), 7200, json_encode(['is_active' => 0, 'auth_version' => 1]));
    $redis->setex("ban_signal:{$admCacheId}", 300, '1');
    $redis->setex("user_login_token:{$admCacheId}", 3600, 'real-active-token');

    $resAll = runSpark($srcRoot, ['--all']);
    checkSame(0, $resAll['code'], '--all harus exit 0: ' . $resAll['output']);
    check(str_contains($resAll['output'], '3 akun admin dipulihkan'), '--all harus memulihkan tepat 3 admin: ' . $resAll['output']);

    checkSame(1, (int) $db->table('users')->where('id', $admAll1Id)->get()->getRowArray()['is_active'], 'adm_all_1 harus aktif');
    checkSame(0, (int) $db->table('users')->where('id', $admAll2Id)->get()->getRowArray()['login_attempts'], 'adm_all_2 login_attempts harus 0');
    checkSame(false, $redis->get("ban_signal:{$admCacheId}"), 'ban_signal adm_all_cache harus dihapus');
    checkSame('real-active-token', $redis->get("user_login_token:{$admCacheId}"), 'Token sesi aktif non-BANNED saat is_active=1 harus dipertahankan');

    // Idempotent second --all run.
    $resAll2 = runSpark($srcRoot, ['--all']);
    checkSame(0, $resAll2['code'], '--all ulang harus exit 0: ' . $resAll2['output']);
    check(str_contains($resAll2['output'], 'Tidak ada akun admin yang berstatus ban atau terkunci'), '--all kedua harus melaporkan tidak ada akun bermasalah');

    // ------------------------------------------------------------------
    // Skenario D: Rollback transaksi DB tidak boleh menyentuh Redis
    // ------------------------------------------------------------------
    $admFailId = insertUser($db, [
        'username'  => 'adm_fail',
        'role'      => 'admin',
        'is_active' => 0,
    ]);
    $db->table('test_attempts')->insert([
        'test_id'       => $testId,
        'user_id'       => $admFailId,
        'status'        => 2,
        'cheat_strikes' => 2,
        'created_at'    => $now,
        'updated_at'    => $now,
    ]);
    $redis->setex(SessionInvalidation::stateKey($admFailId), 7200, json_encode(['is_active' => 0, 'auth_version' => 1]));
    $redis->setex("ban_signal:{$admFailId}", 300, '1');

    // Trigger menggagalkan update test_attempts sesudah update users berjalan dalam 1 transaksi.
    $db->query("DROP TRIGGER IF EXISTS `{$triggerName}`");
    $db->query("
        CREATE TRIGGER `{$triggerName}` BEFORE UPDATE ON `test_attempts`
        FOR EACH ROW
        BEGIN
            IF NEW.user_id = {$admFailId} THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Simulasi kegagalan DB';
            END IF;
        END
    ");

    try {
        $resFail = runSpark($srcRoot, ['--user', 'adm_fail']);
        checkSame(1, $resFail['code'], 'Kegagalan DB di tengah transaksi harus exit 1: ' . $resFail['output']);
        check(str_contains($resFail['output'], 'Gagal memulihkan'), 'Harus mencetak pesan gagal memulihkan');

        // users.is_active wajib ter-rollback kembali ke 0, dan Redis tidak boleh tersentuh.
        checkSame(0, (int) $db->table('users')->where('id', $admFailId)->get()->getRowArray()['is_active'], 'Rollback harus mengembalikan users.is_active ke 0');
        checkSame('1', $redis->get("ban_signal:{$admFailId}"), 'Redis ban_signal tidak boleh dihapus bila transaksi DB rollback');
        check($redis->get(SessionInvalidation::stateKey($admFailId)) !== false, 'Redis user_auth_state tidak boleh dihapus bila transaksi DB rollback');
    } finally {
        $db->query("DROP TRIGGER IF EXISTS `{$triggerName}`");
    }

    // ------------------------------------------------------------------
    // Skenario E: Redis tidak tersedia tetap memulihkan DB + test_attempts + peringatan
    // ------------------------------------------------------------------
    $admNoRedisId = insertUser($db, [
        'username'  => 'adm_no_redis',
        'role'      => 'admin',
        'is_active' => 0,
    ]);
    $db->table('test_attempts')->insert([
        'test_id'       => $testId,
        'user_id'       => $admNoRedisId,
        'status'        => 2,
        'cheat_strikes' => 2,
        'created_at'    => $now,
        'updated_at'    => $now,
    ]);
    $admNoRedisAttId = (int) $db->insertID();
    $resNoRedis = runSpark($srcRoot, ['--user', 'adm_no_redis'], [
        'REDIS_HOST'       => '127.0.0.1',
        'REDIS_PORT'       => '1',
        'cache.redis.host' => '127.0.0.1',
        'cache.redis.port' => '1',
    ]);
    checkSame(0, $resNoRedis['code'], 'Redis down tidak boleh menggagalkan pemulihan DB: ' . $resNoRedis['output']);
    check(str_contains($resNoRedis['output'], 'Peringatan: Redis tidak tersedia'), 'Harus memberi peringatan Redis tidak tersedia: ' . $resNoRedis['output']);
    checkSame(1, (int) $db->table('users')->where('id', $admNoRedisId)->get()->getRowArray()['is_active'], 'adm_no_redis tetap harus aktif di DB walau Redis mati');
    checkSame(1, (int) $db->table('test_attempts')->where('id', $admNoRedisAttId)->get()->getRowArray()['status'], 'test_attempts adm_no_redis tetap harus dipulihkan walau Redis mati');

    // ------------------------------------------------------------------
    // Skenario F: Penolakan argumen invalid via CLI spark nyata
    // ------------------------------------------------------------------
    foreach (
        [
            ['--user'],
            ['--list', '--all'],
            ['--opsi-salah'],
            ['--user', 'adm_active', '--all'],
        ] as $badArgs
    ) {
        $badRes = runSpark($srcRoot, $badArgs);
        checkSame(1, $badRes['code'], 'Argumen invalid (' . implode(' ', $badArgs) . ') harus exit 1: ' . $badRes['output']);
    }

    echo "ALL INTEGRATION CHECKS PASSED (Scenarios A-F against real MariaDB + Redis).\n";
    exit(0);
} catch (\Throwable $e) {
    fwrite(STDERR, 'INTEGRATION TEST FAILED at ' . $e->getFile() . ':' . $e->getLine() . ': ' . $e->getMessage() . "\n");
    fwrite(STDERR, $e->getTraceAsString() . "\n");
    exit(1);
}
