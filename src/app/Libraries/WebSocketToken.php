<?php

namespace App\Libraries;

/**
 * Koordinasi penerbitan, rotasi, pencabutan, dan pemeriksaan versi autentikasi
 * untuk token WebSocket siswa (`ws_student_token:*`) maupun pengawas
 * (`ws_proctor_token:*`).
 *
 * Invarian:
 * 1. Format token wajib 32 karakter heksadesimal (`bin2hex(random_bytes(16))`),
 *    sejajar dengan validasi pola `/^[a-f0-9]{32}$/i` pada `KioskController::canExit()`.
 * 2. Setiap `attempt_id` hanya memiliki maksimal satu `ws_student_token` aktif
 *    yang ditautkan melalui kunci balik `attempt_ws_token:{attemptId}` baik pada
 *    jalur web dinamis (`ExamController::take()`) maupun jalur statis/bundle
 *    (`ExamApiController::init()`).
 */
final class WebSocketToken
{
    public const TTL_SECONDS = 14400; // 4 jam
    public const HEARTBEAT_ROTATION_GRACE_SECONDS = 30; // Cegah 401 palsu pada heartbeat in-flight saat reload/exam/init

    public static function studentTokenKey(string $token): string
    {
        return "ws_student_token:{$token}";
    }

    public static function heartbeatTokenKey(string $token): string
    {
        return "kiosk_hb_token:{$token}";
    }

    public static function attemptHeartbeatTokenKey(int|string $attemptId): string
    {
        return "attempt_hb_token:{$attemptId}";
    }

    public static function proctorTokenKey(string $token): string
    {
        return "ws_proctor_token:{$token}";
    }

    public static function attemptTokenKey(int|string $attemptId): string
    {
        return "attempt_ws_token:{$attemptId}";
    }

    public static function userAttemptsKey(int|string $userId): string
    {
        return "user_ws_attempts:{$userId}";
    }

    public static function userProctorTokensKey(int|string $userId): string
    {
        return "user_ws_proctor_tokens:{$userId}";
    }

    /**
     * Terbitkan token WebSocket siswa baru sambil mencabut token lama milik
     * attempt yang sama bila ada.
     */
    public static function issueStudentToken(
        int $userId,
        int $attemptId,
        int $testId,
        int $authVersion = 1,
        ?object $redis = null,
        bool $resolveRedis = true,
        ?string $loginToken = null
    ): string {
        $token  = bin2hex(random_bytes(16));
        $client = $redis ?? ($resolveRedis ? RedisClient::getInstance() : null);

        if ($client === null) {
            return $token;
        }

        try {
            $attemptKey = self::attemptTokenKey($attemptId);
            $previous   = $client->get($attemptKey);
            if (is_string($previous) && $previous !== '') {
                $client->del(self::studentTokenKey($previous));
            }

            $payloadArr = [
                'user_id'      => $userId,
                'attempt_id'   => $attemptId,
                'test_id'      => $testId,
                'auth_version' => SessionInvalidation::normalizeVersion($authVersion),
            ];
            if (is_string($loginToken) && $loginToken !== '') {
                $payloadArr['login_token'] = $loginToken;
            }
            $payload = json_encode($payloadArr, JSON_UNESCAPED_UNICODE);

            $client->setex(self::studentTokenKey($token), self::TTL_SECONDS, (string) $payload);
            $client->setex($attemptKey, self::TTL_SECONDS, $token);
            if ($userId > 0 && $attemptId > 0 && method_exists($client, 'sAdd')) {
                $attemptsKey = self::userAttemptsKey($userId);
                $client->sAdd($attemptsKey, (string) $attemptId);
                if (method_exists($client, 'expire')) {
                    $client->expire($attemptsKey, self::TTL_SECONDS);
                }
            }
            self::ensureAuthStateInRedis($client, $userId);
        } catch (\Throwable $e) {
            log_message('error', 'WebSocketToken::issueStudentToken gagal menulis ke Redis: ' . $e->getMessage());
        }

        return $token;
    }

    /**
     * Terbitkan token khusus heartbeat kiosk (`kiosk_hb_token:*`) yang terpisah
     * dari `ws_student_token:*` sehingga pencabutan WebSocket saat `proctor_eject`
     * tidak ikut memicu 401 pada `/kiosk-heartbeat.php`.
     *
     * Token ini tetap tunduk pada `auth_version`, `is_active`, `login_token`, dan `DeviceBan`.
     */
    public static function issueHeartbeatToken(
        int $userId,
        int $attemptId,
        int $testId,
        int $authVersion = 1,
        ?object $redis = null,
        bool $resolveRedis = true,
        ?string $loginToken = null,
        ?string $deviceId = null
    ): string {
        $token  = bin2hex(random_bytes(16));
        $client = $redis ?? ($resolveRedis ? RedisClient::getInstance() : null);

        if ($client === null) {
            return $token;
        }

        try {
            $attemptHbKey = self::attemptHeartbeatTokenKey($attemptId);
            $previous     = $client->get($attemptHbKey);
            if (is_string($previous) && $previous !== '' && $previous !== $token) {
                if (method_exists($client, 'expire')) {
                    $client->expire(self::heartbeatTokenKey($previous), self::HEARTBEAT_ROTATION_GRACE_SECONDS);
                } else {
                    $client->del(self::heartbeatTokenKey($previous));
                }
            }

            $payloadArr = [
                'user_id'      => $userId,
                'attempt_id'   => $attemptId,
                'test_id'      => $testId,
                'auth_version' => SessionInvalidation::normalizeVersion($authVersion),
                'purpose'      => 'kiosk_heartbeat',
            ];
            if (is_string($loginToken) && $loginToken !== '') {
                $payloadArr['login_token'] = $loginToken;
            }
            $trimmedDevice = is_string($deviceId) ? trim($deviceId) : '';
            if ($trimmedDevice !== '' && DeviceBan::isValidDeviceId($trimmedDevice)) {
                $payloadArr['device_id'] = $trimmedDevice;
            }
            $payload = json_encode($payloadArr, JSON_UNESCAPED_UNICODE);

            $client->setex(self::heartbeatTokenKey($token), self::TTL_SECONDS, (string) $payload);
            $client->setex($attemptHbKey, self::TTL_SECONDS, $token);
            self::ensureAuthStateInRedis($client, $userId);
        } catch (\Throwable $e) {
            log_message('error', 'WebSocketToken::issueHeartbeatToken gagal menulis ke Redis: ' . $e->getMessage());
        }

        return $token;
    }

    /**
     * Terbitkan token WebSocket pengawas dengan mengikat `user_id`, `test_id`,
     * dan `auth_version` saat ini.
     *
     * Mengembalikan `null` apabila Redis tidak tersedia atau penulisan gagal
     * agar pemanggil (controller) tahu secara eksplisit bahwa kanal WS belum siap
     * dan langsung mengaktifkan mode polling HTTP tanpa jeda retry sia-sia.
     */
    public static function issueProctorToken(
        int $userId,
        int $testId,
        int $authVersion = 1,
        ?object $redis = null,
        bool $resolveRedis = true
    ): ?string {
        $token  = bin2hex(random_bytes(16));
        $client = $redis ?? ($resolveRedis ? RedisClient::getInstance() : null);

        if ($client === null) {
            return null;
        }

        try {
            $payload = json_encode([
                'user_id'      => $userId,
                'test_id'      => $testId,
                'auth_version' => SessionInvalidation::normalizeVersion($authVersion),
            ], JSON_UNESCAPED_UNICODE);

            $written = $client->setex(self::proctorTokenKey($token), self::TTL_SECONDS, (string) $payload);
            if ($written === false) {
                log_message('error', 'WebSocketToken::issueProctorToken setex mengembalikan false untuk user #' . $userId);
                return null;
            }

            if ($userId > 0 && method_exists($client, 'sAdd')) {
                $proctorTokensKey = self::userProctorTokensKey($userId);
                $client->sAdd($proctorTokensKey, $token);
                if (method_exists($client, 'expire')) {
                    $client->expire($proctorTokensKey, self::TTL_SECONDS);
                }
            }

            self::ensureAuthStateInRedis($client, $userId);
            return $token;
        } catch (\Throwable $e) {
            log_message('error', 'WebSocketToken::issueProctorToken gagal menulis ke Redis: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Cabut token WebSocket milik satu attempt beserta kunci indeks baliknya.
     */
    public static function revokeAttemptToken(
        int $attemptId,
        ?object $redis = null,
        bool $resolveRedis = true
    ): bool {
        if ($attemptId <= 0) {
            return false;
        }

        $client = $redis ?? ($resolveRedis ? RedisClient::getInstance() : null);
        if ($client === null) {
            return false;
        }

        try {
            $attemptKey = self::attemptTokenKey($attemptId);
            $token      = $client->get($attemptKey);
            if (is_string($token) && $token !== '') {
                $client->del(self::studentTokenKey($token));
            }
            $client->del($attemptKey);
            return true;
        } catch (\Throwable $e) {
            log_message('error', "WebSocketToken::revokeAttemptToken gagal untuk attempt #{$attemptId}: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Cabut token WebSocket untuk daftar attempt milik pengguna (mis. saat akun dikunci).
     *
     * @param array<int, int|string> $attemptIds
     */
    public static function revokeUserAttemptTokens(
        int $userId,
        array $attemptIds,
        ?object $redis = null,
        bool $resolveRedis = true
    ): int {
        $client = $redis ?? ($resolveRedis ? RedisClient::getInstance() : null);
        if ($client === null) {
            return 0;
        }

        $seen  = [];
        $count = 0;

        foreach ($attemptIds as $rawId) {
            $attemptId = (int) $rawId;
            if ($attemptId <= 0 || isset($seen[$attemptId])) {
                continue;
            }
            $seen[$attemptId] = true;

            if (self::revokeAttemptToken($attemptId, $client, false)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Cabut seluruh token WebSocket siswa milik user tanpa query SQL melalui
     * indeks set `user_ws_attempts:{userId}` di Redis.
     */
    public static function revokeAllForUser(
        int $userId,
        ?object $redis = null,
        bool $resolveRedis = true
    ): int {
        if ($userId <= 0) {
            return 0;
        }

        $client = $redis ?? ($resolveRedis ? RedisClient::getInstance() : null);
        if ($client === null) {
            return 0;
        }

        $count = 0;
        try {
            $attemptsKey = self::userAttemptsKey($userId);
            if (method_exists($client, 'sMembers')) {
                $attemptIds = $client->sMembers($attemptsKey);
                if (is_array($attemptIds) && $attemptIds !== []) {
                    $count += self::revokeUserAttemptTokens($userId, $attemptIds, $client, false);
                }
            }
            $client->del($attemptsKey);

            $proctorTokensKey = self::userProctorTokensKey($userId);
            if (method_exists($client, 'sMembers')) {
                $proctorTokens = $client->sMembers($proctorTokensKey);
                if (is_array($proctorTokens) && $proctorTokens !== []) {
                    foreach ($proctorTokens as $ptoken) {
                        if (is_string($ptoken) && $ptoken !== '') {
                            $client->del(self::proctorTokenKey($ptoken));
                            $count++;
                        }
                    }
                }
            }
            $client->del($proctorTokensKey);
        } catch (\Throwable $e) {
            log_message('warning', "WebSocketToken::revokeAllForUser gagal untuk user #{$userId}: " . $e->getMessage());
        }

        return $count;
    }

    /**
     * Urai JSON snapshot `user_auth_state:{userId}` dari Redis menjadi array
     * tervalidasi, atau `null` bila key belum ada / korup.
     *
     * @return array<string, mixed>|null
     */
    public static function parseAuthStateJson(mixed $raw): ?array
    {
        if (!is_string($raw) || $raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !array_key_exists('is_active', $decoded) || !array_key_exists('auth_version', $decoded)) {
            return null;
        }

        return [
            'auth_version' => SessionInvalidation::normalizeVersion($decoded['auth_version']),
            'is_active'    => (int) $decoded['is_active'],
            'role'         => (string) ($decoded['role'] ?? ''),
        ];
    }

    /**
     * Evaluasi murni tanpa I/O apakah payload token WS masih diizinkan oleh
     * state autentikasi pengguna di Redis.
     *
     * Bersifat fail-closed: bila `$authState === null` (miss / ter-evict /
     * kedaluwarsa di Redis), koneksi ditolak sehingga token lama tidak pernah
     * lolos akibat absennya snapshot state.
     *
     * @param array<string, mixed>      $tokenData
     * @param array<string, mixed>|null $authState
     */
    public static function isTokenAllowedByAuthState(array $tokenData, ?array $authState): bool
    {
        if ($authState === null) {
            return false;
        }

        if (((int) ($authState['is_active'] ?? 0)) !== 1) {
            return false;
        }

        $tokenAuth = SessionInvalidation::normalizeVersion($tokenData['auth_version'] ?? 1);
        $stateAuth = SessionInvalidation::normalizeVersion($authState['auth_version'] ?? 1);

        return $tokenAuth >= $stateAuth;
    }

    /**
     * Pastikan `user_auth_state:{userId}` ada dan TTL-nya diperpanjang ke
     * `SessionInvalidation::STATE_TTL_SECONDS` saat token WS baru diterbitkan.
     * Saat cache miss di Redis dan konteks CI4/DB aktif tersedia, baca baris
     * user dari MariaDB (bukan mengarang state aktif).
     */
    private static function ensureAuthStateInRedis(object $client, int $userId): void
    {
        if ($userId <= 0) {
            return;
        }

        $stateKey = SessionInvalidation::stateKey($userId);
        $existing = $client->get($stateKey);
        if (self::parseAuthStateJson($existing) !== null) {
            if (method_exists($client, 'expire')) {
                $client->expire($stateKey, SessionInvalidation::STATE_TTL_SECONDS);
            }
            return;
        }

        if (!class_exists(\Config\Database::class, false)) {
            return;
        }

        try {
            $db  = \Config\Database::connect();
            $row = $db->table('users')
                ->select('*')
                ->where('id', $userId)
                ->get()
                ->getRow();

            if (!$row || !empty($row->deleted_at)) {
                $state = [
                    'auth_version'        => PHP_INT_MAX,
                    'cred_version'        => PHP_INT_MAX,
                    'cred_grace_until_ts' => null,
                    'is_active'           => 0,
                    'role'                => '',
                ];
            } else {
                $state = UserAuthState::fromUserRow($row);
            }

            $client->setex(
                $stateKey,
                SessionInvalidation::STATE_TTL_SECONDS,
                (string) json_encode($state, JSON_UNESCAPED_UNICODE)
            );
        } catch (\Throwable $e) {
            log_message('warning', "WebSocketToken::ensureAuthStateInRedis gagal menyegarkan DB untuk user #{$userId}: " . $e->getMessage());
        }
    }
}
