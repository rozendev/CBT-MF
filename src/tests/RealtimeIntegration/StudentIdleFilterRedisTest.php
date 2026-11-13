<?php

namespace Tests\RealtimeIntegration;

use App\Filters\MultiLoginFilter;
use App\Filters\SessionGuardFilter;
use App\Libraries\RedisClient;
use App\Libraries\SessionInvalidation;
use App\Libraries\SessionTakeover;
use App\Libraries\StudentIdleSession;
use App\Libraries\WebSocketToken;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\HTTP\URI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\Test\CIUnitTestCase;
use Config\App;
use Config\Services;

final class StudentIdleFilterRedisTest extends CIUnitTestCase
{
    private const TEST_USER_ID    = 990001;
    private const TEST_ATTEMPT_ID = 990021;
    private const TEST_TEST_ID    = 990005;

    private ?object $redis = null;

    protected function setUp(): void
    {
        parent::setUp();
        RedisClient::reset();
        $this->redis = RedisClient::getInstance();
        if ($this->redis === null) {
            $requireRedis = ($_ENV['REQUIRE_REDIS_INTEGRATION'] ?? getenv('REQUIRE_REDIS_INTEGRATION')) === '1';
            if ($requireRedis) {
                $cfg = \App\Libraries\RedisConnectionConfig::fromEnvironment();
                $this->fail("Redis server wajib terjangkau untuk pengujian integrasi ({$cfg->host}:{$cfg->port}).");
            }
            $this->markTestSkipped('Redis server tidak terjangkau untuk pengujian integrasi Lua.');
        }

        $this->cleanupRedisArtifacts();
        service('cache')->save('setting_maintenance_mode', '0', 120);
        service('cache')->save('setting_prevent_multi_login', '1', 120);
        $this->seedAuthState(self::TEST_USER_ID, 1, 1, 1, 'siswa');
    }

    protected function tearDown(): void
    {
        $this->cleanupRedisArtifacts();
        service('cache')->delete('setting_maintenance_mode');
        service('cache')->delete('setting_prevent_multi_login');
        Services::resetSingle('session');
        Services::resetSingle('response');
        Services::resetSingle('superglobals');
        RedisClient::reset();
        parent::tearDown();
    }

    private function cleanupRedisArtifacts(): void
    {
        if ($this->redis === null) {
            return;
        }

        WebSocketToken::revokeAllForUser(self::TEST_USER_ID, $this->redis, false);
        WebSocketToken::revokeAttemptToken(self::TEST_ATTEMPT_ID, $this->redis, false);

        $this->redis->del(
            StudentIdleSession::idleKey(self::TEST_USER_ID),
            'user_login_token:' . self::TEST_USER_ID,
            SessionTakeover::deviceKey(self::TEST_USER_ID),
            SessionInvalidation::stateKey(self::TEST_USER_ID),
            StudentIdleSession::expiryIdemKey(self::TEST_USER_ID, 'L1'),
            StudentIdleSession::expiryIdemKey(self::TEST_USER_ID, 'L2'),
            StudentIdleSession::boundaryIdemKey(self::TEST_USER_ID, 'L1', 'idem-poll-1'),
            StudentIdleSession::boundaryIdemKey(self::TEST_USER_ID, 'L1', 'idem-ban-check')
        );
        $this->redis->zRem('active_sessions', (string) self::TEST_USER_ID);
        $this->redis->zRem('login_queue', (string) self::TEST_USER_ID);
    }

    private function seedAuthState(int $userId, int $authVer, int $credVer, int $isActive, string $role): void
    {
        $this->redis->setex(
            SessionInvalidation::stateKey($userId),
            300,
            (string) json_encode([
                'auth_version'        => $authVer,
                'cred_version'        => $credVer,
                'cred_grace_until_ts' => null,
                'is_active'           => $isActive,
                'role'                => $role,
            ])
        );
    }

    /**
     * @param array<string, mixed> $initial
     */
    private function injectArraySession(array $initial): object
    {
        $session = new class ($initial) {
            public bool $destroyed = false;

            /** @var array<string, mixed> */
            public array $data;

            /** @var array<string, mixed> */
            public array $flashdata = [];

            /** @param array<string, mixed> $initial */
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

            public function set($key, $value = null): void
            {
                if (is_array($key)) {
                    foreach ($key as $k => $v) {
                        $this->data[$k] = $v;
                    }
                    return;
                }
                $this->data[(string) $key] = $value;
            }

            public function setFlashdata($data, $value = null): void
            {
                if (is_array($data)) {
                    foreach ($data as $k => $v) {
                        $this->flashdata[$k] = $v;
                    }
                    return;
                }
                $this->flashdata[(string) $data] = $value;
            }

            public function getFlashdata(?string $key = null): mixed
            {
                if ($key === null) {
                    return $this->flashdata;
                }
                return $this->flashdata[$key] ?? null;
            }

            public function destroy(): void
            {
                $this->destroyed = true;
                $this->data      = [];
            }
        };

        Services::injectMock('session', $session);
        return $session;
    }

    /**
     * @param array<string, string> $headers
     */
    private function makeRequest(string $method, string $path, array $headers = []): IncomingRequest
    {
        $server = ['REQUEST_METHOD' => strtoupper($method)];
        foreach ($headers as $name => $val) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $val;
        }
        service('superglobals')->setServerArray($server);

        $request = new IncomingRequest(
            new App(),
            new URI('http://localhost/' . ltrim($path, '/')),
            null,
            new UserAgent()
        );
        foreach ($headers as $name => $val) {
            $request->setHeader($name, $val);
        }

        return $request;
    }

    public function testRealRedisLuaIdleTtlAndIdempotencyBoundary(): void
    {
        $uid = self::TEST_USER_ID;
        $t0  = 1_700_000_000;

        $this->assertTrue(StudentIdleSession::initialize($this->redis, $uid, 'L1', $t0));
        $this->redis->setex("user_login_token:{$uid}", 120, 'L1');
        $this->redis->setex(SessionTakeover::deviceKey($uid), 120, 'dev1');

        // 1. Passive polling tidak memperpanjang TTL atau last_active_at
        $passive = StudentIdleSession::evaluateAndApply($this->redis, $uid, 'L1', 'api/exam/status/21', $t0 + 600);
        $this->assertSame(StudentIdleSession::STATUS_VALID_PASSIVE, $passive['status']);
        $this->assertSame($t0, $passive['last_active_at']);
        $this->assertLessThanOrEqual(120, $this->redis->ttl("user_login_token:{$uid}"));

        // 2. Autosave nyata memperpanjang TTL dan menggeser expires_at +1800
        $active = StudentIdleSession::evaluateAndApply($this->redis, $uid, 'L1', 'api/exam/autosave', $t0 + 600);
        $this->assertSame(StudentIdleSession::STATUS_VALID_ACTIVE, $active['status']);
        $this->assertSame($t0 + 600, $active['last_active_at']);
        $this->assertSame($t0 + 2400, $active['expires_at']);
        $this->assertGreaterThan(1700, $this->redis->ttl("user_login_token:{$uid}"));
        $this->assertGreaterThan(1700, $this->redis->ttl(SessionTakeover::deviceKey($uid)));

        // 3. Batas >= 1800 detik memicu cleanup idempoten tepat sekali
        $first = StudentIdleSession::evaluateAndApply(
            $this->redis,
            $uid,
            'L1',
            'api/exam/status/21',
            $t0 + 2400,
            'idem-poll-1'
        );
        $this->assertSame(StudentIdleSession::STATUS_EXPIRED_FIRST, $first['status']);
        $this->assertFalse($this->redis->get("user_login_token:{$uid}"));
        $this->assertFalse($this->redis->get(SessionTakeover::deviceKey($uid)));
        $this->assertNotFalse($this->redis->get(StudentIdleSession::expiryIdemKey($uid, 'L1')));

        // 4. Retry dengan X-Idempotency-Key yang sama maupun request bertabrakan mendapat cached expiry
        $replay = StudentIdleSession::evaluateAndApply(
            $this->redis,
            $uid,
            'L1',
            'api/exam/status/21',
            $t0 + 2401,
            'idem-poll-1'
        );
        $this->assertSame(StudentIdleSession::STATUS_EXPIRED_CACHED, $replay['status']);

        $collide = StudentIdleSession::evaluateAndApply(
            $this->redis,
            $uid,
            'L1',
            'api/exam/auto-sync',
            $t0 + 2401
        );
        $this->assertSame(StudentIdleSession::STATUS_EXPIRED_CACHED, $collide['status']);

        // 5. Non-destruktif terhadap sesi login baru L2
        $this->assertTrue(StudentIdleSession::initialize($this->redis, $uid, 'L2', $t0 + 2405));
        $this->redis->setex("user_login_token:{$uid}", 1800, 'L2');

        $stale = StudentIdleSession::evaluateAndApply($this->redis, $uid, 'L1', 'api/exam/autosave', $t0 + 2410);
        $this->assertSame(StudentIdleSession::STATUS_SUPERSEDED, $stale['status']);
        $this->assertFalse(StudentIdleSession::clearIfOwned($this->redis, $uid, 'L1', $t0 + 2410));
        $this->assertSame('L2', $this->redis->get("user_login_token:{$uid}"));
    }

    public function testBoundaryReplayCannotBypassBanOrTakeover(): void
    {
        $uid = self::TEST_USER_ID;
        $t0  = 1_700_000_000;

        StudentIdleSession::initialize($this->redis, $uid, 'L1', $t0);
        $this->redis->setex("user_login_token:{$uid}", 1800, 'L1');

        $ok = StudentIdleSession::evaluateAndApply($this->redis, $uid, 'L1', 'api/exam/autosave', $t0 + 100, 'idem-ban-check');
        $this->assertSame(StudentIdleSession::STATUS_VALID_ACTIVE, $ok['status']);

        // Admin memblokir akun tepat sesudah request aktif pertama sukses
        $this->redis->setex("user_login_token:{$uid}", 3600, 'BANNED');

        $replayed = StudentIdleSession::evaluateAndApply($this->redis, $uid, 'L1', 'api/exam/autosave', $t0 + 102, 'idem-ban-check');
        $this->assertSame(StudentIdleSession::STATUS_SUPERSEDED, $replayed['status']);
        $this->assertSame('banned', $replayed['reason']);
    }

    public function testMultiLoginFilterPassiveVsActiveAndLazyExpiryWithWsRevocation(): void
    {
        $uid = self::TEST_USER_ID;
        $now = time();

        StudentIdleSession::initialize($this->redis, $uid, 'L1', $now - 600);
        $this->redis->setex("user_login_token:{$uid}", 120, 'L1');
        $this->redis->setex(SessionTakeover::deviceKey($uid), 120, 'dev1');

        $wsToken = WebSocketToken::issueStudentToken(
            $uid,
            self::TEST_ATTEMPT_ID,
            self::TEST_TEST_ID,
            1,
            $this->redis,
            false,
            'L1'
        );

        $session = $this->injectArraySession([
            'logged_in'      => true,
            'user_id'        => $uid,
            'role'           => 'siswa',
            'login_token'    => 'L1',
            'last_active_at' => $now - 600,
        ]);

        $filter = new MultiLoginFilter();

        // Passive routes (polling & keep-alive & queue ping) tidak memperpanjang TTL
        foreach (['api/exam/status/21', 'api/keep-alive', 'queue/ping'] as $passivePath) {
            $res = $filter->before($this->makeRequest('GET', $passivePath, ['Accept' => 'application/json']));
            $this->assertNull($res);
            $this->assertLessThanOrEqual(120, $this->redis->ttl("user_login_token:{$uid}"));
            $this->assertSame($now - 600, $session->get('last_active_at'));
        }

        // Autosave dan auto-sync (web + API) memperpanjang TTL ke 1800 detik
        foreach (['api/exam/autosave', 'api/exam/auto-sync', 'student/exam/auto-sync'] as $activePath) {
            $res = $filter->before($this->makeRequest('POST', $activePath, ['X-Requested-With' => 'XMLHttpRequest']));
            $this->assertNull($res);
            $this->assertGreaterThan(1700, $this->redis->ttl("user_login_token:{$uid}"));
            $this->assertGreaterThanOrEqual($now, $session->get('last_active_at'));
        }

        // Simulasikan 30 menit berlalu tanpa aktivitas (backdate idle state ke masa lalu)
        $this->redis->setex(StudentIdleSession::idleKey($uid), 3600, (string) json_encode([
            'login_token'       => 'L1',
            'last_active_at'    => $now - 1805,
            'expires_at'        => $now - 5,
            'revoked_at'        => null,
            'revocation_reason' => null,
        ]));

        $deniedPoll = $filter->before($this->makeRequest('GET', 'api/exam/status/21', ['Accept' => 'application/json']));
        $this->assertInstanceOf(ResponseInterface::class, $deniedPoll);
        $this->assertSame(401, $deniedPoll->getStatusCode());
        $body = json_decode((string) $deniedPoll->getBody(), true);
        $this->assertSame('logout', $body['action'] ?? null);
        $this->assertSame('idle_timeout', $body['reason'] ?? null);
        $this->assertTrue($session->destroyed);

        // Token WS student ikut dicabut oleh filter saat TTL habis
        $this->assertFalse($this->redis->get(WebSocketToken::studentTokenKey($wsToken)));
        $this->assertFalse($this->redis->get("user_login_token:{$uid}"));

        // Request bertabrakan dari kiosk-bundle juga ditolak dengan 401 JSON (bukan redirect)
        Services::resetSingle('response');
        $kioskSession = $this->injectArraySession([
            'logged_in'   => true,
            'user_id'     => $uid,
            'role'        => 'siswa',
            'login_token' => 'L1',
        ]);
        $kioskDenied = $filter->before($this->makeRequest('GET', 'student/exam/take/5', ['X-Requested-With' => 'kiosk-bundle']));
        $this->assertInstanceOf(ResponseInterface::class, $kioskDenied);
        $this->assertSame(401, $kioskDenied->getStatusCode());
        $this->assertTrue($kioskSession->destroyed);

        // Permintaan HTML biasa mendapat redirect ke /login
        Services::resetSingle('response');
        $htmlSession = $this->injectArraySession([
            'logged_in'   => true,
            'user_id'     => $uid,
            'role'        => 'siswa',
            'login_token' => 'L1',
        ]);
        $htmlDenied = $filter->before($this->makeRequest('GET', 'student/dashboard'));
        $this->assertInstanceOf(RedirectResponse::class, $htmlDenied);
        $this->assertTrue($htmlSession->destroyed);
        $this->assertIsString($htmlSession->getFlashdata('error'));
    }

    public function testMultiLoginDisabledStillEnforcesIdleAndAdminBypasses(): void
    {
        $uid = self::TEST_USER_ID;
        $now = time();
        service('cache')->save('setting_prevent_multi_login', '0', 120);

        // Redis dikuasai L2, sementara Tab A membawa L1 yang sudah idle 31 menit
        StudentIdleSession::initialize($this->redis, $uid, 'L2', $now);
        $this->redis->setex("user_login_token:{$uid}", 1800, 'L2');

        $filter = new MultiLoginFilter();

        $activeTabA = $this->injectArraySession([
            'logged_in'      => true,
            'user_id'        => $uid,
            'role'           => 'siswa',
            'login_token'    => 'L1',
            'last_active_at' => $now - 60,
        ]);
        $this->assertNull($filter->before($this->makeRequest('GET', 'api/exam/status/21', ['Accept' => 'application/json'])));
        $this->assertFalse($activeTabA->destroyed);

        $idleTabA = $this->injectArraySession([
            'logged_in'      => true,
            'user_id'        => $uid,
            'role'           => 'siswa',
            'login_token'    => 'L1',
            'last_active_at' => $now - 1805,
        ]);
        $deniedTabA = $filter->before($this->makeRequest('POST', 'api/exam/auto-sync', ['Accept' => 'application/json']));
        $this->assertInstanceOf(ResponseInterface::class, $deniedTabA);
        $this->assertSame(401, $deniedTabA->getStatusCode());
        $this->assertTrue($idleTabA->destroyed);
        // L2 tetap utuh di Redis
        $this->assertSame('L2', $this->redis->get("user_login_token:{$uid}"));

        // Admin tetap bebas batas idle siswa
        Services::resetSingle('response');
        $adminSession = $this->injectArraySession([
            'logged_in'      => true,
            'user_id'        => $uid,
            'role'           => 'admin',
            'login_token'    => 'ADM1',
            'last_active_at' => $now - 99999,
        ]);
        $this->assertNull($filter->before($this->makeRequest('GET', 'admin/dashboard')));
        $this->assertFalse($adminSession->destroyed);
    }

    public function testSessionGuardFilterRevokesOwnedWsTokenAndIdleState(): void
    {
        $uid = self::TEST_USER_ID;
        $now = time();

        StudentIdleSession::initialize($this->redis, $uid, 'L1', $now);
        $this->redis->setex("user_login_token:{$uid}", 1800, 'L1');
        $wsToken = WebSocketToken::issueStudentToken(
            $uid,
            self::TEST_ATTEMPT_ID,
            self::TEST_TEST_ID,
            1,
            $this->redis,
            false,
            'L1'
        );

        // Naikkan auth_version di Redis (mis. password/role diubah admin)
        $this->seedAuthState($uid, 2, 1, 1, 'siswa');

        $session = $this->injectArraySession([
            'logged_in'    => true,
            'user_id'      => $uid,
            'role'         => 'siswa',
            'auth_version' => 1,
            'cred_version' => 1,
            'login_token'  => 'L1',
        ]);

        $guard = new SessionGuardFilter();
        $res   = $guard->before($this->makeRequest('GET', 'api/exam/status/21', ['Accept' => 'application/json']));

        $this->assertInstanceOf(ResponseInterface::class, $res);
        $this->assertSame(401, $res->getStatusCode());
        $this->assertTrue($session->destroyed);
        $this->assertFalse($this->redis->get("user_login_token:{$uid}"));
        $this->assertFalse($this->redis->get(WebSocketToken::studentTokenKey($wsToken)));

        $stateAfter = StudentIdleSession::parseIdleStateJson($this->redis->get(StudentIdleSession::idleKey($uid)));
        $this->assertNotNull($stateAfter);
        $this->assertNotNull($stateAfter['revoked_at']);
    }
}
