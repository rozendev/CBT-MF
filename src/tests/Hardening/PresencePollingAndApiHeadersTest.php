<?php

declare(strict_types=1);

namespace Tests\Hardening;

use App\Controllers\Api\SyncController;
use App\Controllers\Proctor\LiveController;
use App\Filters\AuthFilter;
use App\Libraries\FrontendConfig;
use App\Libraries\KioskPresence;
use App\Libraries\PresencePolicy;
use App\Libraries\Protobuf\ProtoSchema;
use App\Libraries\RedisClient;
use App\Libraries\StateRegistry;
use CodeIgniter\Database\Config as DatabaseConfig;
use CodeIgniter\Filters\Filters as FilterRunner;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\URI;
use CodeIgniter\HTTP\UserAgent;
use Config\App as AppConfig;
use Config\Filters as FiltersConfig;
use Config\Services;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

require_once __DIR__ . '/HardeningDbTestCase.php';

/**
 * Verifikasi standarisasi PresencePolicy, penghapusan double-write AuthFilter,
 * cleanup terpusat SyncController::keepAlive(), FrontendConfig::get()['polling'],
 * dan perampingan header HTTP khusus /api/*.
 */
final class PresencePollingAndApiHeadersTest extends TestCase
{
    private InMemoryTestSession $testSession;

    protected function setUp(): void
    {
        parent::setUp();

        RedisClient::reset();
        Services::resetSingle('request');
        Services::resetSingle('incomingrequest');
        Services::resetSingle('response');

        $this->testSession = new InMemoryTestSession();
        Services::injectMock('session', $this->testSession);
    }

    protected function tearDown(): void
    {
        RedisClient::reset();
        Services::resetSingle('session');
        Services::resetSingle('request');
        Services::resetSingle('incomingrequest');
        Services::resetSingle('response');
        parent::tearDown();
    }

    private function injectInMemoryRedis(): object
    {
        if (!class_exists(\Redis::class, false)) {
            eval('class Redis {
                public const OPT_READ_TIMEOUT = 3;
                public function isConnected() { return true; }
                public function ping() { return true; }
                public function close() { return true; }
            }');
        }

        $spy = new class extends \Redis {
            /** @var array<string, mixed> */
            public array $kv = [];
            /** @var array<string, array<string, float>> */
            public array $zsets = [];
            /** @var list<array{method: string, args: array<int, mixed>}> */
            public array $calls = [];

            public function isConnected(): bool
            {
                return true;
            }

            public function ping($message = null): mixed
            {
                return true;
            }

            public function close(): bool
            {
                return true;
            }

            public function get($key): mixed
            {
                $this->calls[] = ['method' => 'get', 'args' => [$key]];
                return $this->kv[(string) $key] ?? false;
            }

            public function set($key, $value, $options = null): mixed
            {
                $this->calls[] = ['method' => 'set', 'args' => [$key, $value, $options]];
                $k = (string) $key;
                if (is_array($options) && in_array('nx', $options, true) && array_key_exists($k, $this->kv)) {
                    return false;
                }
                $this->kv[$k] = (string) $value;
                return true;
            }

            public function zAdd($key, $scoreOrOptions, ...$moreScoresAndElements): mixed
            {
                $this->calls[] = ['method' => 'zAdd', 'args' => [$key, $scoreOrOptions, ...$moreScoresAndElements]];
                $k      = (string) $key;
                $member = (string) ($moreScoresAndElements[0] ?? '');
                $this->zsets[$k][$member] = (float) $scoreOrOptions;
                return 1;
            }

            public function zScore($key, $member): mixed
            {
                $k = (string) $key;
                $m = (string) $member;
                return $this->zsets[$k][$m] ?? false;
            }

            public function zRemRangeByScore($key, $start, $end): mixed
            {
                $this->calls[] = ['method' => 'zRemRangeByScore', 'args' => [$key, $start, $end]];
                $k       = (string) $key;
                $min     = (float) $start;
                $max     = (float) $end;
                $removed = 0;
                foreach ($this->zsets[$k] ?? [] as $member => $score) {
                    if ($score >= $min && $score <= $max) {
                        unset($this->zsets[$k][$member]);
                        $removed++;
                    }
                }
                return $removed;
            }

            public function zRangeByScore($key, $start, $end, $options = []): mixed
            {
                $this->calls[] = ['method' => 'zRangeByScore', 'args' => [$key, $start, $end]];
                $k   = (string) $key;
                $min = $start === '-inf' ? -INF : (float) $start;
                $max = $end === '+inf' ? INF : (float) $end;
                $out = [];
                foreach ($this->zsets[$k] ?? [] as $member => $score) {
                    if ($score >= $min && $score <= $max) {
                        $out[] = (string) $member;
                    }
                }
                return $out;
            }

            public function eval($script, $args = [], $num_keys = 0): mixed
            {
                $this->calls[] = ['method' => 'eval', 'args' => [$args, $num_keys]];
                $key   = (string) ($args[0] ?? '');
                $token = (string) ($args[1] ?? '');
                if (($this->kv[$key] ?? null) === $token) {
                    unset($this->kv[$key]);
                    return 1;
                }
                return 0;
            }
        };

        $ref = new ReflectionClass(RedisClient::class);
        $instProp = $ref->getProperty('instance');
        $instProp->setValue(null, $spy);
        $pingProp = $ref->getProperty('lastPingAt');
        $pingProp->setValue(null, microtime(true));

        return $spy;
    }

    public function testPresencePolicyConstantsAndAlignment(): void
    {
        $this->assertSame(300, PresencePolicy::ONLINE_WINDOW_SECONDS);
        $this->assertSame(30, PresencePolicy::SESSION_TOUCH_INTERVAL_SECONDS);
        $this->assertSame(30, PresencePolicy::DB_SYNC_INTERVAL_SECONDS);
        $this->assertSame(90, PresencePolicy::WS_PRESENCE_FRESH_SECONDS);
        $this->assertSame(15, PresencePolicy::KIOSK_ONLINE_FRESH_SECONDS);
        $this->assertSame(45, PresencePolicy::KIOSK_STALE_FRESH_SECONDS);
        $this->assertSame(45, PresencePolicy::QUEUE_DEAD_SECONDS);

        $this->assertSame(PresencePolicy::WS_PRESENCE_FRESH_SECONDS, LiveController::WS_PRESENCE_FRESH_SECONDS);
        $this->assertSame(PresencePolicy::KIOSK_ONLINE_FRESH_SECONDS, LiveController::KIOSK_ONLINE_FRESH_SECONDS);
        $this->assertSame(PresencePolicy::KIOSK_STALE_FRESH_SECONDS, LiveController::KIOSK_STALE_FRESH_SECONDS);
        $this->assertSame(PresencePolicy::ONLINE_WINDOW_SECONDS, LiveController::WEB_RECENT_SECONDS);

        $this->assertSame(PresencePolicy::KIOSK_ONLINE_FRESH_SECONDS, KioskPresence::ONLINE_SECONDS);
        $this->assertSame(PresencePolicy::KIOSK_STALE_FRESH_SECONDS, KioskPresence::STALE_SECONDS);

        $consistency = StateRegistry::verifyConsistency();
        $this->assertTrue($consistency['ok'], 'StateRegistry consistency failed: ' . implode('; ', $consistency['errors']));
        $this->assertSame([], $consistency['errors']);
    }

    public function testAuthFilterDoesNotWriteOrCleanActiveSessions(): void
    {
        $redis      = $this->injectInMemoryRedis();
        $expiredUid = '99999981';
        $now        = time();
        $redis->zsets['active_sessions'][$expiredUid] = (float) ($now - PresencePolicy::ONLINE_WINDOW_SECONDS - 120);

        $this->testSession->set([
            'logged_in' => true,
            'is_active' => 1,
            'user_id'   => 101,
            'role'      => 'siswa',
        ]);

        $request = new IncomingRequest(
            new AppConfig(),
            new URI('http://localhost/student/dashboard'),
            null,
            new UserAgent()
        );
        $request->setMethod('get');

        $filter = new AuthFilter();
        $result = $filter->before($request);

        $this->assertNull($result, 'AuthFilter harus mengizinkan sesi aktif.');
        $this->assertSame([], $redis->calls, 'AuthFilter tidak boleh melakukan write/cleanup Redis active_sessions per-request.');
        $this->assertFalse($redis->zScore('active_sessions', '101'));
        $this->assertNotFalse($redis->zScore('active_sessions', $expiredUid));
    }

    public function testSyncControllerKeepAliveCentralizesCleanupAndSetsMinimalHeaders(): void
    {
        $redis      = $this->injectInMemoryRedis();
        $expiredUid = '99999982';
        $now        = time();
        $redis->zsets['active_sessions'][$expiredUid] = (float) ($now - PresencePolicy::ONLINE_WINDOW_SECONDS - 60);

        $this->testSession->set([
            'logged_in' => true,
            'is_active' => 1,
            'user_id'   => 202,
            'role'      => 'siswa',
        ]);

        $request = new IncomingRequest(
            new AppConfig(),
            new URI('http://localhost/api/keep-alive'),
            null,
            new UserAgent()
        );
        $request->setMethod('post');
        $response = Services::response(null, false);

        $controller = new SyncController();
        $controller->initController($request, $response, Services::logger());
        $res  = $controller->keepAlive();
        $this->assertStringContainsString('application/x-protobuf', strtolower($res->getHeaderLine('Content-Type')));
        $body = ProtoSchema::decode('KeepAliveResponse', (string) $res->getBody());

        $this->assertSame('ok', $body['status'] ?? null);
        $this->assertSame('nosniff', strtolower($res->getHeaderLine('X-Content-Type-Options')));
        $this->assertStringContainsString('no-store', strtolower($res->getHeaderLine('Cache-Control')));

        $this->assertFalse(
            $redis->zScore('active_sessions', $expiredUid),
            'SyncController::keepAlive() harus membersihkan anggota kedaluwarsa di active_sessions.'
        );
        $this->assertNotFalse($redis->get('last_db_sync_time'));
        $this->assertFalse($redis->get('sync_lock'), 'sync_lock harus dilepas setelah sinkronisasi selesai.');

        $cleanupCalls = array_values(array_filter(
            $redis->calls,
            static fn (array $c): bool => $c['method'] === 'zRemRangeByScore' && ($c['args'][0] ?? null) === 'active_sessions'
        ));
        $this->assertCount(1, $cleanupCalls, 'zRemRangeByScore active_sessions harus dipanggil tepat 1x di dalam lock.');
    }

    public function testFrontendConfigPollingStructureAndLegacyFlatKeys(): void
    {
        $expected = [
            'keep_alive_student_ms'       => 30000,
            'exam_fallback_status_ms'     => 4000,
            'exam_fallback_sync_ms'       => 12000,
            'queue_poll_ms'               => 2000,
            'access_request_poll_ms'      => 2500,
            'student_exams_poll_ms'       => 8000,
            'keep_alive_staff_ms'         => 30000,
            'access_request_dashboard_ms' => 4000,
            'access_request_default_ms'   => 8000,
            'proctor_live_fallback_ms'    => 4000,
            'proctor_periodic_resync_ms'  => 20000,
            'kiosk_live_poll_ms'          => 4000,
            'kiosk_outage_poll_ms'        => 30000,
            'kiosk_online_fresh_ms'       => PresencePolicy::KIOSK_ONLINE_FRESH_SECONDS * 1000,
            'kiosk_stale_fresh_ms'        => PresencePolicy::KIOSK_STALE_FRESH_SECONDS * 1000,
            'hidden_ms'                   => 180000,
            'idle_after_ms'               => 120000,
        ];

        $defaults = FrontendConfig::pollingDefaults();
        $this->assertSame($expected, $defaults);

        // Uji FrontendConfig::get() penuh menggunakan SQLite in-memory agar tidak bergantung pada MariaDB
        $ref = new ReflectionClass(FrontendConfig::class);
        $cacheProp = $ref->getProperty('cache');
        $cacheProp->setValue(null, null);

        $sqliteConn = DatabaseConfig::connect([
            'DBDriver' => 'SQLite3',
            'database' => ':memory:',
            'DBDebug'  => true,
        ], false);
        $sqliteConn->query('CREATE TABLE settings (id INTEGER PRIMARY KEY AUTOINCREMENT, `key` TEXT UNIQUE, `value` TEXT)');

        $dbRef   = new ReflectionClass(DatabaseConfig::class);
        $insProp = $dbRef->getProperty('instances');
        $prevInstances = $insProp->getValue();
        $dbConfig = config('Database');
        $prevGroup = $dbConfig->defaultGroup;

        try {
            $insProp->setValue(null, ['default' => $sqliteConn, 'tests' => $sqliteConn]);
            $dbConfig->defaultGroup = 'default';

            $cfg = FrontendConfig::get();

            $this->assertArrayHasKey('polling', $cfg);
            $this->assertSame($expected, $cfg['polling']);

            // Key flat lama tetap dipertahankan untuk kompatibilitas file HTML statis lama
            $this->assertSame(30000, $cfg['keep_alive_ms'] ?? null);
            $this->assertSame(2000, $cfg['queue_poll_ms'] ?? null);
            $this->assertSame(4000, $cfg['proctor_poll_ms'] ?? null);
        } finally {
            $cacheProp->setValue(null, null);
            $insProp->setValue(null, $prevInstances);
            $dbConfig->defaultGroup = $prevGroup;
            $sqliteConn->close();
        }
    }

    public function testFiltersExcludeApiFromSecureHeadersAndNginxHasApiBlock(): void
    {
        $filtersConfig = new FiltersConfig();
        $afterGlobals  = $filtersConfig->globals['after'] ?? [];

        $this->assertArrayHasKey('secureheaders', $afterGlobals);
        $this->assertContains('api/*', $afterGlobals['secureheaders']['except'] ?? []);
        $this->assertContains('csrfheader', $afterGlobals);

        // Verifikasi FilterRunner CI4 benar-benar mengecualikan secureheaders pada api/keep-alive
        $apiReq = new IncomingRequest(
            new AppConfig(),
            new URI('http://localhost/api/keep-alive'),
            null,
            new UserAgent()
        );
        $apiReq->setMethod('post');
        $apiRunner = new FilterRunner($filtersConfig, $apiReq, Services::response());
        $apiRunner->initialize('api/keep-alive');
        $apiAfter = $apiRunner->getFilters()['after'] ?? [];

        $this->assertNotContains('secureheaders', $apiAfter, '/api/keep-alive tidak boleh menjalankan filter secureheaders penuh.');
        $this->assertContains('csrfheader', $apiAfter, '/api/keep-alive harus tetap menjalankan csrfheader.');

        // Halaman HTML biasa tetap menjalankan secureheaders
        $htmlReq = new IncomingRequest(
            new AppConfig(),
            new URI('http://localhost/student/dashboard'),
            null,
            new UserAgent()
        );
        $htmlReq->setMethod('get');
        $htmlRunner = new FilterRunner($filtersConfig, $htmlReq, Services::response());
        $htmlRunner->initialize('student/dashboard');
        $htmlAfter = $htmlRunner->getFilters()['after'] ?? [];

        $this->assertContains('secureheaders', $htmlAfter, 'Halaman HTML harus tetap menjalankan secureheaders.');

        // Verifikasi konfigurasi Nginx untuk location ^~ /api/
        $nginxConfPath = dirname(ROOTPATH) . '/docker/nginx/default.conf';
        $this->assertFileExists($nginxConfPath);
        $nginxConf = (string) file_get_contents($nginxConfPath);

        $this->assertMatchesRegularExpression('/location \^~ \/api\/\s*\{(.*?)\n    \}/s', $nginxConf);
        preg_match('/location \^~ \/api\/\s*\{(.*?)\n    \}/s', $nginxConf, $m);
        $apiBlock = $m[1] ?? '';

        $this->assertStringContainsString('.maintenance_deps', $apiBlock);
        $this->assertStringContainsString('.maintenance_manual', $apiBlock);
        $this->assertStringContainsString('X-Content-Type-Options "nosniff" always', $apiBlock);
        $this->assertStringContainsString("Content-Security-Policy \"default-src 'none'\" always", $apiBlock);
        $this->assertStringContainsString('Referrer-Policy "strict-origin-when-cross-origin" always', $apiBlock);
        $this->assertStringContainsString('fastcgi_pass php:9000;', $apiBlock);
    }

    public function testCsrfFiltersPreserveBinaryProtobufRequestBody(): void
    {
        $security = Services::security(null, false);
        Services::injectMock('security', $security);
        $csrfHash = $security->getHash();
        $this->assertNotEmpty($csrfHash);

        $rawBytes = ProtoSchema::encode('ExamInitRequest', ['test_id' => 6]);
        $this->assertSame("\x08\x06", $rawBytes);

        // 1) KioskOriginCsrfFilter (/api/exam/init pada jalur web dengan X-CSRF-TOKEN)
        $apiReq = new IncomingRequest(
            new AppConfig(),
            new URI('http://localhost/api/exam/init'),
            $rawBytes,
            new UserAgent()
        );
        $apiReq->setMethod('POST');
        $apiReq->setHeader('Content-Type', 'application/x-protobuf');
        $apiReq->setHeader('Accept', 'application/x-protobuf');
        $apiReq->setHeader('X-CSRF-TOKEN', $csrfHash);

        $kioskCsrf = new \App\Filters\KioskOriginCsrfFilter();
        $res1      = $kioskCsrf->before($apiReq);
        $this->assertNull($res1, 'KioskOriginCsrfFilter harus meloloskan token CSRF valid.');
        $this->assertSame($rawBytes, $apiReq->getBody(), 'Body biner Protobuf tidak boleh diubah menjadi urlencoded oleh CSRF verify.');
        $decoded1 = \App\Libraries\Protobuf\ProtoHttp::decodeRequest($apiReq, 'ExamInitRequest');
        $this->assertSame(6, $decoded1['test_id'] ?? null);

        // 2) ProtoSafeCsrfFilter (alias global `csrf`, mis. /student/exam/autosave & /proctor/live/*)
        $freshHash = $security->getHash();
        $webReq    = new IncomingRequest(
            new AppConfig(),
            new URI('http://localhost/student/exam/autosave'),
            $rawBytes,
            new UserAgent()
        );
        $webReq->setMethod('POST');
        $webReq->setHeader('Content-Type', 'application/x-protobuf');
        $webReq->setHeader('Accept', 'application/x-protobuf');
        $webReq->setHeader('X-CSRF-TOKEN', $freshHash);

        $protoCsrf = new \App\Filters\ProtoSafeCsrfFilter();
        $res2      = $protoCsrf->before($webReq);
        $this->assertNull($res2, 'ProtoSafeCsrfFilter harus meloloskan token CSRF valid.');
        $this->assertSame($rawBytes, $webReq->getBody(), 'Body biner Protobuf tidak boleh rusak setelah ProtoSafeCsrfFilter.');
        $decoded2 = \App\Libraries\Protobuf\ProtoHttp::decodeRequest($webReq, 'ExamInitRequest');
        $this->assertSame(6, $decoded2['test_id'] ?? null);

        // 3) Token CSRF tidak valid -> ProtoSafeCsrfFilter mengembalikan 403 ErrorResponse Protobuf
        $badReq = new IncomingRequest(
            new AppConfig(),
            new URI('http://localhost/student/exam/autosave'),
            $rawBytes,
            new UserAgent()
        );
        $badReq->setMethod('POST');
        $badReq->setHeader('Content-Type', 'application/x-protobuf');
        $badReq->setHeader('Accept', 'application/x-protobuf');
        $badReq->setHeader('X-CSRF-TOKEN', 'invalid-token');

        $res3 = $protoCsrf->before($badReq);
        $this->assertNotNull($res3);
        $this->assertSame(403, $res3->getStatusCode());
        $this->assertStringContainsString('application/x-protobuf', strtolower($res3->getHeaderLine('Content-Type')));
        $errBody = ProtoSchema::decode('ErrorResponse', (string) $res3->getBody());
        $this->assertSame('error', $errBody['status'] ?? null);
    }
}
