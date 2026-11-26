<?php

declare(strict_types=1);

namespace Tests\Resilience;

use App\Libraries\BackupServiceClient;
use App\Libraries\BackupStepUpAuth;
use PHPUnit\Framework\TestCase;

final class BackupVaultUnitTest extends TestCase
{
    public function testStepUpPayloadValidWithinWindowAndMatchingVersions(): void
    {
        $now     = 1_800_000_000;
        $payload = [
            'user_id'      => 7,
            'auth_version' => 2,
            'cred_version' => 3,
            'issued_at'    => $now,
            'expires_at'   => $now + BackupStepUpAuth::TTL_SECONDS,
        ];

        $this->assertTrue(BackupStepUpAuth::isPayloadValid($payload, 7, 2, 3, $now + 120));
    }

    public function testStepUpPayloadRevokedImmediatelyWhenCredOrAuthVersionChanges(): void
    {
        $now     = 1_800_000_000;
        $payload = [
            'user_id'      => 7,
            'auth_version' => 2,
            'cred_version' => 3,
            'issued_at'    => $now,
            'expires_at'   => $now + BackupStepUpAuth::TTL_SECONDS,
        ];

        // Password changed in another tab -> cred_version becomes 4 -> 0s revocation
        $this->assertFalse(BackupStepUpAuth::isPayloadValid($payload, 7, 2, 4, $now + 5));

        // Role / active state changed -> auth_version becomes 3 -> 0s revocation
        $this->assertFalse(BackupStepUpAuth::isPayloadValid($payload, 7, 3, 3, $now + 5));

        // Different user ID
        $this->assertFalse(BackupStepUpAuth::isPayloadValid($payload, 8, 2, 3, $now + 5));

        // Expired at boundary
        $this->assertFalse(BackupStepUpAuth::isPayloadValid($payload, 7, 2, 3, $now + BackupStepUpAuth::TTL_SECONDS));
    }

    public function testGrantKeyBindsToSessionId(): void
    {
        $k1 = BackupStepUpAuth::grantKey(1, 'sess_alpha');
        $k2 = BackupStepUpAuth::grantKey(1, 'sess_beta');
        $this->assertNotSame($k1, $k2);
        $this->assertStringStartsNotWith('backup_stepup_grant:1:sess_', $k1);
    }

    public function testIpcSignatureMatchesCanonicalContract(): void
    {
        $secret = str_repeat('a1', 32);
        $ts     = 1_800_000_123;
        $body   = '{"passphrase":"correct-horse-battery"}';

        $canonical = BackupServiceClient::buildCanonicalString($ts, 'post', '/v1/export', $body);
        $expected  = "{$ts}\nPOST\n/v1/export\n" . hash('sha256', $body);
        $this->assertSame($expected, $canonical);

        $sig = BackupServiceClient::signRequest($secret, $ts, 'POST', '/v1/export', $body);
        $this->assertSame(hash_hmac('sha256', $expected, $secret), $sig);
    }

    public function testDeleteRollbackRejectsTraversalAndNonRollbackNames(): void
    {
        $client = new BackupServiceClient('http://127.0.0.1:9', sys_get_temp_dir());

        $this->expectException(\InvalidArgumentException::class);
        $client->deleteRollback('../etc/passwd');
    }
}
