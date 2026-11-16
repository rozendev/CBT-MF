<?php

declare(strict_types=1);

// Runtime integration checks for Safe Exam Browser (SEB) iPhone/iOS support.
// Uses connection-local TEMPORARY tables + an in-memory Redis/Cache spy; touches no real data.

namespace App\Libraries {
    if (!class_exists(RedisClient::class, false)) {
        final class RedisClient
        {
            public static object $spy;
            public static function getInstance(): object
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

    $spyCache = new class {
        public array $store = [];
        public function get(string $key) { return $this->store[$key] ?? null; }
        public function save(string $key, $value, int $ttl = 60): bool { $this->store[$key] = $value; return true; }
        public function delete(string $key): bool { unset($this->store[$key]); return true; }
        public function clean(): bool { $this->store = []; return true; }
    };
    Config\Services::injectMock('cache', $spyCache);

    class SebSpySession extends \CodeIgniter\Session\Session
    {
        public array $spyData = [];
        public array $spyFlash = [];
        public function __construct() {}
        public function start() { return $this; }
        public function get(?string $key = null) { return $key === null ? $this->spyData : ($this->spyData[$key] ?? null); }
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
        public function destroy(): void { $this->spyData = []; }
        public function regenerate(bool $destroy = false): void {}
    }

    $testSession = new SebSpySession();
    Config\Services::injectMock('session', $testSession);

    $redis = new class extends \Redis {
        public array $kv = [];
        public array $hashes = [];
        public array $events = [];
        public array $zsets = [];
        public function __construct() {}
        public function get(string $key): mixed { return $this->kv[$key] ?? false; }
        public function set(string $key, mixed $value, mixed $options = null): \Redis|string|bool { $this->kv[$key] = $value; return true; }
        #[\ReturnTypeWillChange] public function setex(string $key, int $expire, mixed $value) { $this->kv[$key] = $value; return true; }
        public function del(array|string $key, string ...$other_keys): \Redis|int|false {
            foreach (array_merge(is_array($key) ? $key : [$key], $other_keys) as $k) {
                unset($this->kv[$k], $this->hashes[$k]);
            }
            return 1;
        }
        public function mget(array $keys): \Redis|array|false {
            return array_map(fn (string $k) => $this->kv[$k] ?? false, $keys);
        }
        public function hSet(string $key, mixed ...$fields_and_vals): \Redis|int|false {
            if (count($fields_and_vals) >= 2) {
                $this->hashes[$key][(string) $fields_and_vals[0]] = $fields_and_vals[1];
            }
            return 1;
        }
        public function hGet(string $key, string $member): mixed { return $this->hashes[$key][$member] ?? false; }
        public function hGetAll(string $key): \Redis|array|false { return $this->hashes[$key] ?? []; }
        public function hMset(string $key, array $fieldvals): \Redis|bool {
            foreach ($fieldvals as $f => $v) $this->hashes[$key][$f] = $v;
            return true;
        }
        public function expire(string $key, int $timeout, ?string $mode = null): \Redis|bool { return true; }
        public function persist(string $key): \Redis|bool { return true; }
        public function zRemRangeByScore(string $key, string $start, string $end): \Redis|int|false { return 0; }
        public function zCard(string $key): \Redis|int|false { return 0; }
        public function zScore(string $key, mixed $member): \Redis|float|false { return false; }
        public function zAdd(string $key, array|float $score_or_options, mixed ...$more_scores_and_mems): \Redis|int|float|false { return 1; }
        public function zRem(mixed $key, mixed $member, mixed ...$other_members): \Redis|int|false { return 0; }
        public function zRangeByScore(string $key, string $start, string $end, array $options = []): \Redis|array|false { return []; }
        public function eval(string $script, array $args = [], int $num_keys = 0): mixed { return 1; }
        public function scan(string|int|null &$iterator, ?string $pattern = null, int $count = 0, ?string $type = null): array|false { $iterator = 0; return false; }
        public function publish(string $channel, string $message): \Redis|int|false { $this->events[] = json_decode($message, true); return 1; }
    };
    App\Libraries\RedisClient::$spy = $redis;

    $db = Config\Database::connect();
    (new ReflectionProperty($db, 'DBDebug'))->setValue($db, false);

    foreach ([
        'users', 'groups', 'user_groups', 'tests', 'test_groups', 'questions', 'answers',
        'test_attempts', 'test_logs', 'test_log_answers', 'activity_logs', 'settings', 'exam_kiosk_events',
    ] as $table) {
        $schema = $db->query("SHOW CREATE TABLE `$table`")->getRowArray()['Create Table'];
        $schema = preg_replace('/^CREATE TABLE/', 'CREATE TEMPORARY TABLE', $schema);
        $schema = preg_replace('/^  CONSTRAINT .*FOREIGN KEY.*\R/m', '', $schema);
        $schema = preg_replace('/,\R\)/', "\n)", $schema);
        if ($db->query($schema) === false) {
            throw new RuntimeException('Cannot isolate ' . $table . ': ' . json_encode($db->error()));
        }
    }

    $checks = 0;
    $expect = static function ($actual, $expected, string $label) use (&$checks): void {
        $checks++;
        if ($actual !== $expected) {
            throw new RuntimeException($label . ': expected ' . json_encode($expected) . ', got ' . json_encode($actual));
        }
    };
    $expectTrue = static function (bool $cond, string $label) use (&$checks): void {
        $checks++;
        if (!$cond) {
            throw new RuntimeException($label . ': expected true');
        }
    };

    $setSetting = static function (string $key, string $val, string $type = 'string') use ($db, $spyCache): void {
        $spyCache->clean();
        $row = $db->table('settings')->where('key', $key)->get()->getRow();
        $now = date('Y-m-d H:i:s');
        if ($row) {
            $db->table('settings')->where('key', $key)->update(['value' => $val, 'type' => $type, 'updated_at' => $now]);
        } else {
            $db->table('settings')->insert(['key' => $key, 'value' => $val, 'type' => $type, 'group' => 'kiosk', 'created_at' => $now, 'updated_at' => $now]);
        }
    };

    $buildRequest = static function (string $method, string $path, array $headers = [], array $post = []): CodeIgniter\HTTP\IncomingRequest {
        Config\Services::resetSingle('validation');
        $app = new Config\App();
        $uri = new CodeIgniter\HTTP\SiteURI($app, ltrim($path, '/'));
        $req = new CodeIgniter\HTTP\IncomingRequest($app, $uri, null, new CodeIgniter\HTTP\UserAgent());
        $req->setMethod(strtolower($method));
        foreach ($headers as $k => $v) {
            $req->setHeader($k, $v);
        }
        $req->setGlobal('post', $post);
        $req->setGlobal('request', $post);
        $req->setGlobal('server', array_merge($_SERVER, [
            'REMOTE_ADDR'     => '10.10.0.5',
            'HTTP_HOST'       => parse_url((string) $app->baseURL, PHP_URL_HOST) ?: 'localhost',
            'HTTP_USER_AGENT' => $headers['User-Agent'] ?? '',
        ]));
        return $req;
    };

    $dispatch = static function (string $controllerClass, string $method, array $args, CodeIgniter\HTTP\IncomingRequest $req) {
        $resp = new CodeIgniter\HTTP\Response(new Config\App());
        Config\Services::injectMock('request', $req);
        Config\Services::injectMock('response', $resp);
        $ctrl = new $controllerClass();
        $ctrl->initController($req, $resp, Config\Services::logger());
        $ret = $ctrl->$method(...$args);
        if ($ret instanceof CodeIgniter\HTTP\ResponseInterface) {
            return $ret;
        }
        if (is_string($ret)) {
            $resp->setBody($ret);
        }
        return $resp;
    };

    $UA_IPHONE_SAFARI = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.3 Mobile/15E148 Safari/604.1';
    $UA_IPHONE_SEB    = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 Version/18.3 Safari/605.1.15 SEB/3.7.1';
    $UA_DESKTOP       = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/125.0.0.0 Safari/537.36';

    $guruId  = 920001;
    $siswaId = 920002;
    $adminId = 920003;
    $grpId   = 920001;
    $testId  = 920001;
    $attId   = 920001;
    $qId     = 920001;
    $logId   = 920001;

    $db->table('users')->insert([
        'id' => $guruId, 'username' => 'guru_seb', 'password' => password_hash('SecretPass123!', PASSWORD_BCRYPT, ['cost' => 4]),
        'firstname' => 'Guru', 'lastname' => 'SEB', 'role' => 'guru', 'is_active' => 1, 'auth_version' => 1, 'cred_version' => 1,
    ]);
    $db->table('users')->insert([
        'id' => $siswaId, 'username' => 'siswa_seb', 'password' => password_hash('SecretPass123!', PASSWORD_BCRYPT, ['cost' => 4]),
        'firstname' => 'Siswa', 'lastname' => 'SEB', 'role' => 'siswa', 'is_active' => 1, 'auth_version' => 1, 'cred_version' => 1,
    ]);
    $db->table('users')->insert([
        'id' => $adminId, 'username' => 'admin_seb', 'password' => password_hash('SecretPass123!', PASSWORD_BCRYPT, ['cost' => 4]),
        'firstname' => 'Admin', 'lastname' => 'SEB', 'role' => 'admin', 'is_active' => 1, 'auth_version' => 1, 'cred_version' => 1,
    ]);
    $db->table('groups')->insert(['id' => $grpId, 'name' => 'G-SEB']);
    $db->table('user_groups')->insert(['user_id' => $siswaId, 'group_id' => $grpId]);

    $db->table('tests')->insert([
        'id' => $testId, 'name' => 'Ujian Wajib SEB', 'user_id' => $guruId,
        'duration_minutes' => 60, 'begin_time' => date('Y-m-d H:i:s', time() - 3600),
        'end_time' => date('Y-m-d H:i:s', time() + 3600),
        'is_enabled' => 1, 'require_kiosk' => 1, 'exam_mode' => 'normal', 'max_score' => 100, 'passing_score' => 70,
    ]);
    $db->table('test_groups')->insert(['test_id' => $testId, 'group_id' => $grpId]);
    $db->table('questions')->insert([
        'id' => $qId, 'subject_id' => 1, 'question_text' => '1+1?', 'question_type' => 1, 'difficulty' => 1, 'is_active' => 1,
    ]);
    $db->table('answers')->insert([
        'id' => 920001, 'question_id' => $qId, 'answer_text' => '2', 'is_correct' => 1,
    ]);

    // 1. ConfigKey calculation & Plist XML
    try {
    $setSetting('kiosk_exit_password', 'PengawasKuat99!', 'string');
    $setSetting('seb_enabled', '0', 'boolean');
    $setSetting('seb_enable_aac', '1', 'boolean');
    $setSetting('seb_allow_safari_fallback', '0', 'boolean');
    $setSetting('seb_quit_token', 'abcdef1234567890abcdef12', 'string');

    $cfgResOff = $dispatch(App\Controllers\Api\SebController::class, 'config', [], $buildRequest('GET', 'seb/config.seb'));
    $expect($cfgResOff->getStatusCode(), 404, 'GET /seb/config.seb must return 404 when seb_enabled=0');

    // Legacy behavior when seb_enabled=0: Safari iPhone still allowed with iphone_bypass
    $testSession->set(['user_id' => $siswaId, 'username' => 'siswa_seb', 'role' => 'siswa', 'logged_in' => true, 'login_token' => 'tok_legacy', 'auth_version' => 1, 'cred_version' => 1]);
    $prepLegacy = $dispatch(App\Controllers\Student\ExamController::class, 'prepare', [$testId], $buildRequest('GET', 'student/exam/prepare/' . $testId, ['User-Agent' => $UA_IPHONE_SAFARI]));
    $expect($prepLegacy->getStatusCode(), 200, 'When seb_enabled=0, Safari iPhone stays allowed on prepare()');

    // 2. Enable SEB: /seb/config.seb serves valid XML plist + ConfigKey
    $setSetting('seb_enabled', '1', 'boolean');
    $cfgResOn = $dispatch(App\Controllers\Api\SebController::class, 'config', [], $buildRequest('GET', 'seb/config.seb'));
    $expect($cfgResOn->getStatusCode(), 200, 'GET /seb/config.seb returns 200 when enabled');
    $expectTrue(str_contains($cfgResOn->getHeaderLine('Content-Type'), 'application/seb'), 'Content-Type is application/seb');
    $xmlBody = $cfgResOn->getBody();
    $expectTrue(str_contains($xmlBody, '<key>mobileEnableASAM</key>'), 'plist includes mobileEnableASAM');
    $expectTrue(str_contains($xmlBody, '<key>sendBrowserExamKey</key>'), 'plist includes sendBrowserExamKey');
    $expectTrue(str_contains($xmlBody, hash('sha256', 'PengawasKuat99!')), 'plist includes hashedQuitPassword from kiosk_exit_password');
    $expectTrue(str_contains($xmlBody, '/seb/quit/abcdef1234567890abcdef12'), 'plist includes randomized quitURL');

    $configKey = App\Libraries\SebService::getActiveConfigKey();
    $expect(strlen($configKey), 64, 'Active ConfigKey is 64-char SHA-256 hex');

    // 3. With seb_enabled=1 and fallback=0: Safari iPhone is blocked & offered launch; spoofed SEB UA is blocked
    $prepSafariBlocked = $dispatch(App\Controllers\Student\ExamController::class, 'prepare', [$testId], $buildRequest('GET', 'student/exam/prepare/' . $testId, ['User-Agent' => $UA_IPHONE_SAFARI]));
    $expect($prepSafariBlocked->getStatusCode(), 302, 'Safari iPhone blocked on require_kiosk when seb_enabled=1 & fallback=0');
    $expect($testSession->getFlashdata('show_seb_launch'), true, 'Blocked Safari iPhone gets show_seb_launch flag');

    $prepFakeSeb = $dispatch(App\Controllers\Student\ExamController::class, 'prepare', [$testId], $buildRequest('GET', 'student/exam/prepare/' . $testId, ['User-Agent' => $UA_IPHONE_SEB]));
    $expect($prepFakeSeb->getStatusCode(), 302, 'Unverified SEB/ UA blocked on prepare()');

    // 4. Verify via POST /api/seb/verify (simulating iOS WKWebView SafeExamBrowser.security.updateKeys)
    $pageUrl = rtrim(App\Libraries\SebService::baseUrl(), '/') . '/student/dashboard';
    $validJsHash = hash('sha256', $pageUrl . $configKey);

    $badVerify = $dispatch(App\Controllers\Api\SebController::class, 'verify', [], $buildRequest('POST', 'api/seb/verify', ['User-Agent' => $UA_IPHONE_SAFARI], ['url' => $pageUrl, 'config_key_hash' => $validJsHash]));
    $expect($badVerify->getStatusCode(), 403, 'Safari without SEB/ UA cannot pass /api/seb/verify even with computed hash');

    $wrongHashVerify = $dispatch(App\Controllers\Api\SebController::class, 'verify', [], $buildRequest('POST', 'api/seb/verify', ['User-Agent' => $UA_IPHONE_SEB], ['url' => $pageUrl, 'config_key_hash' => str_repeat('0', 64)]));
    $expect($wrongHashVerify->getStatusCode(), 403, 'Wrong ConfigKeyHash rejected on /api/seb/verify');

    $okVerify = $dispatch(App\Controllers\Api\SebController::class, 'verify', [], $buildRequest('POST', 'api/seb/verify', ['User-Agent' => $UA_IPHONE_SEB], ['url' => $pageUrl, 'config_key_hash' => $validJsHash]));
    $expect($okVerify->getStatusCode(), 200, 'Valid SEB JS hash succeeds on /api/seb/verify');
    $expect(json_decode($okVerify->getBody(), true)['verified'] ?? false, true, '/api/seb/verify returns verified=true');

    // 5. Verified SEB passes prepare(), start(), take(), init(), autosave() WITHOUT HTTP header (WKWebView AJAX mode)
    $prepSebOk = $dispatch(App\Controllers\Student\ExamController::class, 'prepare', [$testId], $buildRequest('GET', 'student/exam/prepare/' . $testId, ['User-Agent' => $UA_IPHONE_SEB]));
    $expect($prepSebOk->getStatusCode(), 200, 'Verified SEB passes prepare()');

    // Insert attempt past 120s grace to prove SEB verification (not grace) allows autosave/take
    $db->table('test_attempts')->insert([
        'id' => $attId, 'test_id' => $testId, 'user_id' => $siswaId, 'attempt_number' => 1,
        'status' => 1, 'started_at' => date('Y-m-d H:i:s', time() - 500), 'created_at' => date('Y-m-d H:i:s', time() - 500),
    ]);
    $spyCache->clean();
    $db->table('test_logs')->insert([
        'id' => $logId, 'test_attempt_id' => $attId, 'question_id' => $qId,
        'question_text' => '1+1?', 'question_type' => 1, 'question_difficulty' => 1, 'display_order' => 1, 'num_answers' => 1,
    ]);
    $db->table('test_log_answers')->insert([
        'id' => 920001, 'test_log_id' => $logId, 'answer_id' => 920001, 'answer_text' => '2', 'is_correct' => 1, 'is_selected' => 0, 'display_order' => 1,
    ]);

    $takeSebOk = $dispatch(App\Controllers\Student\ExamController::class, 'take', [$testId], $buildRequest('GET', 'student/exam/take/' . $testId, ['User-Agent' => $UA_IPHONE_SEB]));
    $expect($takeSebOk->getStatusCode(), 200, 'Verified SEB passes take()');

    $autosaveSebOk = $dispatch(App\Controllers\Api\ExamApiController::class, 'autosave', [], $buildRequest('POST', 'api/exam/autosave', ['User-Agent' => $UA_IPHONE_SEB], [
        'attempt_id' => $attId, 'log_id' => $logId, 'question_type' => 1, 'selected_answers' => [920001],
    ]));
    $expect($autosaveSebOk->getStatusCode(), 200, 'Verified SEB passes AJAX autosave without HTTP header past grace');

    // Check Redis DeviceFlag state recorded as 'seb' with kiosk_bypass=false
    $flagRaw = $redis->get(App\Libraries\DeviceFlagService::redisKey($testId, $siswaId));
    $flag = json_decode((string) $flagRaw, true);
    $expect($flag['device_class'] ?? '', 'seb', 'DeviceFlag records device_class=seb');
    $expect($flag['kiosk_bypass'] ?? true, false, 'DeviceFlag records kiosk_bypass=false for SEB');

    // 6. Spoofed SEB/ UA without verification is blocked EVEN INSIDE 120s grace, and Safari switching is blocked immediately
    $attFreshId = 920002;
    $db->table('test_attempts')->insert([
        'id' => $attFreshId, 'test_id' => $testId, 'user_id' => $siswaId, 'attempt_number' => 2,
        'status' => 1, 'started_at' => date('Y-m-d H:i:s', time() - 5), 'created_at' => date('Y-m-d H:i:s', time() - 5),
    ]);
    $attemptRow = $db->table('test_attempts')->where('id', $attFreshId)->get()->getRow();
    $testRow    = $db->table('tests')->where('id', $testId)->get()->getRow();

    $safariGateFresh = App\Libraries\KioskPresence::check($testRow, $attemptRow, $siswaId, $buildRequest('GET', 'student/exam/take/' . $testId, ['User-Agent' => $UA_IPHONE_SAFARI]), $redis);
    $expect($safariGateFresh['ok'], false, 'Safari iPhone blocked immediately even within 120s grace when seb_enabled=1');
    $expect($safariGateFresh['reason'], 'seb_required', 'Reason is seb_required');

    // 7. When seb_allow_safari_fallback=1: Safari passes with iphone_bypass, but spoofed SEB/ UA STILL blocked
    $setSetting('seb_allow_safari_fallback', '1', 'boolean');
    $safariFallbackGate = App\Libraries\KioskPresence::check($testRow, $attemptRow, $siswaId, $buildRequest('GET', 'student/exam/take/' . $testId, ['User-Agent' => $UA_IPHONE_SAFARI]), $redis);
    $expect($safariFallbackGate['ok'], true, 'Safari iPhone passes when fallback toggle is enabled');
    $expect($safariFallbackGate['kiosk_bypass'] ?? false, true, 'Safari fallback marks kiosk_bypass=true');

    $fakeSebFallback = App\Libraries\KioskPresence::check($testRow, $attemptRow, $siswaId, $buildRequest('GET', 'student/exam/take/' . $testId, ['User-Agent' => $UA_IPHONE_SEB . ' Fake']), $redis);
    $expect($fakeSebFallback['ok'], false, 'Unverified SEB/ UA is STILL blocked even when Safari fallback is enabled');
    $expect($fakeSebFallback['reason'], 'seb_unverified', 'Reason for unverified SEB/ UA is seb_unverified');
    $setSetting('seb_allow_safari_fallback', '0', 'boolean');

    // 8. Changing exit password rotates ConfigKey and invalidates old SEB session
    $setSetting('kiosk_exit_password', 'PasswordBaru2026!', 'string');
    $gateAfterRotate = App\Libraries\KioskPresence::check($testRow, $attemptRow, $siswaId, $buildRequest('GET', 'student/exam/take/' . $testId, ['User-Agent' => $UA_IPHONE_SEB]), $redis);
    $expect($gateAfterRotate['ok'], false, 'Changing kiosk_exit_password rotates ConfigKey and invalidates old SEB session');

    // 9. AuthController::attemptLogin() verifies SEB hidden fields & logout() clears Redis verification
    $newCk = App\Libraries\SebService::getActiveConfigKey();
    $loginUrl = rtrim(App\Libraries\SebService::baseUrl(), '/') . '/login';
    $loginRes = $dispatch(App\Controllers\Auth\AuthController::class, 'attemptLogin', [], $buildRequest('POST', 'login', [
        'User-Agent' => $UA_IPHONE_SEB,
        'Accept'     => 'application/json',
    ], [
        'username'    => 'siswa_seb',
        'password'    => 'SecretPass123!',
        'seb_url'     => $loginUrl,
        'seb_ck_hash' => hash('sha256', $loginUrl . $newCk),
    ]));
    $expect($loginRes->getStatusCode(), 200, 'Login inside SEB succeeds');
    $expectTrue(is_string($redis->get(App\Libraries\SebService::redisKey($siswaId))), 'Login inside SEB stores seb_verified in Redis');
    $expect(
        App\Libraries\SebService::isVerifiedRequest($buildRequest('GET', 'student/dashboard', ['User-Agent' => $UA_IPHONE_SEB]), $siswaId, $redis),
        true,
        'Authenticated SEB session passes isVerifiedRequest() after login'
    );

    $logoutRes = $dispatch(App\Controllers\Auth\AuthController::class, 'logout', [], $buildRequest('POST', 'logout', [
        'User-Agent' => $UA_IPHONE_SEB,
        'Accept'     => 'application/json',
    ]));
    $expect($logoutRes->getStatusCode(), 200, 'Logout returns 200 JSON');
    $expect($redis->get(App\Libraries\SebService::redisKey($siswaId)), false, 'Logout clears seb_verified from Redis');

    // 10. Desktop SEB header X-SafeExamBrowser-ConfigKeyHash support
    $headerUrl = rtrim(App\Libraries\SebService::baseUrl(), '/') . '/student/exam/prepare/' . $testId;
    $hdrReq = $buildRequest('GET', 'student/exam/prepare/' . $testId, [
        'User-Agent'                      => 'Mozilla/5.0 (Macintosh; Intel Mac OS X) SEB/3.4',
        'X-SafeExamBrowser-ConfigKeyHash' => hash('sha256', $headerUrl . $newCk),
    ]);
    $expect(App\Libraries\SebService::isVerifiedRequest($hdrReq, $siswaId, $redis), true, 'Header X-SafeExamBrowser-ConfigKeyHash verifies desktop SEB');

    // 11. Quit endpoint token validation
    $quitBad = $dispatch(App\Controllers\Api\SebController::class, 'quit', ['wrongtoken'], $buildRequest('GET', 'seb/quit/wrongtoken'));
    $expect($quitBad->getStatusCode(), 404, 'Wrong quit token returns 404');
    $quitOk = $dispatch(App\Controllers\Api\SebController::class, 'quit', ['abcdef1234567890abcdef12'], $buildRequest('GET', 'seb/quit/abcdef1234567890abcdef12'));
    $expect($quitOk->getStatusCode(), 200, 'Valid quit token returns 200');

    // 12. KioskSettingsController::update() persists SEB toggles cleanly
    $testSession->set(['user_id' => $adminId, 'username' => 'admin_seb', 'role' => 'admin', 'logged_in' => true]);
    $kioskSave = $dispatch(App\Controllers\Admin\KioskSettingsController::class, 'update', [], $buildRequest('POST', 'admin/kiosk/update', [], [
        'settings' => [
            'kiosk_exit_password'      => 'AdminKioskSecret99!',
            'kiosk_min_app_version'    => '1.0.0',
            'kiosk_root_strictness'    => 'warning',
            'seb_enabled'              => '1',
            'seb_enable_aac'           => '1',
            'seb_allow_safari_fallback'=> '0',
        ],
    ]));
    $expect($kioskSave->getStatusCode(), 302, 'KioskSettingsController::update redirects on valid save');
    $spyCache->clean();
    $expect(App\Libraries\SebService::isEnabled(), true, 'seb_enabled persisted');
    $expect(App\Libraries\SebService::isAacEnabled(), true, 'seb_enable_aac persisted');
    $expect(App\Libraries\SebService::isSafariFallbackAllowed(), false, 'seb_allow_safari_fallback persisted as false');

    // 13. Proctor\LiveController hydrates SEB device_class and renders SEB badge
    App\Libraries\DeviceFlagService::recordSebEntry($testId, $siswaId, 'test', $attId, null, $redis, $db);
    $testSession->set(['user_id' => $guruId, 'username' => 'guru_seb', 'role' => 'guru', 'logged_in' => true]);
    $proctorRes = $dispatch(App\Controllers\Proctor\LiveController::class, 'monitor', [$testId], $buildRequest('GET', 'proctor/live/' . $testId));
    $expect($proctorRes->getStatusCode(), 200, 'Proctor live monitor loads cleanly');
    $expectTrue(str_contains($proctorRes->getBody(), '"device_class":"seb"'), 'Proctor monitor hydrates device_class=seb');
    $expectTrue(str_contains($proctorRes->getBody(), "return 'SEB';"), 'Proctor live view maps seb to SEB badge');

    // 14. Render all modified views cleanly (admin/kiosk, auth/login, student/dashboard, student/exam/result)
    $testSession->set(['user_id' => $adminId, 'username' => 'admin_seb', 'role' => 'admin', 'logged_in' => true]);
    $kioskPage = $dispatch(App\Controllers\Admin\KioskSettingsController::class, 'index', [], $buildRequest('GET', 'admin/kiosk'));
    $expect($kioskPage->getStatusCode(), 200, 'Admin kiosk settings view renders cleanly');
    $expectTrue(str_contains($kioskPage->getBody(), 'seb_enabled'), 'Admin kiosk view includes SEB toggle');

    $testSession->destroy();
    $loginPage = $dispatch(App\Controllers\Auth\AuthController::class, 'login', [], $buildRequest('GET', 'login', ['User-Agent' => $UA_IPHONE_SAFARI]));
    $expect($loginPage->getStatusCode(), 200, 'Login view renders cleanly for Safari iPhone');
    $expectTrue(str_contains($loginPage->getBody(), 'sebs://') || str_contains($loginPage->getBody(), 'seb://'), 'Login view offers SEB launch link to iPhone Safari');
    $expectTrue(str_contains($loginPage->getBody(), 'name="seb_ck_hash"'), 'Login view includes SEB hidden input');

    $testSession->set(['user_id' => $siswaId, 'username' => 'siswa_seb', 'firstname' => 'Siswa', 'lastname' => 'SEB', 'role' => 'siswa', 'logged_in' => true]);
    $dashSafari = $dispatch(App\Controllers\Student\DashboardController::class, 'index', [], $buildRequest('GET', 'student/dashboard', ['User-Agent' => $UA_IPHONE_SAFARI]));
    $expect($dashSafari->getStatusCode(), 200, 'Student dashboard renders cleanly for iPhone Safari');
    $expectTrue(str_contains($dashSafari->getBody(), 'Buka di Safe Exam Browser'), 'Student dashboard shows SEB launch banner for iPhone Safari');

    $dashSebPending = $dispatch(App\Controllers\Student\DashboardController::class, 'index', [], $buildRequest('GET', 'student/dashboard', ['User-Agent' => $UA_IPHONE_SEB]));
    $expect($dashSebPending->getStatusCode(), 200, 'Student dashboard renders cleanly for active SEB session');
    $expectTrue(!str_contains($dashSebPending->getBody(), '/seb/quit/'), 'Dashboard must NOT expose quitURL while student still has active attempt');

    // StaticAssetController::serve + ExamApiController::init with static exam mode
    $staticRel = 'static/seb_test_' . bin2hex(random_bytes(3)) . '.html';
    $staticAbs = FCPATH . $staticRel;
    if (!is_dir(dirname($staticAbs))) {
        @mkdir(dirname($staticAbs), 0775, true);
    }
    file_put_contents($staticAbs, '<!doctype html><html><body>static seb shell</body></html>');
    try {
        $db->table('tests')->where('id', $testId)->update(['exam_mode' => 'static', 'static_page_path' => $staticRel]);
        $spyCache->clean();

        // Refresh active SEB session for siswaId after KioskSettingsController test changed kiosk_exit_password
        $latestCk = App\Libraries\SebService::getActiveConfigKey();
        $verifyUrl = rtrim(App\Libraries\SebService::baseUrl(), '/') . '/student/dashboard';
        $testSession->set(['user_id' => $siswaId, 'username' => 'siswa_seb', 'role' => 'siswa', 'logged_in' => true, 'login_token' => 'tok_static_seb']);
        $dispatch(App\Controllers\Api\SebController::class, 'verify', [], $buildRequest('POST', 'api/seb/verify', ['User-Agent' => $UA_IPHONE_SEB], [
            'url' => $verifyUrl, 'config_key_hash' => hash('sha256', $verifyUrl . $latestCk),
        ]));

        $staticBlockedSafari = $dispatch(App\Controllers\Student\StaticAssetController::class, 'serve', [basename($staticRel)], $buildRequest('GET', 'static/' . basename($staticRel), ['User-Agent' => $UA_IPHONE_SAFARI]));
        $expect($staticBlockedSafari->getStatusCode(), 302, 'StaticAssetController blocks Safari iPhone when seb_enabled=1');

        $staticOkSeb = $dispatch(App\Controllers\Student\StaticAssetController::class, 'serve', [basename($staticRel)], $buildRequest('GET', 'static/' . basename($staticRel), ['User-Agent' => $UA_IPHONE_SEB]));
        $expect($staticOkSeb->getStatusCode(), 200, 'StaticAssetController allows verified SEB');

        $initOkSeb = $dispatch(App\Controllers\Api\ExamApiController::class, 'init', [], $buildRequest('POST', 'api/exam/init', ['User-Agent' => $UA_IPHONE_SEB], ['test_id' => $testId]));
        $expect($initOkSeb->getStatusCode(), 200, 'ExamApiController::init allows verified SEB without HTTP header');
        $expect(json_decode($initOkSeb->getBody(), true)['status'] ?? '', 'success', 'ExamApiController::init returns success');
    } finally {
        @unlink($staticAbs);
    }

    $db->table('test_attempts')->where('user_id', $siswaId)->update(['status' => 3, 'finished_at' => date('Y-m-d H:i:s'), 'score' => 100]);
    $spyCache->clean();
    $dashSebFinished = $dispatch(App\Controllers\Student\DashboardController::class, 'index', [], $buildRequest('GET', 'student/dashboard', ['User-Agent' => $UA_IPHONE_SEB]));
    $expect($dashSebFinished->getStatusCode(), 200, 'Student dashboard renders cleanly for finished SEB session');
    $expectTrue(str_contains($dashSebFinished->getBody(), '/seb/quit/'), 'Dashboard shows quitURL when inside SEB with no pending attempts');

    $resultSeb = $dispatch(App\Controllers\Student\ResultController::class, 'view', [$testId], $buildRequest('GET', 'student/results/view/' . $testId, ['User-Agent' => $UA_IPHONE_SEB]));
    $expect($resultSeb->getStatusCode(), 200, 'Student result view renders cleanly inside SEB');
    $expectTrue(str_contains($resultSeb->getBody(), '/seb/quit/'), 'Result view shows Keluar dari SEB button when finished');

    echo "ALL SEB INTEGRATION CHECKS PASSED (Checks: {$checks}; failed: 0)\n";
    } catch (\Throwable $e) {
        fwrite(STDERR, 'FAIL: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() . "\n");
        exit(1);
    }
}
