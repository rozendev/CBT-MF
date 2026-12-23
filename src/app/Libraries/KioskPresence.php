<?php

namespace App\Libraries;

/**
 * Gerbang "ujian ini wajib dikerjakan lewat aplikasi kiosk".
 *
 * Buktinya bukan rahasia di dalam APK — apa pun yang disembunyikan di sana
 * bisa dibongkar — melainkan KONSISTENSI: hanya aplikasi native yang mengirim
 * heartbeat 15 detikan ke /kiosk-heartbeat.php, dan heartbeat itu menulis
 * kiosk_live:{testId}:{userId} di Redis. Tab browser biasa tidak punya jejak
 * itu sama sekali, jadi tulisan jawabannya ditolak.
 *
 * Ini sengaja TIDAK bergantung pada deteksi root atau attestation perangkat:
 * perangkat pengujian sekolah ini di-root, dan gerbang yang memblokir root
 * akan memblokir pengujiannya sendiri.
 *
 * Batasnya jujur: siswa yang mau menulis skrip heartbeat sendiri tetap bisa
 * lolos. Yang ditutup di sini adalah jalur termudah — "buka Chrome, kerjakan
 * ujian" — dan setiap penyimpangan meninggalkan catatan di exam_kiosk_events.
 */
class KioskPresence
{
    /** Heartbeat masih segar dan perangkat dianggap online penuh (heartbeat 5s). */
    public const ONLINE_SECONDS = PresencePolicy::KIOSK_ONLINE_FRESH_SECONDS;

    /**
     * Heartbeat dianggap hidup bila umurnya di bawah ini. Aplikasi mengirim
     * tiap 5 detik (Protobuf) dan mundur ke 30 detik saat jaringan bermasalah,
     * jadi 45 detik memberi ruang toleransi jitter/backoff tanpa false-positive.
     */
    public const STALE_SECONDS = PresencePolicy::KIOSK_STALE_FRESH_SECONDS;

    /** Batas umur heartbeat sebelum cron `kiosk:prune` membersihkan key & mencatat offline. */
    public const PRUNE_SECONDS = 120;

    /** TTL Redis key `kiosk_live:*` (> PRUNE_SECONDS agar audit offline sempat berjalan). */
    public const LIVE_TTL_SECONDS = 240;

    /**
     * Jeda sesudah attempt dibuat sebelum gerbang mulai berlaku. Heartbeat
     * pertama baru terkirim ~15 detik setelah halaman ujian siap, dan token-nya
     * sendiri baru lahir di exam/init — tanpa jeda ini setiap ujian akan
     * tertolak pada detik pertamanya.
     */
    public const GRACE_SECONDS = 120;

    public const PHASE_ENTRY = 'entry';
    public const PHASE_WORK  = 'work';

    public const ENTRY_GRACE_TTL_SECONDS = 120;

    /**
     * Jendela singkat sesudah /api/exam/init pada attempt lanjutan (resumed >120s)
     * agar autosave pertama dari APK Kiosk tidak ditolak 403 sebelum heartbeat
     * periodik 15 detik pertama sempat tiba di /kiosk-heartbeat.php.
     */
    public const WORK_HEARTBEAT_WARMUP_SECONDS = 25;

    public const MODES = [
        'not_required',
        'seb_verified',
        'iphone_safari_fallback',
        'kiosk_startup_grace',
        'kiosk_entry_grace',
        'kiosk_native',
        'redis_unavailable',
        'blocked',
    ];

    public const REASONS = [
        '',
        'seb_verified',
        'iphone_bypass',
        'iphone_safari_fallback',
        'kiosk_startup_grace',
        'kiosk_entry_grace',
        'kiosk_work_warmup',
        'kiosk_native',
        'redis_unavailable',
        'no_heartbeat',
        'stale_heartbeat',
        'no_attempt',
        'seb_unverified',
        'seb_config_mismatch',
        'seb_required',
        'device_banned',
        'device_mismatch',
        'no_kiosk_session',
        'kiosk_required',
    ];

    public static function entryGraceKey(int $testId, int $userId): string
    {
        return "kiosk_entry_grace:{$testId}:{$userId}";
    }

    public static function workWarmupKey(int $testId, int $userId): string
    {
        return "kiosk_work_warmup:{$testId}:{$userId}";
    }

    /**
     * Berikan jendela warmup singkat (25 detik) sesudah /api/exam/init untuk
     * konteks APK Kiosk terverifikasi sementara menunggu heartbeat pertama (15s).
     */
    public static function grantWorkHeartbeatWarmup(
        int $testId,
        int $userId,
        int $ttlSeconds = self::WORK_HEARTBEAT_WARMUP_SECONDS,
        ?object $redisOverride = null
    ): bool {
        if ($testId <= 0 || $userId <= 0 || $ttlSeconds <= 0) {
            return false;
        }
        $redis = $redisOverride ?? RedisClient::getInstance();
        if (!$redis) {
            return false;
        }
        try {
            if (method_exists($redis, 'setex')) {
                $redis->setex(self::workWarmupKey($testId, $userId), $ttlSeconds, (string) time());
                return true;
            }
            if (method_exists($redis, 'set')) {
                $redis->set(self::workWarmupKey($testId, $userId), (string) time());
                if (method_exists($redis, 'expire')) {
                    $redis->expire(self::workWarmupKey($testId, $userId), $ttlSeconds);
                }
                return true;
            }
        } catch (\Throwable $e) {
            log_message('warning', 'KioskPresence::grantWorkHeartbeatWarmup gagal: ' . $e->getMessage());
        }
        return false;
    }

    public static function hasWorkHeartbeatWarmup(int $testId, int $userId, ?object $redisOverride = null): bool
    {
        if ($testId <= 0 || $userId <= 0) {
            return false;
        }
        $redis = $redisOverride ?? RedisClient::getInstance();
        if (!$redis) {
            return false;
        }
        try {
            $val = $redis->get(self::workWarmupKey($testId, $userId));
            return $val !== false && $val !== null && $val !== '';
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Berikan jendela aman sementara untuk fase entry (/api/exam/init, /student/exam/take)
     * sebelum APK menerima ws_token baru dan mengirim heartbeat pertama.
     */
    public static function grantEntryGrace(
        int $testId,
        int $userId,
        int $ttlSeconds = self::ENTRY_GRACE_TTL_SECONDS,
        ?object $redisOverride = null
    ): bool {
        if ($testId <= 0 || $userId <= 0 || $ttlSeconds <= 0) {
            return false;
        }
        $redis = $redisOverride ?? RedisClient::getInstance();
        if (!$redis) {
            return false;
        }
        try {
            if (method_exists($redis, 'setex')) {
                $redis->setex(self::entryGraceKey($testId, $userId), $ttlSeconds, (string) time());
                return true;
            }
            if (method_exists($redis, 'set')) {
                $redis->set(self::entryGraceKey($testId, $userId), (string) time());
                if (method_exists($redis, 'expire')) {
                    $redis->expire(self::entryGraceKey($testId, $userId), $ttlSeconds);
                }
                return true;
            }
        } catch (\Throwable $e) {
            log_message('warning', 'KioskPresence::grantEntryGrace gagal: ' . $e->getMessage());
        }
        return false;
    }

    public static function hasEntryGrace(int $testId, int $userId, ?object $redisOverride = null): bool
    {
        if ($testId <= 0 || $userId <= 0) {
            return false;
        }
        $redis = $redisOverride ?? RedisClient::getInstance();
        if (!$redis) {
            return false;
        }
        try {
            $val = $redis->get(self::entryGraceKey($testId, $userId));
            return $val !== false && $val !== null && $val !== '';
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Pastikan request entry berasal dari sesi APK Kiosk yang sah atau sudah
     * diberi grace eksplisit (resume_kiosk / extendTime reopen / start), tanpa
     * mengizinkan browser reguler ataupun perangkat yang diblokir / bentrok sesi.
     */
    public static function hasVerifiedKioskEntryContext(
        int $testId,
        int $userId,
        ?object $request = null,
        ?object $redisOverride = null
    ): bool {
        if ($testId <= 0 || $userId <= 0) {
            return false;
        }

        $candidateDeviceId = self::extractCandidateDeviceId($request);
        if ($candidateDeviceId !== '' && DeviceBan::isBanned($candidateDeviceId)) {
            return false;
        }

        $redis       = $redisOverride ?? RedisClient::getInstance();
        $boundDevice = '';
        if ($redis) {
            try {
                $rawBound = $redis->get(SessionTakeover::deviceKey($userId));
                if (is_string($rawBound)) {
                    $boundDevice = trim($rawBound);
                }
            } catch (\Throwable $e) {
                $boundDevice = '';
            }
        }

        if ($boundDevice !== '') {
            if (DeviceBan::isBanned($boundDevice)) {
                return false;
            }
            if ($candidateDeviceId !== '' && $candidateDeviceId !== $boundDevice) {
                return false;
            }
        }

        if (self::hasEntryGrace($testId, $userId, $redisOverride)) {
            return true;
        }

        if (!DeviceFlagService::isKioskAppContext($request)) {
            return false;
        }

        // APK teridentifikasi lewat context Origin/X-Requested-With tanpa device mismatch/ban:
        // berikan grace entry agar init/take tetap lolos sambil menunggu heartbeat pertama.
        self::grantEntryGrace($testId, $userId, self::ENTRY_GRACE_TTL_SECONDS, $redisOverride);
        return true;
    }

    private static function extractCandidateDeviceId(?object $request = null): string
    {
        if ($request === null) {
            return '';
        }
        if (method_exists($request, 'getHeaderLine')) {
            $hdr = trim((string) $request->getHeaderLine('X-Kiosk-Device-Id'));
            if ($hdr !== '') {
                return $hdr;
            }
        }
        if (method_exists($request, 'getGet')) {
            $getDev = trim((string) ($request->getGet('device_id') ?? ''));
            if ($getDev !== '') {
                return $getDev;
            }
        }
        if (method_exists($request, 'getPost')) {
            $postDev = trim((string) ($request->getPost('device_id') ?? ''));
            if ($postDev !== '') {
                return $postDev;
            }
        }
        return '';
    }

    public static function isRequired($test): bool
    {
        return $test !== null && (int) ($test->require_kiosk ?? 0) === 1;
    }

    /**
     * @param object|null $test    Baris tests (butuh require_kiosk).
     * @param object|null $attempt Baris test_attempts (butuh started_at/created_at).
     *
     * @return array{ok: bool, mode: string, reason: string, kiosk_bypass?: bool, seb_verified?: bool} reason kosong atau label mode bila lolos.
     */
    public static function check(
        $test,
        $attempt,
        int $userId,
        ?object $request = null,
        ?object $redisOverride = null,
        string $phase = self::PHASE_WORK
    ): array {
        if (!self::isRequired($test)) {
            return ['ok' => true, 'mode' => 'not_required', 'reason' => '', 'kiosk_bypass' => false];
        }

        $attemptId = isset($attempt->id) ? (int) $attempt->id : null;

        // Jalur utama iOS/SEB: verifikasi kriptografis ConfigKey + sesi/Redis.
        if (SebService::isVerifiedRequest($request, $userId, $redisOverride)) {
            DeviceFlagService::recordSebEntry(
                (int) $test->id,
                $userId,
                'kiosk_presence',
                $attemptId,
                $request,
                $redisOverride
            );
            return [
                'ok'           => true,
                'mode'         => 'seb_verified',
                'reason'       => 'seb_verified',
                'kiosk_bypass' => false,
                'seb_verified' => true,
            ];
        }

        // Jika SEB aktif: klaim UA SEB tak terverifikasi (atau ConfigKey mismatch) dan
        // Safari iOS (saat fallback dimatikan) harus ditolak eksplisit tanpa menunggu grace 120 detik.
        if (SebService::isEnabled()) {
            if (SebService::isSebRequest($request)) {
                $sebReason = SebService::denyAuditReason($request, null, $userId, $redisOverride);
                $reason    = in_array($sebReason, ['seb_config_mismatch', 'seb_unverified'], true)
                    ? $sebReason
                    : 'seb_unverified';
                return ['ok' => false, 'mode' => 'blocked', 'reason' => $reason, 'kiosk_bypass' => false];
            }
            if (SebService::shouldOfferLaunch($request) && !SebService::isSafariFallbackAllowed()) {
                return ['ok' => false, 'mode' => 'blocked', 'reason' => 'seb_required', 'kiosk_bypass' => false];
            }
        }

        // Pengecualian ber-flag untuk browser iPhone/iPad/iPod web asli saat SEB
        // nonaktif atau fallback Safari diizinkan eksplisit oleh admin.
        if (DeviceFlagService::isIphoneBrowserAllowedForKiosk($request)) {
            DeviceFlagService::recordIphoneBypass(
                (int) $test->id,
                $userId,
                'kiosk_presence',
                $attemptId,
                $request,
                $redisOverride
            );
            return [
                'ok'           => true,
                'mode'         => 'iphone_safari_fallback',
                'reason'       => 'iphone_bypass',
                'kiosk_bypass' => true,
            ];
        }

        if ($attempt !== null) {
            $startedAt = $attempt->started_at ?? $attempt->created_at ?? null;
            if ($startedAt !== null) {
                $startedTs = strtotime((string) $startedAt);
                if ($startedTs !== false && (time() - $startedTs) < self::GRACE_SECONDS) {
                    return ['ok' => true, 'mode' => 'kiosk_startup_grace', 'reason' => '', 'kiosk_bypass' => false];
                }
            }
        }

        if ($phase === self::PHASE_ENTRY
            && self::hasVerifiedKioskEntryContext((int) $test->id, $userId, $request, $redisOverride)
        ) {
            return [
                'ok'           => true,
                'mode'         => 'kiosk_entry_grace',
                'reason'       => 'kiosk_entry_grace',
                'kiosk_bypass' => false,
            ];
        }

        $redis = $redisOverride ?? RedisClient::getInstance();
        if (!$redis) {
            // Redis tumbang bukan salah siswa. Gagal-terbuka pada check gerbang,
            // tetapi mode/reason tetap diekspos secara eksplisit agar tidak menyamar offline.
            log_message('warning', 'KioskPresence: Redis tidak tersedia, gerbang kiosk dilewati.');
            return ['ok' => true, 'mode' => 'redis_unavailable', 'reason' => 'redis_unavailable', 'kiosk_bypass' => false];
        }

        try {
            $ts = $redis->hGet("kiosk_live:" . (int) $test->id . ":" . $userId, 'ts');
        } catch (\Throwable $e) {
            log_message('warning', 'KioskPresence: gagal baca heartbeat: ' . $e->getMessage());
            return ['ok' => true, 'mode' => 'redis_unavailable', 'reason' => 'redis_unavailable', 'kiosk_bypass' => false];
        }

        if ($ts !== false && $ts !== null && $ts !== '' && (time() - (int) $ts) <= self::STALE_SECONDS) {
            return ['ok' => true, 'mode' => 'kiosk_native', 'reason' => '', 'kiosk_bypass' => false];
        }

        if ($attempt === null) {
            return ['ok' => false, 'mode' => 'blocked', 'reason' => 'no_attempt', 'kiosk_bypass' => false];
        }

        // Jendela warmup pasca exam/init (maks 25 detik) khusus konteks APK Kiosk
        // yang perangkatnya tidak diblokir/bentrok, agar autosave awal tidak gagal
        // 403 sebelum heartbeat periodik 15 detik pertama sempat tiba.
        if ($phase === self::PHASE_WORK
            && DeviceFlagService::isKioskAppContext($request)
            && self::hasWorkHeartbeatWarmup((int) $test->id, $userId, $redis)
            && self::isDeviceContextCleanForUser($userId, $request, $redis)
        ) {
            return [
                'ok'           => true,
                'mode'         => 'kiosk_startup_grace',
                'reason'       => 'kiosk_work_warmup',
                'kiosk_bypass' => false,
            ];
        }

        if ($ts === false || $ts === null || $ts === '') {
            return ['ok' => false, 'mode' => 'blocked', 'reason' => 'no_heartbeat', 'kiosk_bypass' => false];
        }

        return ['ok' => false, 'mode' => 'blocked', 'reason' => 'stale_heartbeat', 'kiosk_bypass' => false];
    }

    private static function isDeviceContextCleanForUser(int $userId, ?object $request, ?object $redis): bool
    {
        $candidateDeviceId = self::extractCandidateDeviceId($request);
        if ($candidateDeviceId !== '' && DeviceBan::isBanned($candidateDeviceId)) {
            return false;
        }

        $boundDevice = '';
        if ($redis !== null) {
            try {
                $rawBound = $redis->get(SessionTakeover::deviceKey($userId));
                if (is_string($rawBound)) {
                    $boundDevice = trim($rawBound);
                }
            } catch (\Throwable $e) {
                $boundDevice = '';
            }
        }

        if ($boundDevice !== '') {
            if (DeviceBan::isBanned($boundDevice)) {
                return false;
            }
            if ($candidateDeviceId !== '' && $candidateDeviceId !== $boundDevice) {
                return false;
            }
        }

        return true;
    }

    /**
     * Bersihkan pemetaan terbalik `kiosk_device_user:{deviceId}` saat attempt selesai
     * atau pengguna di-release agar perangkat bersama bisa langsung dipakai siswa berikutnya
     * tanpa menunggu TTL 8 jam habis (hanya hapus bila masih menunjuk $userId ini).
     */
    public static function clearDeviceUserMapping(
        int $userId,
        ?string $deviceId = null,
        ?object $redisOverride = null
    ): void {
        if ($userId <= 0) {
            return;
        }
        $redis = $redisOverride ?? RedisClient::getInstance();
        if (!$redis) {
            return;
        }

        try {
            $candidate = is_string($deviceId) ? trim($deviceId) : '';
            if ($candidate === '') {
                $bound = $redis->get(SessionTakeover::deviceKey($userId));
                $candidate = is_string($bound) ? trim($bound) : '';
            }
            if ($candidate === '' || !DeviceBan::isValidDeviceId($candidate)) {
                return;
            }
            $mapKey = 'kiosk_device_user:' . $candidate;
            $mapped = $redis->get($mapKey);
            if ($mapped !== false && $mapped !== null && (string) $mapped === (string) $userId) {
                $redis->del($mapKey);
            }
        } catch (\Throwable $e) {
            log_message('warning', 'KioskPresence::clearDeviceUserMapping gagal: ' . $e->getMessage());
        }
    }

    public static function message(): string
    {
        return 'Ujian ini hanya dapat dikerjakan lewat aplikasi CBT Kiosk. '
            . 'Jawaban yang sudah masuk tetap tersimpan — buka aplikasi kiosk untuk melanjutkan.';
    }

    /**
     * Catat penolakan supaya terlihat pengawas. Best-effort: kegagalan audit
     * tidak boleh ikut menggagalkan request.
     */
    public static function audit(int $testId, int $userId, string $reason, string $endpoint): void
    {
        try {
            \Config\Database::connect()->table('exam_kiosk_events')->insert([
                'exam_session_id' => $testId,
                'student_id'      => $userId,
                'event_type'      => 'kiosk_absent',
                'event_details'   => json_encode([
                    'reason'   => $reason,
                    'endpoint' => $endpoint,
                ], JSON_UNESCAPED_UNICODE),
                'created_at'      => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'KioskPresence audit gagal: ' . $e->getMessage());
        }
    }
}
