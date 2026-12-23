<?php

namespace App\Libraries;

/**
 * Step-Up ("Sudo Mode") Authentication Guard for the Admin Database Vault.
 *
 * Even when a browser holds a valid `role === 'admin'` session, accessing or
 * mutating database backups requires re-entering the active administrator's
 * username and password. The resulting short-lived grant is bound to:
 *   - user_id
 *   - SHA-256(session_id)
 *   - auth_version & cred_version (so any password/role change revokes it in 0s)
 */
final class BackupStepUpAuth
{
    public const TTL_SECONDS         = 300; // 5 minutes
    public const WINDOW_SECONDS      = 900; // 15-minute throttle window
    public const MAX_FAILED_ATTEMPTS = 5;

    private const GRANT_PREFIX = 'backup_stepup_grant:';
    private const FAIL_PREFIX  = 'backup_stepup_fail:';

    public static function grantKey(int $userId, string $sessionId): string
    {
        return self::GRANT_PREFIX . $userId . ':' . hash('sha256', $sessionId);
    }

    public static function failKey(string $ip, int $userId): string
    {
        return self::FAIL_PREFIX . md5($ip) . ':' . $userId;
    }

    /**
     * Pure deterministic evaluator for step-up token payload validity.
     *
     * @param array<string, mixed>|null $payload
     */
    public static function isPayloadValid(
        ?array $payload,
        int $expectedUserId,
        int $currentAuthVersion,
        int $currentCredVersion,
        int $nowTs
    ): bool {
        if (! is_array($payload)) {
            return false;
        }

        if ((int) ($payload['user_id'] ?? 0) !== $expectedUserId) {
            return false;
        }

        if ((int) ($payload['auth_version'] ?? 0) !== SessionInvalidation::normalizeVersion($currentAuthVersion)) {
            return false;
        }

        if ((int) ($payload['cred_version'] ?? 0) !== SessionInvalidation::normalizeVersion($currentCredVersion)) {
            return false;
        }

        $expiresAt = (int) ($payload['expires_at'] ?? 0);

        return $expiresAt > $nowTs;
    }

    public static function grant(
        int $userId,
        string $sessionId,
        int $authVersion,
        int $credVersion,
        ?int $nowTs = null
    ): bool {
        if ($userId <= 0 || $sessionId === '') {
            return false;
        }

        $redis = RedisClient::getInstance();
        if (! $redis) {
            return false;
        }

        $now     = $nowTs ?? time();
        $payload = [
            'user_id'      => $userId,
            'auth_version' => SessionInvalidation::normalizeVersion($authVersion),
            'cred_version' => SessionInvalidation::normalizeVersion($credVersion),
            'issued_at'    => $now,
            'expires_at'   => $now + self::TTL_SECONDS,
            'nonce'        => bin2hex(random_bytes(16)),
        ];

        return (bool) $redis->setex(
            self::grantKey($userId, $sessionId),
            self::TTL_SECONDS,
            (string) json_encode($payload)
        );
    }

    /**
     * Returns remaining seconds (> 0) if unlocked and valid, or 0 if locked/expired.
     */
    public static function remainingSeconds(
        int $userId,
        string $sessionId,
        int $currentAuthVersion,
        int $currentCredVersion,
        ?int $nowTs = null
    ): int {
        if ($userId <= 0 || $sessionId === '') {
            return 0;
        }

        try {
            $redis = RedisClient::getInstance();
            if (! $redis) {
                return 0;
            }

            $raw = $redis->get(self::grantKey($userId, $sessionId));
            if (! is_string($raw) || $raw === '') {
                return 0;
            }

            $payload = json_decode($raw, true);
            $now     = $nowTs ?? time();

            if (! self::isPayloadValid(
                is_array($payload) ? $payload : null,
                $userId,
                $currentAuthVersion,
                $currentCredVersion,
                $now
            )) {
                $redis->del(self::grantKey($userId, $sessionId));

                return 0;
            }

            return max(0, (int) $payload['expires_at'] - $now);
        } catch (\Throwable $e) {
            log_message('error', 'BackupStepUpAuth::remainingSeconds failed: ' . $e->getMessage());

            return 0;
        }
    }

    public static function revoke(int $userId, string $sessionId): void
    {
        if ($userId <= 0 || $sessionId === '') {
            return;
        }

        try {
            $redis = RedisClient::getInstance();
            if ($redis) {
                $redis->del(self::grantKey($userId, $sessionId));
            }
        } catch (\Throwable $e) {
            log_message('error', 'BackupStepUpAuth::revoke failed: ' . $e->getMessage());
        }
    }

    public static function isRateLimited(string $ip, int $userId): bool
    {
        try {
            $redis = RedisClient::getInstance();
            if (! $redis) {
                // Fail-closed for privileged DB vault when Redis is down
                return true;
            }

            $count = (int) $redis->get(self::failKey($ip, $userId));

            return $count >= self::MAX_FAILED_ATTEMPTS;
        } catch (\Throwable $e) {
            return true;
        }
    }

    public static function recordFailure(string $ip, int $userId): int
    {
        try {
            $redis = RedisClient::getInstance();
            if (! $redis) {
                return self::MAX_FAILED_ATTEMPTS;
            }

            $key   = self::failKey($ip, $userId);
            $count = (int) $redis->incr($key);
            if ($count === 1) {
                $redis->expire($key, self::WINDOW_SECONDS);
            }

            return $count;
        } catch (\Throwable $e) {
            return self::MAX_FAILED_ATTEMPTS;
        }
    }

    public static function clearFailures(string $ip, int $userId): void
    {
        try {
            $redis = RedisClient::getInstance();
            if ($redis) {
                $redis->del(self::failKey($ip, $userId));
            }
        } catch (\Throwable $e) {
            // ignore
        }
    }
}
