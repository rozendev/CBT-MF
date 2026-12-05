<?php

namespace App\Libraries;

use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Koordinasi idle session TTL 30 menit (1800 detik) khusus siswa.
 *
 * Prinsip inti (Pendekatan 1):
 * - Hanya aktivitas nyata siswa (`autosave`, `auto-sync`, login, navigasi/aksi ujian)
 *   yang memperbarui `last_active_at` dan memperpanjang TTL token/perangkat.
 * - Permintaan pasif (`api/exam/status/*`, `api/keep-alive`, `queue/ping`) TIDAK
 *   pernah memperpanjang TTL.
 * - Transisi kedaluwarsa di batas 30 menit dilindungi idempotency key atomik
 *   (Lua EVAL di Redis atau fallback non-destruktif untuk stub pengujian) agar
 *   tabrakan serentak polling + autosave + auto-sync atau retry tidak pernah
 *   menghapus sesi login yang lebih baru (`login_token` berbeda) atau men-double-cleanup.
 */
final class StudentIdleSession
{
    public const IDLE_TTL_SECONDS          = 1800; // 30 menit
    public const STATE_TTL_SECONDS         = 7200; // 2 jam (melampaui batas idle agar lazy cleanup tetap membaca state)
    public const IDEMPOTENCY_TTL_SECONDS   = 3600;
    public const BOUNDARY_IDEM_TTL_SECONDS = 60;

    public const STATUS_VALID_ACTIVE   = 'valid_active';
    public const STATUS_VALID_PASSIVE  = 'valid_passive';
    public const STATUS_EXPIRED_FIRST  = 'expired_first';
    public const STATUS_EXPIRED_CACHED = 'expired_cached';
    public const STATUS_SUPERSEDED     = 'superseded';

    public static function idleKey(int|string $userId): string
    {
        return "user_idle_state:{$userId}";
    }

    public static function expiryIdemKey(int|string $userId, string $loginToken): string
    {
        return "ttl_expiry_idem:{$userId}:{$loginToken}";
    }

    public static function boundaryIdemKey(int|string $userId, string $loginToken, string $clientKey): string
    {
        return "ttl_boundary_idem:{$userId}:{$loginToken}:{$clientKey}";
    }

    public static function isPassivePath(string $path): bool
    {
        $normalized = ltrim($path, '/');
        if (str_starts_with($normalized, 'index.php/')) {
            $normalized = substr($normalized, strlen('index.php/'));
        }
        $normalized = trim($normalized, '/');

        if ($normalized === 'api/keep-alive' || $normalized === 'queue/ping') {
            return true;
        }

        return $normalized === 'api/exam/status' || str_starts_with($normalized, 'api/exam/status/');
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function parseIdleStateJson(mixed $raw): ?array
    {
        if (!is_string($raw) || $raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !array_key_exists('login_token', $decoded)) {
            return null;
        }

        $revokedAt = $decoded['revoked_at'] ?? null;

        return [
            'login_token'       => (string) $decoded['login_token'],
            'last_active_at'    => (int) ($decoded['last_active_at'] ?? 0),
            'expires_at'        => (int) ($decoded['expires_at'] ?? 0),
            'revoked_at'        => is_numeric($revokedAt) ? (int) $revokedAt : null,
            'revocation_reason' => isset($decoded['revocation_reason']) && is_string($decoded['revocation_reason'])
                ? $decoded['revocation_reason']
                : null,
        ];
    }

    /**
     * Evaluasi murni aturan idle TTL tanpa I/O.
     *
     * @param array<string, mixed>|null $idleState
     *
     * @return array<string, mixed>
     */
    public static function decide(
        ?array $idleState,
        ?string $storedLoginToken,
        string $sessionLoginToken,
        int $nowTs,
        bool $isPassive,
        ?int $sessionLastActiveTs = null
    ): array {
        if ($storedLoginToken === 'BANNED') {
            return [
                'status'         => self::STATUS_SUPERSEDED,
                'reason'         => 'banned',
                'last_active_at' => $idleState['last_active_at'] ?? null,
                'expires_at'     => $idleState['expires_at'] ?? null,
            ];
        }

        if ($storedLoginToken !== null && $storedLoginToken !== '' && !hash_equals($storedLoginToken, $sessionLoginToken)) {
            return [
                'status'         => self::STATUS_SUPERSEDED,
                'reason'         => 'token_mismatch',
                'last_active_at' => $idleState['last_active_at'] ?? null,
                'expires_at'     => $idleState['expires_at'] ?? null,
            ];
        }

        if ($idleState !== null) {
            $stateToken = (string) ($idleState['login_token'] ?? '');
            if ($stateToken !== '' && !hash_equals($stateToken, $sessionLoginToken)) {
                return [
                    'status'         => self::STATUS_SUPERSEDED,
                    'reason'         => 'state_token_mismatch',
                    'last_active_at' => $idleState['last_active_at'] ?? null,
                    'expires_at'     => $idleState['expires_at'] ?? null,
                ];
            }

            if (($idleState['revoked_at'] ?? null) !== null) {
                return [
                    'status'         => self::STATUS_EXPIRED_CACHED,
                    'reason'         => $idleState['revocation_reason'] ?? 'revoked',
                    'last_active_at' => $idleState['last_active_at'] ?? null,
                    'expires_at'     => $idleState['expires_at'] ?? null,
                ];
            }

            $expiresAt = (int) ($idleState['expires_at'] ?? 0);
            if ($expiresAt <= 0 && ($idleState['last_active_at'] ?? 0) > 0) {
                $expiresAt = (int) $idleState['last_active_at'] + self::IDLE_TTL_SECONDS;
            }

            if ($expiresAt > 0 && $nowTs >= $expiresAt) {
                return [
                    'status'         => self::STATUS_EXPIRED_FIRST,
                    'reason'         => 'idle_timeout',
                    'last_active_at' => (int) ($idleState['last_active_at'] ?? 0),
                    'expires_at'     => $expiresAt,
                ];
            }

            if ($isPassive) {
                return [
                    'status'         => self::STATUS_VALID_PASSIVE,
                    'reason'         => 'active_window',
                    'last_active_at' => (int) ($idleState['last_active_at'] ?? 0),
                    'expires_at'     => $expiresAt,
                ];
            }

            return [
                'status'         => self::STATUS_VALID_ACTIVE,
                'reason'         => 'renewed',
                'last_active_at' => $nowTs,
                'expires_at'     => $nowTs + self::IDLE_TTL_SECONDS,
            ];
        }

        $fallbackExpires = ($sessionLastActiveTs !== null && $sessionLastActiveTs > 0)
            ? ($sessionLastActiveTs + self::IDLE_TTL_SECONDS)
            : 0;

        if ($fallbackExpires > 0 && $nowTs >= $fallbackExpires) {
            return [
                'status'         => self::STATUS_EXPIRED_FIRST,
                'reason'         => 'idle_timeout',
                'last_active_at' => $sessionLastActiveTs,
                'expires_at'     => $fallbackExpires,
            ];
        }

        if ($isPassive) {
            return [
                'status'         => self::STATUS_VALID_PASSIVE,
                'reason'         => 'passive_no_extend',
                'last_active_at' => $sessionLastActiveTs,
                'expires_at'     => $fallbackExpires > 0 ? $fallbackExpires : null,
            ];
        }

        return [
            'status'         => self::STATUS_VALID_ACTIVE,
            'reason'         => 'seeded',
            'last_active_at' => $nowTs,
            'expires_at'     => $nowTs + self::IDLE_TTL_SECONDS,
        ];
    }

    public static function initialize(?object $redis, int $userId, string $loginToken, int $nowTs): bool
    {
        if ($redis === null || $userId <= 0 || $loginToken === '') {
            return false;
        }

        $payload = json_encode([
            'login_token'       => $loginToken,
            'last_active_at'    => $nowTs,
            'expires_at'        => $nowTs + self::IDLE_TTL_SECONDS,
            'revoked_at'        => null,
            'revocation_reason' => null,
        ], JSON_UNESCAPED_UNICODE);

        if ($payload === false) {
            return false;
        }

        return (bool) $redis->setex(self::idleKey($userId), self::STATE_TTL_SECONDS, $payload);
    }

    /**
     * Evaluasi dan terapkan state TTL 30 menit secara atomik di Redis (Lua EVAL bila
     * tersedia, atau fallback kompatibel stub untuk unit test).
     *
     * @return array<string, mixed>
     */
    public static function evaluateAndApply(
        ?object $redis,
        int $userId,
        string $sessionLoginToken,
        string $path,
        int $nowTs,
        ?string $clientIdempotencyKey = null,
        ?int $sessionLastActiveTs = null
    ): array {
        $isPassive = self::isPassivePath($path);
        $clientKey = self::sanitizeClientKey($clientIdempotencyKey);

        if ($redis === null || $userId <= 0 || $sessionLoginToken === '') {
            return self::decide(null, null, $sessionLoginToken, $nowTs, $isPassive, $sessionLastActiveTs);
        }

        if (method_exists($redis, 'eval')) {
            return self::evaluateViaLua(
                $redis,
                $userId,
                $sessionLoginToken,
                $nowTs,
                $isPassive,
                $clientKey,
                $sessionLastActiveTs
            );
        }

        return self::evaluateViaStub(
            $redis,
            $userId,
            $sessionLoginToken,
            $nowTs,
            $isPassive,
            $clientKey,
            $sessionLastActiveTs
        );
    }

    /**
     * Hapus penanda sesi dan tandai state idle sebagai dicabut HANYA jika masih
     * dimiliki oleh `$loginToken`. Menjaga agar sesi login yang lebih baru tidak
     * pernah tertimpa atau terhapus oleh logout/expiry sesi lama.
     */
    public static function clearIfOwned(
        ?object $redis,
        int $userId,
        ?string $loginToken,
        ?int $nowTs = null
    ): bool {
        if ($redis === null || $userId <= 0 || !is_string($loginToken) || $loginToken === '') {
            return false;
        }

        $now       = $nowTs ?? time();
        $idleKey   = self::idleKey($userId);
        $tokenKey  = "user_login_token:{$userId}";
        $deviceKey = SessionTakeover::deviceKey($userId);

        if (method_exists($redis, 'eval')) {
            $script = <<<'LUA'
local idleKey   = KEYS[1]
local tokenKey  = KEYS[2]
local deviceKey = KEYS[3]
local expected  = ARGV[1]
local nowTs     = tonumber(ARGV[2])
local keepTtl   = tonumber(ARGV[3])

local cleared = 0
local storedToken = redis.call('GET', tokenKey)
if storedToken and storedToken == expected then
    redis.call('DEL', tokenKey, deviceKey)
    cleared = 1
end

local rawIdle = redis.call('GET', idleKey)
if rawIdle and rawIdle ~= '' then
    local ok, state = pcall(cjson.decode, rawIdle)
    if ok and type(state) == 'table' and tostring(state.login_token or '') == expected then
        if state.revoked_at == nil or state.revoked_at == cjson.null then
            state.revoked_at = nowTs
            state.revocation_reason = 'logout'
            redis.call('SETEX', idleKey, keepTtl, cjson.encode(state))
        end
        cleared = 1
    end
end

return cleared
LUA;

            $res = $redis->eval(
                $script,
                [$idleKey, $tokenKey, $deviceKey, $loginToken, (string) $now, (string) self::IDEMPOTENCY_TTL_SECONDS],
                3
            );

            return (int) $res === 1;
        }

        $cleared     = false;
        $storedToken = $redis->get($tokenKey);
        if (is_string($storedToken) && $storedToken !== '' && hash_equals($storedToken, $loginToken)) {
            $redis->del($tokenKey, $deviceKey);
            $cleared = true;
        }

        $idleState = self::parseIdleStateJson($redis->get($idleKey));
        if ($idleState !== null && $idleState['login_token'] !== '' && hash_equals($idleState['login_token'], $loginToken)) {
            if ($idleState['revoked_at'] === null) {
                $idleState['revoked_at']        = $now;
                $idleState['revocation_reason'] = 'logout';
                $redis->setex($idleKey, self::IDEMPOTENCY_TTL_SECONDS, (string) json_encode($idleState, JSON_UNESCAPED_UNICODE));
            }
            $cleared = true;
        }

        return $cleared;
    }

    /**
     * Tandai idle state dicabut (mis. akun di-ban/dinonaktifkan admin tanpa tahu login_token).
     */
    public static function forceRevokeInRedis(?object $redis, int $userId, int $nowTs, string $reason = 'revoked'): void
    {
        if ($redis === null || $userId <= 0) {
            return;
        }

        try {
            $idleKey   = self::idleKey($userId);
            $idleState = self::parseIdleStateJson($redis->get($idleKey));
            if ($idleState !== null && $idleState['revoked_at'] === null) {
                $idleState['revoked_at']        = $nowTs;
                $idleState['revocation_reason'] = $reason;
                $redis->setex($idleKey, self::IDEMPOTENCY_TTL_SECONDS, (string) json_encode($idleState, JSON_UNESCAPED_UNICODE));
            }
        } catch (\Throwable $e) {
            log_message('warning', "StudentIdleSession::forceRevokeInRedis gagal untuk user #{$userId}: " . $e->getMessage());
        }
    }

    /**
     * Evaluasi murni aturan kelayakan koneksi WebSocket siswa: menolak koneksi
     * yang sesi idle >= 30 menit, sudah dicabut, atau membawa `login_token` yang
     * tidak lagi cocok dengan `user_login_token:{userId}`.
     *
     * Tetap mengizinkan apabila `$idleState === null` dan `$tokenLoginToken === null`
     * agar tes unit WebSocket lama maupun kueri non-kritis tanpa token sesi tetap kompatibel.
     *
     * @param array<string, mixed>|null $idleState
     */
    public static function isWsConnectionAllowed(
        ?array $idleState,
        ?string $tokenLoginToken,
        ?string $storedLoginToken,
        int $nowTs
    ): bool {
        if ($tokenLoginToken !== null && $tokenLoginToken !== '') {
            if ($storedLoginToken === null || $storedLoginToken === '' || $storedLoginToken === 'BANNED') {
                return false;
            }
            if (!hash_equals($storedLoginToken, $tokenLoginToken)) {
                return false;
            }
        }

        if ($idleState !== null) {
            if (($idleState['revoked_at'] ?? null) !== null) {
                return false;
            }

            $stateToken = (string) ($idleState['login_token'] ?? '');
            if ($tokenLoginToken !== null && $tokenLoginToken !== '' && $stateToken !== '' && !hash_equals($stateToken, $tokenLoginToken)) {
                return false;
            }

            $expiresAt = (int) ($idleState['expires_at'] ?? 0);
            if ($expiresAt <= 0 && ($idleState['last_active_at'] ?? 0) > 0) {
                $expiresAt = (int) $idleState['last_active_at'] + self::IDLE_TTL_SECONDS;
            }

            if ($expiresAt > 0 && $nowTs >= $expiresAt) {
                return false;
            }
        }

        return true;
    }

    public static function buildDenyResponse(
        RequestInterface $request,
        string $message,
        string $reason = 'idle_timeout'
    ): ResponseInterface {
        $path       = ltrim($request->getPath(), '/');
        $wantsProto = \App\Libraries\Protobuf\ProtoHttp::wantsProtobuf($request)
            || str_starts_with($path, 'api/');

        if ($wantsProto) {
            return \App\Libraries\Protobuf\ProtoHttp::error(
                service('response'),
                [
                    'status'  => 'error',
                    'action'  => 'logout',
                    'reason'  => $reason,
                    'message' => $message,
                ],
                401
            );
        }

        $wantsJson = $request->isAJAX()
            || str_contains($request->getHeaderLine('Accept'), 'application/json')
            || $request->getHeaderLine('X-Requested-With') === 'kiosk-bundle';

        if ($wantsJson) {
            return service('response')
                ->setStatusCode(401)
                ->setJSON([
                    'status'  => 'error',
                    'action'  => 'logout',
                    'reason'  => $reason,
                    'message' => $message,
                ]);
        }

        return redirect()->to('/login')->with('error', $message);
    }

    private static function sanitizeClientKey(?string $clientKey): ?string
    {
        if (!is_string($clientKey)) {
            return null;
        }
        $clean = preg_replace('/[^A-Za-z0-9._:-]/', '', trim($clientKey));
        if (!is_string($clean) || $clean === '') {
            return null;
        }
        return substr($clean, 0, 64);
    }

    /**
     * @return array<string, mixed>
     */
    private static function evaluateViaLua(
        object $redis,
        int $userId,
        string $sessionLoginToken,
        int $nowTs,
        bool $isPassive,
        ?string $clientKey,
        ?int $sessionLastActiveTs
    ): array {
        $idleKey     = self::idleKey($userId);
        $tokenKey    = "user_login_token:{$userId}";
        $deviceKey   = SessionTakeover::deviceKey($userId);
        $idemKey     = self::expiryIdemKey($userId, $sessionLoginToken);
        $hasBoundary = $clientKey !== null;
        $boundaryKey = $hasBoundary ? self::boundaryIdemKey($userId, $sessionLoginToken, $clientKey) : ($idemKey . ':noop');

        $script = <<<'LUA'
local idleKey     = KEYS[1]
local tokenKey    = KEYS[2]
local deviceKey   = KEYS[3]
local idemKey     = KEYS[4]
local boundaryKey = KEYS[5]

local sessionToken  = ARGV[1]
local nowTs         = tonumber(ARGV[2])
local isPassive     = ARGV[3] == '1'
local idleTtl       = tonumber(ARGV[4])
local stateTtl      = tonumber(ARGV[5])
local idemTtl       = tonumber(ARGV[6])
local boundaryTtl   = tonumber(ARGV[7])
local sessionLastAt = tonumber(ARGV[8])
local hasBoundary   = ARGV[9] == '1'

local function cacheAndReturn(payload)
    local encoded = cjson.encode(payload)
    if hasBoundary then
        redis.call('SETEX', boundaryKey, boundaryTtl, encoded)
    end
    return encoded
end

local storedToken = redis.call('GET', tokenKey)
if storedToken == 'BANNED' then
    return cjson.encode({ status = 'superseded', reason = 'banned' })
end
if storedToken and storedToken ~= '' and storedToken ~= sessionToken then
    return cjson.encode({ status = 'superseded', reason = 'token_mismatch' })
end

local idleState = nil
local rawIdle = redis.call('GET', idleKey)
if rawIdle and rawIdle ~= '' then
    local ok, parsed = pcall(cjson.decode, rawIdle)
    if ok and type(parsed) == 'table' and parsed.login_token ~= nil then
        idleState = parsed
    end
end

if idleState ~= nil then
    local stateToken = tostring(idleState.login_token or '')
    if stateToken ~= '' and stateToken ~= sessionToken then
        return cjson.encode({ status = 'superseded', reason = 'state_token_mismatch' })
    end

    if idleState.revoked_at ~= nil and idleState.revoked_at ~= cjson.null then
        return cacheAndReturn({
            status         = 'expired_cached',
            reason         = tostring(idleState.revocation_reason or 'revoked'),
            last_active_at = tonumber(idleState.last_active_at or 0),
            expires_at     = tonumber(idleState.expires_at or 0),
        })
    end
end

if hasBoundary then
    local cachedBoundary = redis.call('GET', boundaryKey)
    if cachedBoundary and cachedBoundary ~= '' then
        return cachedBoundary
    end
end

if redis.call('EXISTS', idemKey) == 1 then
    return cacheAndReturn({
        status = 'expired_cached',
        reason = 'idle_timeout',
    })
end

local expiresAt = 0
local lastActiveAt = sessionLastAt
if idleState ~= nil then
    lastActiveAt = tonumber(idleState.last_active_at or 0)
    expiresAt = tonumber(idleState.expires_at or 0)
    if expiresAt <= 0 and lastActiveAt > 0 then
        expiresAt = lastActiveAt + idleTtl
    end
elseif sessionLastAt > 0 then
    expiresAt = sessionLastAt + idleTtl
end

if expiresAt > 0 and nowTs >= expiresAt then
    local idemPayload = cjson.encode({
        login_token = sessionToken,
        revoked_at  = nowTs,
        reason      = 'idle_timeout',
    })
    local claimed = redis.call('SET', idemKey, idemPayload, 'EX', idemTtl, 'NX')
    if claimed then
        if storedToken and storedToken == sessionToken then
            redis.call('DEL', tokenKey, deviceKey)
        end
        local updatedState = {
            login_token       = sessionToken,
            last_active_at    = lastActiveAt,
            expires_at        = expiresAt,
            revoked_at        = nowTs,
            revocation_reason = 'idle_timeout',
        }
        redis.call('SETEX', idleKey, idemTtl, cjson.encode(updatedState))

        if hasBoundary then
            local cachedReplay = cjson.encode({
                status         = 'expired_cached',
                reason         = 'idle_timeout',
                last_active_at = lastActiveAt,
                expires_at     = expiresAt,
            })
            redis.call('SETEX', boundaryKey, boundaryTtl, cachedReplay)
        end

        return cjson.encode({
            status         = 'expired_first',
            reason         = 'idle_timeout',
            last_active_at = lastActiveAt,
            expires_at     = expiresAt,
        })
    end

    return cacheAndReturn({
        status         = 'expired_cached',
        reason         = 'idle_timeout',
        last_active_at = lastActiveAt,
        expires_at     = expiresAt,
    })
end

if isPassive then
    local passiveOut = {
        status = 'valid_passive',
        reason = idleState ~= nil and 'active_window' or 'passive_no_extend',
    }
    if lastActiveAt > 0 then passiveOut.last_active_at = lastActiveAt end
    if expiresAt > 0 then passiveOut.expires_at = expiresAt end
    return cjson.encode(passiveOut)
end

local newExpiresAt = nowTs + idleTtl
local newState = {
    login_token       = sessionToken,
    last_active_at    = nowTs,
    expires_at        = newExpiresAt,
    revoked_at        = cjson.null,
    revocation_reason = cjson.null,
}
redis.call('SETEX', idleKey, stateTtl, cjson.encode(newState))
if storedToken and storedToken == sessionToken then
    redis.call('EXPIRE', tokenKey, idleTtl)
    redis.call('EXPIRE', deviceKey, idleTtl)
end

return cacheAndReturn({
    status         = 'valid_active',
    reason         = idleState ~= nil and 'renewed' or 'seeded',
    last_active_at = nowTs,
    expires_at     = newExpiresAt,
})
LUA;

        $raw = $redis->eval(
            $script,
            [
                $idleKey,
                $tokenKey,
                $deviceKey,
                $idemKey,
                $boundaryKey,
                $sessionLoginToken,
                (string) $nowTs,
                $isPassive ? '1' : '0',
                (string) self::IDLE_TTL_SECONDS,
                (string) self::STATE_TTL_SECONDS,
                (string) self::IDEMPOTENCY_TTL_SECONDS,
                (string) self::BOUNDARY_IDEM_TTL_SECONDS,
                (string) ($sessionLastActiveTs ?? 0),
                $hasBoundary ? '1' : '0',
            ],
            5
        );

        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && isset($decoded['status'])) {
                return $decoded;
            }
        }

        return self::decide(null, null, $sessionLoginToken, $nowTs, $isPassive, $sessionLastActiveTs);
    }

    /**
     * Fallback deterministik untuk stub unit-test yang belum menyediakan Lua `eval()`.
     *
     * @return array<string, mixed>
     */
    private static function evaluateViaStub(
        object $redis,
        int $userId,
        string $sessionLoginToken,
        int $nowTs,
        bool $isPassive,
        ?string $clientKey,
        ?int $sessionLastActiveTs
    ): array {
        $tokenKey    = "user_login_token:{$userId}";
        $deviceKey   = SessionTakeover::deviceKey($userId);
        $idleKey     = self::idleKey($userId);
        $idemKey     = self::expiryIdemKey($userId, $sessionLoginToken);
        $rawStored   = $redis->get($tokenKey);
        $storedToken = is_string($rawStored) ? $rawStored : null;
        $idleState   = self::parseIdleStateJson($redis->get($idleKey));

        $decision = self::decide(
            $idleState,
            $storedToken,
            $sessionLoginToken,
            $nowTs,
            $isPassive,
            $sessionLastActiveTs
        );

        if ($decision['status'] === self::STATUS_SUPERSEDED) {
            return $decision;
        }

        $boundaryKey = $clientKey !== null ? self::boundaryIdemKey($userId, $sessionLoginToken, $clientKey) : null;
        if ($decision['status'] === self::STATUS_EXPIRED_CACHED) {
            self::writeBoundaryCache($redis, $boundaryKey, $decision);
            return $decision;
        }

        if ($boundaryKey !== null) {
            $cached = $redis->get($boundaryKey);
            if (is_string($cached) && $cached !== '') {
                $decoded = json_decode($cached, true);
                if (is_array($decoded) && isset($decoded['status'])) {
                    return $decoded;
                }
            }
        }

        if ($redis->get($idemKey) !== false) {
            $cachedDecision = [
                'status'         => self::STATUS_EXPIRED_CACHED,
                'reason'         => 'idle_timeout',
                'last_active_at' => $decision['last_active_at'] ?? null,
                'expires_at'     => $decision['expires_at'] ?? null,
            ];
            self::writeBoundaryCache($redis, $boundaryKey, $cachedDecision);
            return $cachedDecision;
        }

        if ($decision['status'] === self::STATUS_EXPIRED_FIRST) {
            $idemPayload = (string) json_encode([
                'login_token' => $sessionLoginToken,
                'revoked_at'  => $nowTs,
                'reason'      => 'idle_timeout',
            ], JSON_UNESCAPED_UNICODE);

            $claimed = method_exists($redis, 'set')
                ? (bool) $redis->set($idemKey, $idemPayload, ['nx', 'ex' => self::IDEMPOTENCY_TTL_SECONDS])
                : true;

            if (!$claimed) {
                $cachedDecision = [
                    'status'         => self::STATUS_EXPIRED_CACHED,
                    'reason'         => 'idle_timeout',
                    'last_active_at' => $decision['last_active_at'] ?? null,
                    'expires_at'     => $decision['expires_at'] ?? null,
                ];
                self::writeBoundaryCache($redis, $boundaryKey, $cachedDecision);
                return $cachedDecision;
            }

            if ($storedToken !== null && hash_equals($storedToken, $sessionLoginToken)) {
                $redis->del($tokenKey, $deviceKey);
            }

            $redis->setex($idleKey, self::IDEMPOTENCY_TTL_SECONDS, (string) json_encode([
                'login_token'       => $sessionLoginToken,
                'last_active_at'    => (int) ($decision['last_active_at'] ?? 0),
                'expires_at'        => (int) ($decision['expires_at'] ?? 0),
                'revoked_at'        => $nowTs,
                'revocation_reason' => 'idle_timeout',
            ], JSON_UNESCAPED_UNICODE));

            $replayPayload = $decision;
            $replayPayload['status'] = self::STATUS_EXPIRED_CACHED;
            self::writeBoundaryCache($redis, $boundaryKey, $replayPayload);

            return $decision;
        }

        if ($decision['status'] === self::STATUS_VALID_PASSIVE) {
            return $decision;
        }

        $redis->setex($idleKey, self::STATE_TTL_SECONDS, (string) json_encode([
            'login_token'       => $sessionLoginToken,
            'last_active_at'    => $decision['last_active_at'],
            'expires_at'        => $decision['expires_at'],
            'revoked_at'        => null,
            'revocation_reason' => null,
        ], JSON_UNESCAPED_UNICODE));

        if ($storedToken !== null && $storedToken !== '' && hash_equals($storedToken, $sessionLoginToken)) {
            $redis->expire($tokenKey, self::IDLE_TTL_SECONDS);
            $redis->expire($deviceKey, self::IDLE_TTL_SECONDS);
        }

        self::writeBoundaryCache($redis, $boundaryKey, $decision);
        return $decision;
    }

    /**
     * @param array<string, mixed> $decision
     */
    private static function writeBoundaryCache(object $redis, ?string $boundaryKey, array $decision): void
    {
        if ($boundaryKey === null) {
            return;
        }

        $encoded = json_encode($decision, JSON_UNESCAPED_UNICODE);
        if ($encoded !== false) {
            $redis->setex($boundaryKey, self::BOUNDARY_IDEM_TTL_SECONDS, $encoded);
        }
    }
}
