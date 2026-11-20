<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\IncomingRequest;
use Config\Services;

/**
 * Manajemen status perangkat & konsistensi layar penuh siswa (iPhone / Web / Kiosk).
 *
 * - Mendeteksi browser web iPhone/iPod secara terpusat sekaligus menolak UA palsu
 *   yang mengandung token Android/Windows Phone maupun konteks APK Android Kiosk.
 * - Menyimpan status live per (test_id, user_id) pada Redis DB 0 (`exam_device_flag:*`)
 *   dengan TTL 24 jam agar terpisah dari jawaban aktif (`exam_answers:*`).
 * - Mencatat perubahan transisi ke `exam_kiosk_events` (tanpa migrasi tabel baru)
 *   serta menyiarkan event real-time `proctor_alert` (`device_flag`) ke kanal `exam_events`.
 */
final class DeviceFlagService
{
    public const REDIS_PREFIX          = 'exam_device_flag:';
    public const REDIS_TTL_SECONDS     = 86400; // 24 jam
    public const EVENT_TYPE_AUDIT      = 'device_flag';
    public const FULLSCREEN_STATUSES   = ['active', 'denied', 'unsupported', 'exited'];
    public const ACCESS_MODES          = ['kiosk_native', 'seb_verified', 'iphone_safari_fallback', 'web_standard'];

    /**
     * Cache in-process per request untuk mencegah penulisan berulang identik
     * pada endpoint frekuensi tinggi (autosave/auto-sync) saat Redis tidak tersedia.
     *
     * @var array<string, string>
     */
    private static array $inRequestSignatures = [];

    /**
     * Bersihkan cache in-process (berguna untuk isolasi antar skenario uji PHPUnit).
     */
    public static function resetInMemoryCache(): void
    {
        self::$inRequestSignatures = [];
    }

    /**
     * Pastikan request berasal dari konteks aplikasi APK Kiosk Android.
     */
    public static function isKioskAppContext(?object $request = null): bool
    {
        $req = $request ?? self::resolveHttpRequest();
        if ($req === null || !method_exists($req, 'getHeaderLine')) {
            return false;
        }

        $kioskOrigin = rtrim((string) env('KIOSK_CORS_ORIGIN', 'https://appassets.androidplatform.net'), '/');
        $origin      = trim((string) $req->getHeaderLine('Origin'));
        $referer     = trim((string) $req->getHeaderLine('Referer'));
        $xReqWith    = trim((string) $req->getHeaderLine('X-Requested-With'));

        if ($xReqWith !== '' && strcasecmp($xReqWith, 'kiosk-bundle') === 0) {
            return true;
        }
        if ($origin !== '' && $origin === $kioskOrigin) {
            return true;
        }
        if ($referer !== '' && str_starts_with($referer, $kioskOrigin . '/')) {
            return true;
        }

        return false;
    }

    /**
     * Periksa apakah string User-Agent merepresentasikan browser iPhone/iPod web asli
     * (bukan UA kombinasi palsu berisi Android / Windows Phone).
     */
    public static function isIphoneUserAgent(string $userAgent): bool
    {
        $ua = trim($userAgent);
        if ($ua === '') {
            return false;
        }

        // Tolak UA palsu yang menyelipkan token platform lain bersama iPhone.
        if (
            stripos($ua, 'Android') !== false
            || stripos($ua, 'Windows Phone') !== false
            || stripos($ua, 'IEMobile') !== false
            || stripos($ua, 'Dalvik') !== false
            || stripos($ua, 'CrOS') !== false
        ) {
            return false;
        }

        if (preg_match('/\blike\s+(?:iPhone|iPad)\b/i', $ua)) {
            return false;
        }

        return (bool) preg_match('/\b(iPhone|iPod|iPad)\b/i', $ua);
    }

    public static function resolveAccessMode(string $deviceClass, bool $kioskBypass = false): string
    {
        if ($deviceClass === 'kiosk') {
            return 'kiosk_native';
        }
        if ($deviceClass === 'seb') {
            return 'seb_verified';
        }
        if ($deviceClass === 'iphone' && $kioskBypass) {
            return 'iphone_safari_fallback';
        }

        return 'web_standard';
    }

    /**
     * Deteksi apakah request berasal dari browser web iPhone/iPod yang sah dikecualikan
     * (selalu mengembalikan false untuk APK Android Kiosk).
     */
    public static function isIphoneBrowser(?object $request = null, ?string $uaOverride = null): bool
    {
        $req = $request ?? self::resolveHttpRequest();
        if ($req !== null && self::isKioskAppContext($req)) {
            return false;
        }

        $ua = $uaOverride ?? self::extractUserAgent($req);
        return self::isIphoneUserAgent($ua);
    }

    /**
     * Tentukan apakah browser Safari/Web iPhone diizinkan melewati gerbang
     * `require_kiosk = 1` dengan flagging:
     * - Saat `seb_enabled = 0`: perilaku lama tetap aktif (diizinkan).
     * - Saat `seb_enabled = 1`: klaim UA `SEB/` tak terverifikasi tidak pernah
     *   lolos ke fallback Safari, dan Safari biasa hanya lolos bila admin
     *   secara eksplisit mengaktifkan `seb_allow_safari_fallback`.
     */
    public static function isIphoneBrowserAllowedForKiosk(?object $request = null, ?\App\Models\SettingModel $settingModel = null): bool
    {
        $req = $request ?? self::resolveHttpRequest();
        if (!self::isIphoneBrowser($req)) {
            return false;
        }

        if (!SebService::isEnabled($settingModel)) {
            return true;
        }

        if (SebService::isSebUserAgent(self::extractUserAgent($req))) {
            return false;
        }

        return SebService::isSafariFallbackAllowed($settingModel);
    }

    /**
     * Tentukan kelas perangkat otoritatif di sisi server dari HTTP request.
     */
    public static function resolveDeviceClass(?object $request = null, ?string $uaOverride = null, int $userId = 0): string
    {
        $req = $request ?? self::resolveHttpRequest();
        if ($req !== null && self::isKioskAppContext($req)) {
            return 'kiosk';
        }

        $effectiveUserId = $userId;
        if ($effectiveUserId <= 0 && function_exists('session')) {
            try {
                $effectiveUserId = (int) session('user_id');
            } catch (\Throwable $e) {
                $effectiveUserId = 0;
            }
        }

        if ($uaOverride === null && SebService::isVerifiedRequest($req, $effectiveUserId)) {
            return 'seb';
        }

        $ua = $uaOverride ?? self::extractUserAgent($req);
        if (self::isIphoneUserAgent($ua)) {
            return 'iphone';
        }
        if ($ua !== '' && stripos($ua, 'Android') !== false) {
            return 'android_browser';
        }
        if ($ua !== '') {
            return 'desktop';
        }

        return 'unknown';
    }

    /**
     * Normalisasi dan validasi status fullscreen dari payload client.
     */
    public static function normalizeFullscreenStatus(?string $status): ?string
    {
        if ($status === null) {
            return null;
        }
        $normalized = strtolower(trim($status));
        if ($normalized === '' || !in_array($normalized, self::FULLSCREEN_STATUSES, true)) {
            return null;
        }

        return $normalized;
    }

    public static function redisKey(int $testId, int $userId): string
    {
        return self::REDIS_PREFIX . $testId . ':' . $userId;
    }

    /**
     * Catat pengecualian iPhone pada ujian `require_kiosk = 1` secara idempoten.
     * Menjaga `fullscreen_status` yang sudah dilaporkan sebelumnya agar panggilan
     * berulang (autosave/auto-sync) tidak menimpa status fullscreen maupun membanjiri audit/WS.
     */
    public static function recordIphoneBypass(
        int $testId,
        int $userId,
        string $source = '',
        ?int $attemptId = null,
        ?object $request = null,
        ?object $redis = null,
        ?BaseConnection $db = null
    ): array {
        return self::persistFlagState(
            $testId,
            $userId,
            $attemptId,
            'iphone',
            true,
            null,
            $source !== '' ? $source : 'kiosk_bypass',
            $redis,
            $db
        );
    }

    /**
     * Catat sesi Safe Exam Browser (SEB) terverifikasi secara idempoten tanpa
     * menandai `kiosk_bypass`.
     */
    public static function recordSebEntry(
        int $testId,
        int $userId,
        string $source = '',
        ?int $attemptId = null,
        ?object $request = null,
        ?object $redis = null,
        ?BaseConnection $db = null
    ): array {
        return self::persistFlagState(
            $testId,
            $userId,
            $attemptId,
            'seb',
            false,
            null,
            $source !== '' ? $source : 'seb_entry',
            $redis,
            $db
        );
    }

    /**
     * Catat hint awal perangkat saat masuk ujian (`kiosk`, `seb`, atau `iphone` pada non-kiosk)
     * tanpa mengubah `fullscreen_status` yang mungkin sudah ada.
     */
    public static function recordInitialDeviceHint(
        int $testId,
        int $userId,
        string $source = '',
        ?int $attemptId = null,
        bool $kioskRequired = false,
        ?object $request = null,
        ?object $redis = null,
        ?BaseConnection $db = null
    ): ?array {
        $deviceClass = self::resolveDeviceClass($request, null, $userId);
        if ($deviceClass === 'kiosk') {
            return self::persistFlagState(
                $testId,
                $userId,
                $attemptId,
                'kiosk',
                false,
                null,
                $source !== '' ? $source : 'kiosk_entry',
                $redis,
                $db
            );
        }

        if ($deviceClass === 'seb') {
            return self::recordSebEntry(
                $testId,
                $userId,
                $source !== '' ? $source : 'seb_entry',
                $attemptId,
                $request,
                $redis,
                $db
            );
        }

        if ($deviceClass === 'iphone') {
            return self::persistFlagState(
                $testId,
                $userId,
                $attemptId,
                'iphone',
                $kioskRequired,
                null,
                $source !== '' ? $source : 'iphone_entry',
                $redis,
                $db
            );
        }

        return null;
    }

    /**
     * Catat pelaporan eksplisit status fullscreen + perangkat dari endpoint terautentikasi.
     */
    public static function recordDeviceStatus(
        int $testId,
        int $userId,
        ?int $attemptId,
        string $deviceClass,
        bool $kioskBypass,
        string $fullscreenStatus,
        string $source = 'api/exam/device-status',
        ?object $redis = null,
        ?BaseConnection $db = null
    ): array {
        return self::persistFlagState(
            $testId,
            $userId,
            $attemptId,
            $deviceClass,
            $kioskBypass,
            $fullscreenStatus,
            $source,
            $redis,
            $db
        );
    }

    /**
     * Hydrate status perangkat & fullscreen seluruh peserta sebuah ujian.
     * Membaca Redis `exam_device_flag:{testId}:{userId}` dalam satu batch, fallback ke
     * `kiosk_live:{testId}:{userId}` bila siswa APK sudah mengirim heartbeat, dan fallback
     * ke catatan `exam_kiosk_events` terbaru apabila Redis tidak memiliki kunci terkait.
     *
     * @param int[] $userIds
     * @return array<int, array<string, mixed>> Map indexed by user_id
     */
    public static function hydrateForTest(
        int $testId,
        array $userIds,
        ?object $redis = null,
        ?BaseConnection $db = null,
        bool $resolveRedis = true
    ): array {
        $cleanUserIds = [];
        foreach ($userIds as $uid) {
            $id = (int) $uid;
            if ($id > 0) {
                $cleanUserIds[$id] = $id;
            }
        }
        $cleanUserIds = array_values($cleanUserIds);
        if ($testId <= 0 || $cleanUserIds === []) {
            return [];
        }

        $result     = [];
        $missingIds = $cleanUserIds;
        $redisConn  = $redis ?? ($resolveRedis ? self::resolveRedis() : null);

        if ($redisConn !== null) {
            try {
                $keys   = array_map(static fn (int $uid): string => self::redisKey($testId, $uid), $cleanUserIds);
                $values = $redisConn->mGet($keys);
                $stillMissing = [];
                foreach ($cleanUserIds as $idx => $uid) {
                    $raw = is_array($values) ? ($values[$idx] ?? false) : false;
                    $decoded = is_string($raw) ? json_decode($raw, true) : null;
                    if (is_array($decoded) && !empty($decoded['device_class'])) {
                        $result[$uid] = self::normalizeStoredRecord($decoded, $testId, $uid);
                    } else {
                        $stillMissing[] = $uid;
                    }
                }
                $missingIds = $stillMissing;
            } catch (\Throwable $e) {
                log_message('warning', 'DeviceFlagService::hydrateForTest gagal mGet Redis: ' . $e->getMessage());
            }
        }

        // Fallback DB dari catatan transisi `exam_kiosk_events` terbaru per siswa.
        if ($missingIds !== []) {
            try {
                $conn = $db ?? \Config\Database::connect();
                $rows = $conn->table('exam_kiosk_events')
                    ->select('id, student_id, event_details, created_at')
                    ->where('exam_session_id', $testId)
                    ->where('event_type', self::EVENT_TYPE_AUDIT)
                    ->whereIn('student_id', $missingIds)
                    ->orderBy('id', 'DESC')
                    ->get()
                    ->getResultArray();

                $foundFromDb = [];
                foreach ($rows as $row) {
                    $uid = (int) ($row['student_id'] ?? 0);
                    if ($uid <= 0 || isset($foundFromDb[$uid])) {
                        continue;
                    }
                    $details = json_decode((string) ($row['event_details'] ?? ''), true);
                    if (!is_array($details)) {
                        continue;
                    }
                    if (!isset($details['updated_at']) && !empty($row['created_at'])) {
                        $ts = strtotime((string) $row['created_at']);
                        if ($ts !== false) {
                            $details['updated_at'] = $ts;
                        }
                    }
                    $foundFromDb[$uid] = self::normalizeStoredRecord($details, $testId, $uid);
                    $result[$uid]      = $foundFromDb[$uid];
                }

                $missingIds = array_values(array_filter(
                    $missingIds,
                    static fn (int $uid): bool => !isset($foundFromDb[$uid])
                ));
            } catch (\Throwable $e) {
                log_message('warning', 'DeviceFlagService::hydrateForTest fallback DB gagal: ' . $e->getMessage());
            }
        }

        // Fallback terakhir untuk siswa Kiosk APK yang mengirim heartbeat sebelum entry flag dicatat.
        if ($missingIds !== [] && $redisConn !== null) {
            try {
                $kioskKeys = array_map(static fn (int $uid): string => "kiosk_live:{$testId}:{$uid}", $missingIds);
                foreach ($missingIds as $idx => $uid) {
                    $hb = $redisConn->hGetAll($kioskKeys[$idx]);
                    if (is_array($hb) && $hb !== [] && !empty($hb['ts'])) {
                        $result[$uid] = [
                            'test_id'           => $testId,
                            'user_id'           => $uid,
                            'attempt_id'        => null,
                            'device_class'      => 'kiosk',
                            'kiosk_bypass'      => false,
                            'access_mode'       => 'kiosk_native',
                            'fullscreen_status' => '',
                            'updated_at'        => (int) $hb['ts'],
                        ];
                    }
                }
            } catch (\Throwable $e) {
                log_message('warning', 'DeviceFlagService::hydrateForTest cek kiosk_live gagal: ' . $e->getMessage());
            }
        }

        return $result;
    }

    private static function persistFlagState(
        int $testId,
        int $userId,
        ?int $attemptId,
        string $deviceClass,
        bool $kioskBypass,
        ?string $fullscreenStatus,
        string $source,
        ?object $redis = null,
        ?BaseConnection $db = null
    ): array {
        $now       = time();
        $redisConn = $redis ?? self::resolveRedis();
        $key       = self::redisKey($testId, $userId);
        $previous  = null;

        if ($redisConn !== null) {
            try {
                $rawPrev = $redisConn->get($key);
                if (is_string($rawPrev) && $rawPrev !== '') {
                    $decoded = json_decode($rawPrev, true);
                    if (is_array($decoded)) {
                        $previous = $decoded;
                    }
                }
            } catch (\Throwable $e) {
                log_message('warning', 'DeviceFlagService gagal baca Redis: ' . $e->getMessage());
            }
        }

        $effectiveFullscreen = $fullscreenStatus ?? (string) ($previous['fullscreen_status'] ?? '');
        $effectiveKioskBypass = $kioskBypass || (!empty($previous['kiosk_bypass']) && $deviceClass === 'iphone');
        $effectiveAttemptId  = ($attemptId !== null && $attemptId > 0)
            ? $attemptId
            : (isset($previous['attempt_id']) && (int) $previous['attempt_id'] > 0 ? (int) $previous['attempt_id'] : null);

        $record = [
            'test_id'           => $testId,
            'user_id'           => $userId,
            'attempt_id'        => $effectiveAttemptId,
            'device_class'      => $deviceClass,
            'kiosk_bypass'      => $effectiveKioskBypass,
            'access_mode'       => self::resolveAccessMode($deviceClass, $effectiveKioskBypass),
            'fullscreen_status' => $effectiveFullscreen,
            'updated_at'        => $now,
        ];

        $prevSig = $previous !== null
            ? self::transitionSignature(
                (string) ($previous['device_class'] ?? ''),
                !empty($previous['kiosk_bypass']),
                (string) ($previous['fullscreen_status'] ?? '')
            )
            : ($redisConn === null ? (self::$inRequestSignatures["{$testId}:{$userId}"] ?? '') : '');

        $nextSig = self::transitionSignature($deviceClass, $effectiveKioskBypass, $effectiveFullscreen);
        $changed = ($prevSig !== $nextSig);

        self::$inRequestSignatures["{$testId}:{$userId}"] = $nextSig;

        if ($redisConn !== null) {
            try {
                $redisConn->setex($key, self::REDIS_TTL_SECONDS, json_encode($record, JSON_UNESCAPED_UNICODE));
            } catch (\Throwable $e) {
                log_message('warning', 'DeviceFlagService gagal simpan Redis: ' . $e->getMessage());
            }
        }

        if ($changed) {
            self::writeAuditEvent($testId, $userId, array_merge($record, ['source' => $source]), $db);
            self::publishProctorEvent($testId, array_merge($record, ['source' => $source]), $redisConn);
        }

        return $record;
    }

    private static function transitionSignature(string $deviceClass, bool $kioskBypass, string $fullscreenStatus): string
    {
        return $deviceClass . '|' . ($kioskBypass ? '1' : '0') . '|' . $fullscreenStatus;
    }

    private static function writeAuditEvent(int $testId, int $userId, array $details, ?BaseConnection $db = null): void
    {
        if ($testId <= 0 || $userId <= 0) {
            return;
        }

        try {
            $conn = $db ?? \Config\Database::connect();
            $conn->table('exam_kiosk_events')->insert([
                'exam_session_id' => $testId,
                'student_id'      => $userId,
                'event_type'      => self::EVENT_TYPE_AUDIT,
                'event_details'   => json_encode($details, JSON_UNESCAPED_UNICODE),
                'created_at'      => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'DeviceFlagService audit exam_kiosk_events gagal: ' . $e->getMessage());
        }
    }

    private static function publishProctorEvent(int $testId, array $payload, ?object $redisConn = null): void
    {
        if ($redisConn === null || $testId <= 0) {
            return;
        }

        try {
            $redisConn->publish('exam_events', json_encode([
                'event'   => 'proctor_alert',
                'test_id' => $testId,
                'data'    => array_merge(['event' => 'device_flag'], $payload),
            ], JSON_UNESCAPED_UNICODE));
        } catch (\Throwable $e) {
            log_message('warning', 'DeviceFlagService publish exam_events gagal: ' . $e->getMessage());
        }
    }

    private static function normalizeStoredRecord(array $raw, int $testId, int $userId): array
    {
        $deviceClass = (string) ($raw['device_class'] ?? '');
        $kioskBypass = !empty($raw['kiosk_bypass']);
        $accessMode  = isset($raw['access_mode']) && in_array((string) $raw['access_mode'], self::ACCESS_MODES, true)
            ? (string) $raw['access_mode']
            : self::resolveAccessMode($deviceClass, $kioskBypass);

        return [
            'test_id'           => $testId,
            'user_id'           => $userId,
            'attempt_id'        => isset($raw['attempt_id']) && (int) $raw['attempt_id'] > 0 ? (int) $raw['attempt_id'] : null,
            'device_class'      => $deviceClass,
            'kiosk_bypass'      => $kioskBypass,
            'access_mode'       => $accessMode,
            'fullscreen_status' => (string) ($raw['fullscreen_status'] ?? ''),
            'updated_at'        => isset($raw['updated_at']) ? (int) $raw['updated_at'] : null,
        ];
    }

    private static function resolveHttpRequest(): ?IncomingRequest
    {
        if (!class_exists(Services::class)) {
            return null;
        }
        try {
            $req = Services::request();
            return $req instanceof IncomingRequest ? $req : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function extractUserAgent(?object $request): string
    {
        if ($request !== null && method_exists($request, 'getHeaderLine')) {
            $ua = trim((string) $request->getHeaderLine('User-Agent'));
            if ($ua !== '') {
                return $ua;
            }
            if (method_exists($request, 'getServer')) {
                $srvUa = trim((string) ($request->getServer('HTTP_USER_AGENT') ?? ''));
                if ($srvUa !== '') {
                    return $srvUa;
                }
            }
        }

        return isset($_SERVER['HTTP_USER_AGENT']) ? trim((string) $_SERVER['HTTP_USER_AGENT']) : '';
    }

    private static function resolveRedis(): ?object
    {
        try {
            return RedisClient::getInstance();
        } catch (\Throwable $e) {
            return null;
        }
    }
}
