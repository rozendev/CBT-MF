<?php

namespace Tests\Realtime;

use App\Libraries\SessionInvalidation;
use App\Libraries\WebSocketToken;
use PHPUnit\Framework\TestCase;

final class InMemoryRedisStub
{
    /** @var array<string, string> */
    public array $kv = [];

    /** @var array<string, int> */
    public array $ttls = [];

    /** @var array<string, list<string>> */
    public array $sets = [];

    public function get(string $key): string|false
    {
        return array_key_exists($key, $this->kv) ? $this->kv[$key] : false;
    }

    public function setex(string $key, int $ttl, string $value): bool
    {
        $this->kv[$key]   = $value;
        $this->ttls[$key] = $ttl;
        return true;
    }

    public function sAdd(string $key, string ...$members): int
    {
        $this->sets[$key] ??= [];
        $added = 0;
        foreach ($members as $member) {
            if (!in_array($member, $this->sets[$key], true)) {
                $this->sets[$key][] = $member;
                $added++;
            }
        }
        return $added;
    }

    /** @return list<string> */
    public function sMembers(string $key): array
    {
        return $this->sets[$key] ?? [];
    }

    public function expire(string $key, int $ttl): bool
    {
        if (array_key_exists($key, $this->kv) || array_key_exists($key, $this->sets)) {
            $this->ttls[$key] = $ttl;
            return true;
        }
        return false;
    }

    public function del(string ...$keys): int
    {
        $deleted = 0;
        foreach ($keys as $key) {
            if (array_key_exists($key, $this->kv)) {
                unset($this->kv[$key], $this->ttls[$key]);
                $deleted++;
            } elseif (array_key_exists($key, $this->sets)) {
                unset($this->sets[$key], $this->ttls[$key]);
                $deleted++;
            }
        }
        return $deleted;
    }
}

class WebSocketTokenTest extends TestCase
{
    public function testStudentTokenMaintainsSingleActiveTokenPerAttemptAnd32HexFormat(): void
    {
        $redis = new InMemoryRedisStub();

        $first = WebSocketToken::issueStudentToken(10, 55, 3, 2, $redis, false);
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{32}\z/', $first);
        $this->assertSame($first, $redis->get('attempt_ws_token:55'));
        $this->assertSame(WebSocketToken::TTL_SECONDS, $redis->ttls['ws_student_token:' . $first]);

        $decodedFirst = json_decode((string) $redis->get('ws_student_token:' . $first), true);
        $this->assertSame([
            'user_id'      => 10,
            'attempt_id'   => 55,
            'test_id'      => 3,
            'auth_version' => 2,
        ], $decodedFirst);

        // Reloading take() or init() rotates the token and revokes the previous one
        $second = WebSocketToken::issueStudentToken(10, 55, 3, 2, $redis, false);
        $this->assertNotSame($first, $second);
        $this->assertFalse($redis->get('ws_student_token:' . $first), 'Old token must be deleted upon rotation');
        $this->assertSame($second, $redis->get('attempt_ws_token:55'));
        $this->assertNotFalse($redis->get('ws_student_token:' . $second));
    }

    public function testProctorTokenCarriesUserIdTestIdAndNormalizedAuthVersion(): void
    {
        $redis = new InMemoryRedisStub();

        $token = WebSocketToken::issueProctorToken(7, 12, 0, $redis, false);
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{32}\z/', $token);

        $decoded = json_decode((string) $redis->get('ws_proctor_token:' . $token), true);
        $this->assertSame([
            'user_id'      => 7,
            'test_id'      => 12,
            'auth_version' => 1,
        ], $decoded);
    }

    public function testRevokeUserAttemptTokensDeletesAllAttemptTokensAndReverseIndexes(): void
    {
        $redis = new InMemoryRedisStub();

        $t1 = WebSocketToken::issueStudentToken(10, 101, 3, 1, $redis, false);
        $t2 = WebSocketToken::issueStudentToken(10, 102, 4, 1, $redis, false);
        $other = WebSocketToken::issueStudentToken(99, 201, 3, 1, $redis, false);

        $revokedCount = WebSocketToken::revokeUserAttemptTokens(10, [101, 102, 102, 0, -5], $redis, false);
        $this->assertSame(2, $revokedCount);

        $this->assertFalse($redis->get('ws_student_token:' . $t1));
        $this->assertFalse($redis->get('attempt_ws_token:101'));
        $this->assertFalse($redis->get('ws_student_token:' . $t2));
        $this->assertFalse($redis->get('attempt_ws_token:102'));

        // Unrelated student's token remains intact
        $this->assertNotFalse($redis->get('ws_student_token:' . $other));
    }

    public function testIsTokenAllowedByAuthStateEnforcesActiveFlagAndAuthVersion(): void
    {
        // Cache miss in Redis -> rejected fail-closed
        $this->assertFalse(WebSocketToken::isTokenAllowedByAuthState(
            ['user_id' => 10, 'auth_version' => 1],
            null
        ));

        // Inactive user -> rejected even if auth_version matches
        $this->assertFalse(WebSocketToken::isTokenAllowedByAuthState(
            ['user_id' => 10, 'auth_version' => 2],
            ['is_active' => 0, 'auth_version' => 2]
        ));

        // Stale auth_version (e.g. password/role changed for proctor or pre-ban token) -> rejected
        $this->assertFalse(WebSocketToken::isTokenAllowedByAuthState(
            ['user_id' => 7, 'auth_version' => 1],
            ['is_active' => 1, 'auth_version' => 2]
        ));

        // Legacy token without auth_version defaults to 1: valid when state is 1, rejected when state is 2
        $this->assertTrue(WebSocketToken::isTokenAllowedByAuthState(
            ['user_id' => 7],
            ['is_active' => 1, 'auth_version' => 1]
        ));
        $this->assertFalse(WebSocketToken::isTokenAllowedByAuthState(
            ['user_id' => 7],
            ['is_active' => 1, 'auth_version' => 2]
        ));
    }

    public function testParseAuthStateJsonHandlesNullEmptyAndMalformedStrings(): void
    {
        $this->assertNull(WebSocketToken::parseAuthStateJson(null));
        $this->assertNull(WebSocketToken::parseAuthStateJson(false));
        $this->assertNull(WebSocketToken::parseAuthStateJson(''));
        $this->assertNull(WebSocketToken::parseAuthStateJson('{broken-json'));
        $this->assertNull(WebSocketToken::parseAuthStateJson('{"unrelated":1}'));

        $parsed = WebSocketToken::parseAuthStateJson('{"auth_version":3,"cred_version":1,"is_active":1,"role":"admin"}');
        $this->assertIsArray($parsed);
        $this->assertSame(3, $parsed['auth_version']);
        $this->assertSame(1, $parsed['is_active']);
    }

    public function testStudentTokenBindsOptionalLoginTokenAndRevokeAllForUserCleansActiveAttempts(): void
    {
        $redis = new InMemoryRedisStub();

        $t1 = WebSocketToken::issueStudentToken(15, 301, 5, 1, $redis, false, 'login_tok_a');
        $t2 = WebSocketToken::issueStudentToken(15, 302, 6, 1, $redis, false, 'login_tok_a');
        $other = WebSocketToken::issueStudentToken(99, 401, 5, 1, $redis, false, 'login_tok_other');

        $decoded = json_decode((string) $redis->get('ws_student_token:' . $t1), true);
        $this->assertSame('login_tok_a', $decoded['login_token'] ?? null);

        $revoked = WebSocketToken::revokeAllForUser(15, $redis, false);
        $this->assertSame(2, $revoked);
        $this->assertFalse($redis->get('ws_student_token:' . $t1));
        $this->assertFalse($redis->get('ws_student_token:' . $t2));
        $this->assertFalse($redis->get('attempt_ws_token:301'));
        $this->assertFalse($redis->get('attempt_ws_token:302'));
        $this->assertEmpty($redis->sets[WebSocketToken::userAttemptsKey(15)] ?? []);

        // Unrelated student remains intact
        $this->assertNotFalse($redis->get('ws_student_token:' . $other));
    }

    public function testStateTtlCoversWsTokenTtlAndIssuanceExtendsExistingAuthStateTtl(): void
    {
        $this->assertGreaterThanOrEqual(WebSocketToken::TTL_SECONDS, SessionInvalidation::STATE_TTL_SECONDS);

        $redis = new InMemoryRedisStub();
        $stuStateKey  = SessionInvalidation::stateKey(21);
        $procStateKey = SessionInvalidation::stateKey(22);

        $redis->setex($stuStateKey, 60, (string) json_encode([
            'auth_version' => 1,
            'cred_version' => 1,
            'is_active'    => 1,
            'role'         => 'siswa',
        ]));
        $redis->setex($procStateKey, 60, (string) json_encode([
            'auth_version' => 2,
            'cred_version' => 1,
            'is_active'    => 1,
            'role'         => 'guru',
        ]));

        WebSocketToken::issueStudentToken(21, 501, 9, 1, $redis, false);
        WebSocketToken::issueProctorToken(22, 9, 2, $redis, false);

        $this->assertSame(SessionInvalidation::STATE_TTL_SECONDS, $redis->ttls[$stuStateKey]);
        $this->assertSame(SessionInvalidation::STATE_TTL_SECONDS, $redis->ttls[$procStateKey]);
    }

    public function testIssueProctorTokenReturnsNullOnRedisFailureAndRevokeAllCleansProctorTokens(): void
    {
        // 1) Null Redis -> null token explicitly (no silent fake token string)
        $this->assertNull(WebSocketToken::issueProctorToken(7, 12, 1, null, false));

        // 2) Redis setex returns false -> null
        $failingRedis = new class {
            public function setex(string $key, int $ttl, string $val): bool
            {
                return false;
            }
        };
        $this->assertNull(WebSocketToken::issueProctorToken(7, 12, 1, $failingRedis, false));

        // 3) Issued proctor tokens are tracked in user_ws_proctor_tokens:{userId} and revoked by revokeAllForUser
        $redis = new InMemoryRedisStub();
        $pt1 = WebSocketToken::issueProctorToken(55, 10, 1, $redis, false);
        $pt2 = WebSocketToken::issueProctorToken(55, 11, 1, $redis, false);
        $other = WebSocketToken::issueProctorToken(88, 10, 1, $redis, false);

        $this->assertIsString($pt1);
        $this->assertIsString($pt2);
        $this->assertSame(2, WebSocketToken::revokeAllForUser(55, $redis, false));
        $this->assertFalse($redis->get(WebSocketToken::proctorTokenKey((string) $pt1)));
        $this->assertFalse($redis->get(WebSocketToken::proctorTokenKey((string) $pt2)));
        $this->assertEmpty($redis->sets[WebSocketToken::userProctorTokensKey(55)] ?? []);
        $this->assertNotFalse($redis->get(WebSocketToken::proctorTokenKey((string) $other)));
    }
}
