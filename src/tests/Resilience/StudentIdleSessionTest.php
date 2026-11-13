<?php

namespace Tests\Resilience;

use App\Libraries\SessionTakeover;
use App\Libraries\StudentIdleSession;
use PHPUnit\Framework\TestCase;

final class IdleInMemoryRedisStub
{
    /** @var array<string, string> */
    public array $kv = [];

    /** @var array<string, int> */
    public array $ttls = [];

    /** @var int */
    public int $delCalls = 0;

    /** @var int */
    public int $expireCalls = 0;

    public function get(string $key): string|false
    {
        return array_key_exists($key, $this->kv) ? $this->kv[$key] : false;
    }

    public function set(string $key, string $value, array $options = []): bool
    {
        $isNx = in_array('nx', $options, true) || in_array('NX', $options, true);
        if ($isNx && array_key_exists($key, $this->kv)) {
            return false;
        }
        $this->kv[$key] = $value;
        if (isset($options['ex'])) {
            $this->ttls[$key] = (int) $options['ex'];
        }
        return true;
    }

    public function setex(string $key, int $ttl, string $value): bool
    {
        $this->kv[$key]   = $value;
        $this->ttls[$key] = $ttl;
        return true;
    }

    public function expire(string $key, int $ttl): bool
    {
        $this->expireCalls++;
        if (!array_key_exists($key, $this->kv)) {
            return false;
        }
        $this->ttls[$key] = $ttl;
        return true;
    }

    public function del(string ...$keys): int
    {
        $this->delCalls++;
        $deleted = 0;
        foreach ($keys as $key) {
            if (array_key_exists($key, $this->kv)) {
                unset($this->kv[$key], $this->ttls[$key]);
                $deleted++;
            }
        }
        return $deleted;
    }
}

final class StudentIdleSessionTest extends TestCase
{
    public function testIdleTtlIsThirtyMinutesAndPassiveRoutesIdentifiedAccurately(): void
    {
        $this->assertSame(1800, StudentIdleSession::IDLE_TTL_SECONDS);

        foreach ([
            'api/exam/status/1',
            '/api/exam/status/999',
            'api/keep-alive',
            '/api/keep-alive',
            'queue/ping',
            '/queue/ping',
        ] as $passive) {
            $this->assertTrue(StudentIdleSession::isPassivePath($passive), "Expected passive path: {$passive}");
        }

        foreach ([
            'api/exam/autosave',
            '/api/exam/auto-sync',
            'student/exam/autosave',
            'student/exam/auto-sync',
            'api/exam/init',
            'api/exam/start',
            'api/exam/finish',
            'api/exam/check-score',
            'api/exam/report-cheat',
            'student/exam/take/5',
            'student/dashboard',
        ] as $active) {
            $this->assertFalse(StudentIdleSession::isPassivePath($active), "Expected active path: {$active}");
        }
    }

    public function testPassivePollingDoesNotExtendIdleTtlAndExpiresAtThirtyMinutes(): void
    {
        $redis  = new IdleInMemoryRedisStub();
        $userId = 42;
        $token  = 'tok_aabbccddeeff00112233445566778899';
        $t0     = 1_700_000_000;

        $redis->setex("user_login_token:{$userId}", StudentIdleSession::IDLE_TTL_SECONDS, $token);
        $redis->setex(SessionTakeover::deviceKey($userId), StudentIdleSession::IDLE_TTL_SECONDS, 'dev-kiosk-1');
        StudentIdleSession::initialize($redis, $userId, $token, $t0);

        $initialExpiresAt = $t0 + 1800;
        $this->assertSame($initialExpiresAt, json_decode($redis->kv[StudentIdleSession::idleKey($userId)], true)['expires_at']);

        // Track expire calls after init
        $redis->expireCalls = 0;

        // Simulate polling requests before 30m (must NOT extend idle state or login token TTL)
        foreach ([$t0 + 600, $t0 + 1200, $t0 + 1799] as $pollTs) {
            $redis->ttls["user_login_token:{$userId}"] = 999; // sentinel to detect unwanted expire() reset
            $decision = StudentIdleSession::evaluateAndApply($redis, $userId, $token, 'api/exam/status/21', $pollTs);

            $this->assertSame(StudentIdleSession::STATUS_VALID_PASSIVE, $decision['status']);
            $this->assertSame(0, $redis->expireCalls, 'Passive polling must NOT extend login token or device TTL');
            $this->assertSame(999, $redis->ttls["user_login_token:{$userId}"]);
            $state = json_decode($redis->kv[StudentIdleSession::idleKey($userId)], true);
            $this->assertSame($initialExpiresAt, $state['expires_at']);
            $this->assertSame($t0, $state['last_active_at']);
        }

        // At exact 30m mark (t0 + 1800), passive polling triggers idempotent invalidation
        $expired = StudentIdleSession::evaluateAndApply($redis, $userId, $token, 'api/exam/status/21', $t0 + 1800);
        $this->assertSame(StudentIdleSession::STATUS_EXPIRED_FIRST, $expired['status']);
        $this->assertFalse($redis->get("user_login_token:{$userId}"));
        $this->assertFalse($redis->get(SessionTakeover::deviceKey($userId)));
        $this->assertNotFalse($redis->get(StudentIdleSession::expiryIdemKey($userId, $token)));
    }

    public function testActiveAutosaveAndAutoSyncExtendTtlAcrossLongExamAndExpireAfterIdle(): void
    {
        $redis  = new IdleInMemoryRedisStub();
        $userId = 43;
        $token  = 'tok_11111111222222223333333344444444';
        $t0     = 1_700_000_000;

        $redis->setex("user_login_token:{$userId}", StudentIdleSession::IDLE_TTL_SECONDS, $token);
        $redis->setex(SessionTakeover::deviceKey($userId), StudentIdleSession::IDLE_TTL_SECONDS, 'dev-kiosk-2');
        StudentIdleSession::initialize($redis, $userId, $token, $t0);

        // At +25 minutes: autosave extends window to +55 minutes
        $t1 = $t0 + 1500;
        $r1 = StudentIdleSession::evaluateAndApply($redis, $userId, $token, 'api/exam/autosave', $t1);
        $this->assertSame(StudentIdleSession::STATUS_VALID_ACTIVE, $r1['status']);
        $this->assertSame($t1 + 1800, $r1['expires_at']);
        $this->assertSame(StudentIdleSession::IDLE_TTL_SECONDS, $redis->ttls["user_login_token:{$userId}"]);
        $this->assertSame(StudentIdleSession::IDLE_TTL_SECONDS, $redis->ttls[SessionTakeover::deviceKey($userId)]);

        // At +50 minutes (25m after autosave): auto-sync extends again to +80 minutes
        $t2 = $t1 + 1500;
        $r2 = StudentIdleSession::evaluateAndApply($redis, $userId, $token, 'student/exam/auto-sync', $t2);
        $this->assertSame(StudentIdleSession::STATUS_VALID_ACTIVE, $r2['status']);
        $this->assertSame($t2 + 1800, $r2['expires_at']);

        // Passive polling at +70m stays valid (does not shift +80m expiry)
        $r3 = StudentIdleSession::evaluateAndApply($redis, $userId, $token, 'api/exam/status/21', $t2 + 1200);
        $this->assertSame(StudentIdleSession::STATUS_VALID_PASSIVE, $r3['status']);
        $this->assertSame($t2 + 1800, $r3['expires_at']);

        // Wait >30m without real activity (now at +80m01s): autosave must be rejected and invalidate session
        $tExpired = $t2 + 1801;
        $r4 = StudentIdleSession::evaluateAndApply($redis, $userId, $token, 'api/exam/autosave', $tExpired);
        $this->assertSame(StudentIdleSession::STATUS_EXPIRED_FIRST, $r4['status']);
        $this->assertFalse($redis->get("user_login_token:{$userId}"));
    }

    public function testConcurrentCollisionsAtExpiryAreDeduplicatedByIdempotencyKey(): void
    {
        $redis  = new IdleInMemoryRedisStub();
        $userId = 44;
        $token  = 'tok_race_aaaa1111bbbb2222cccc3333dddd';
        $t0     = 1_700_000_000;

        $redis->setex("user_login_token:{$userId}", StudentIdleSession::IDLE_TTL_SECONDS, $token);
        $redis->setex(SessionTakeover::deviceKey($userId), StudentIdleSession::IDLE_TTL_SECONDS, 'dev-race');
        StudentIdleSession::initialize($redis, $userId, $token, $t0);

        $tExpired = $t0 + 1805;

        // Caller 1: polling arrives at expiry
        $first = StudentIdleSession::evaluateAndApply($redis, $userId, $token, 'api/exam/status/5', $tExpired);
        $this->assertSame(StudentIdleSession::STATUS_EXPIRED_FIRST, $first['status']);
        $delCallsAfterFirst = $redis->delCalls;

        // Caller 2: autosave arrives right alongside polling -> sees idempotency key, does NOT re-delete keys
        $second = StudentIdleSession::evaluateAndApply($redis, $userId, $token, 'api/exam/autosave', $tExpired);
        $this->assertSame(StudentIdleSession::STATUS_EXPIRED_CACHED, $second['status']);
        $this->assertSame($delCallsAfterFirst, $redis->delCalls, 'Cached expiry must not run destructive Redis DEL again');

        // Caller 3: auto-sync arrives right alongside -> also EXPIRED_CACHED
        $third = StudentIdleSession::evaluateAndApply($redis, $userId, $token, 'api/exam/auto-sync', $tExpired);
        $this->assertSame(StudentIdleSession::STATUS_EXPIRED_CACHED, $third['status']);
        $this->assertSame($delCallsAfterFirst, $redis->delCalls);
    }

    public function testRenewRightBeforeDeadlineFollowedByPollingIsNonDestructive(): void
    {
        $redis  = new IdleInMemoryRedisStub();
        $userId = 45;
        $token  = 'tok_boundary_555566667777888899990000';
        $t0     = 1_700_000_000;

        $redis->setex("user_login_token:{$userId}", StudentIdleSession::IDLE_TTL_SECONDS, $token);
        StudentIdleSession::initialize($redis, $userId, $token, $t0);

        // Autosave lands 1 second before 30m cutoff -> extends window
        $renew = StudentIdleSession::evaluateAndApply($redis, $userId, $token, 'api/exam/autosave', $t0 + 1799);
        $this->assertSame(StudentIdleSession::STATUS_VALID_ACTIVE, $renew['status']);

        // Polling lands 1 second later at t0 + 1800 -> must observe renewed window and stay valid
        $poll = StudentIdleSession::evaluateAndApply($redis, $userId, $token, 'api/exam/status/5', $t0 + 1800);
        $this->assertSame(StudentIdleSession::STATUS_VALID_PASSIVE, $poll['status']);
        $this->assertSame($token, $redis->get("user_login_token:{$userId}"));
    }

    public function testStaleExpiryOrClearNeverDestroysNewerLoginSession(): void
    {
        $redis    = new IdleInMemoryRedisStub();
        $userId   = 46;
        $oldToken = 'tok_old_1111111111111111111111111111';
        $newToken = 'tok_new_2222222222222222222222222222';
        $t0       = 1_700_000_000;

        // New login L2 is currently active
        $redis->setex("user_login_token:{$userId}", StudentIdleSession::IDLE_TTL_SECONDS, $newToken);
        $redis->setex(SessionTakeover::deviceKey($userId), StudentIdleSession::IDLE_TTL_SECONDS, 'dev-new');
        StudentIdleSession::initialize($redis, $userId, $newToken, $t0 + 1900);

        // Delayed request or logout still holding oldToken arrives
        $decision = StudentIdleSession::evaluateAndApply($redis, $userId, $oldToken, 'api/exam/auto-sync', $t0 + 1905);
        $this->assertSame(StudentIdleSession::STATUS_SUPERSEDED, $decision['status']);

        // Newer session keys MUST remain intact
        $this->assertSame($newToken, $redis->get("user_login_token:{$userId}"));
        $this->assertSame('dev-new', $redis->get(SessionTakeover::deviceKey($userId)));
        $newState = json_decode($redis->kv[StudentIdleSession::idleKey($userId)], true);
        $this->assertSame($newToken, $newState['login_token']);
        $this->assertNull($newState['revoked_at']);

        // Conditional clear with stale token must also be non-destructive
        $this->assertFalse(StudentIdleSession::clearIfOwned($redis, $userId, $oldToken, $t0 + 1906));
        $this->assertSame($newToken, $redis->get("user_login_token:{$userId}"));
        $this->assertSame('dev-new', $redis->get(SessionTakeover::deviceKey($userId)));
    }

    public function testBannedSentinelNeverClearedByStaleIdleExpiry(): void
    {
        $redis  = new IdleInMemoryRedisStub();
        $userId = 47;
        $token  = 'tok_banned_user_1234567890abcdef1234';
        $t0     = 1_700_000_000;

        StudentIdleSession::initialize($redis, $userId, $token, $t0);
        // Simulate Admin ban overwriting user_login_token with 'BANNED'
        $redis->setex("user_login_token:{$userId}", 7200, 'BANNED');

        $decision = StudentIdleSession::evaluateAndApply($redis, $userId, $token, 'api/exam/status/1', $t0 + 1805);
        $this->assertSame(StudentIdleSession::STATUS_SUPERSEDED, $decision['status']);
        $this->assertSame('BANNED', $redis->get("user_login_token:{$userId}"));
    }

    public function testClientBoundaryIdempotencyKeyCachesBoundaryOutcome(): void
    {
        $redis   = new IdleInMemoryRedisStub();
        $userId  = 48;
        $token   = 'tok_client_idem_1234567890abcdef12';
        $t0      = 1_700_000_000;
        $idemKey = 'req-retry-boundary-1';

        $redis->setex("user_login_token:{$userId}", StudentIdleSession::IDLE_TTL_SECONDS, $token);
        StudentIdleSession::initialize($redis, $userId, $token, $t0);

        // Request hits at t0 + 1799 with explicit idempotency key and renews
        $first = StudentIdleSession::evaluateAndApply($redis, $userId, $token, 'api/exam/autosave', $t0 + 1799, $idemKey);
        $this->assertSame(StudentIdleSession::STATUS_VALID_ACTIVE, $first['status']);

        // Identical retry hits 2s later carrying the SAME client idempotency key even if no further writes happened
        $replay = StudentIdleSession::evaluateAndApply($redis, $userId, $token, 'api/exam/autosave', $t0 + 1801, $idemKey);
        $this->assertSame(StudentIdleSession::STATUS_VALID_ACTIVE, $replay['status']);
        $this->assertSame($first['expires_at'], $replay['expires_at']);
    }

    public function testWsIdleEvaluationEnforcesExpiryRevocationAndLoginToken(): void
    {
        $now = 1_700_001_000;

        // Legacy WS unit tests with no idleState and no login_token -> fail-open like UserAuthState
        $this->assertTrue(StudentIdleSession::isWsConnectionAllowed(null, null, null, $now));

        $activeIdle = [
            'login_token'    => 'L1',
            'last_active_at' => $now - 600,
            'expires_at'     => $now + 1200,
            'revoked_at'     => null,
        ];
        $this->assertTrue(StudentIdleSession::isWsConnectionAllowed($activeIdle, 'L1', 'L1', $now));

        // 30m idle expired -> rejected even ifpong kept connection open
        $expiredIdle = [
            'login_token'    => 'L1',
            'last_active_at' => $now - 1800,
            'expires_at'     => $now,
            'revoked_at'     => null,
        ];
        $this->assertFalse(StudentIdleSession::isWsConnectionAllowed($expiredIdle, 'L1', 'L1', $now));

        // Explicit revocation (logout/expiry) -> rejected
        $revokedIdle = $activeIdle;
        $revokedIdle['revoked_at'] = $now - 5;
        $this->assertFalse(StudentIdleSession::isWsConnectionAllowed($revokedIdle, 'L1', 'L1', $now));

        // WS token bound to L1 when stored login token is missing, BANNED, or L2 -> rejected
        $this->assertFalse(StudentIdleSession::isWsConnectionAllowed($activeIdle, 'L1', null, $now));
        $this->assertFalse(StudentIdleSession::isWsConnectionAllowed($activeIdle, 'L1', 'BANNED', $now));
        $this->assertFalse(StudentIdleSession::isWsConnectionAllowed($activeIdle, 'L1', 'L2', $now));
    }
}
