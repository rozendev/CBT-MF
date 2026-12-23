<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\AttemptStatus;
use App\Libraries\DeviceBan;
use App\Libraries\DeviceFlagService;
use App\Libraries\KioskOfflineCode;
use App\Libraries\RedisClient;
use App\Models\ActivityLogModel;
use App\Models\KioskBannedDeviceModel;
use App\Models\SettingModel;

class KioskController extends BaseController
{
    protected const MAX_EXIT_FAILS = 5;

    protected const MAX_EXIT_FAILS_IP = 15;

    protected const EXIT_LOCKOUT_SECONDS = 600;

    protected const MAX_OFFLINE_LOG_POSTS = 10;

    protected const OFFLINE_LOG_WINDOW_SECONDS = 600;

    // Batas keras pada array `events` MENTAH, sebelum sanitizeEvents() melihatnya.
    // sanitizeEvents() memindai SELURUH array masukan meski tiap entrinya tidak
    // sah (continue tidak menghitung ke batas 20) -- di rute tak terautentikasi
    // ini, payload berisi puluhan ribu entri sampah jadi vektor DoS ringan.
    // 100 jauh di atas antrian klien yang dibatasi 20, jadi tidak mungkin
    // memotong jalur normal.
    protected const MAX_RAW_EVENTS = 100;

    public function config()
    {
        $settingModel = new SettingModel();

        $bundleInfo = ['version' => '', 'url' => '', 'size' => 0, 'sha256' => ''];
        $manifestPath = FCPATH . 'ui-bundle/manifest.json';
        $zipPath      = FCPATH . 'ui-bundle/ui-bundle.zip';
        if (is_file($manifestPath)) {
            try {
                $manifest = json_decode((string) file_get_contents($manifestPath), true);
                $version = (string) ($manifest['version'] ?? '');
                // ?v= wajib: nginx menyajikan zip dengan Cache-Control public
                // max-age 14400, jadi Cloudflare boleh menahan berkas LAMA
                // sampai 4 jam. Perangkat lalu mengunduh zip usang yang isinya
                // konsisten dengan dirinya sendiri, versi lokalnya tidak pernah
                // menyusul versi yang dilaporkan config, dan aplikasi mengunduh
                // ulang selamanya tanpa pernah maju. URL unik per versi
                // memutus lingkaran itu.
                // sha256 zip UTUH adalah satu-satunya jangkar kepercayaan yang
                // dimiliki perangkat. manifest.json ikut terbungkus di dalam zip,
                // jadi mencocokkan 'version' saja tak membuktikan apa pun:
                // penyusun zip palsu tinggal menyalin nomor versi yang sah.
                // Nilai ini datang lewat HTTPS dari server, di luar zip.
                $bundleInfo = [
                    'version' => $version,
                    'url'     => base_url('ui-bundle/ui-bundle.zip') . ($version !== '' ? '?v=' . substr($version, 0, 16) : ''),
                    'size'    => (int) (is_file($zipPath) ? filesize($zipPath) : 0),
                    'sha256'  => is_file($zipPath) ? hash_file('sha256', $zipPath) : '',
                ];
            } catch (\Throwable $e) {
                log_message('error', 'Kiosk config bundle manifest error: ' . $e->getMessage());
            }
        }

        $payload = [
            'school_name'     => $settingModel->getValue('app_name', 'CBT-MF Kiosk System'),
            'exam_url'        => base_url('student/dashboard'),
            'min_app_version' => $settingModel->getValue('kiosk_min_app_version', '1.0.0'),
            'features'        => [
                'siren_enabled'             => (bool) $settingModel->getValue('kiosk_siren_enabled', true),
                'siren_max_volume'          => (bool) $settingModel->getValue('kiosk_siren_max_volume', true),
                'enforce_home_launcher'     => (bool) $settingModel->getValue('kiosk_enforce_home_launcher', true),
                'block_clipboard'          => (bool) $settingModel->getValue('kiosk_block_clipboard', true),
                'root_detection_strictness' => $settingModel->getValue('kiosk_root_strictness', 'warning'),
                'overlay_guard_enabled'     => (bool) $settingModel->getValue('kiosk_overlay_guard_enabled', true),
                'enforce_dnd'               => (bool) $settingModel->getValue('kiosk_enforce_dnd', true),
            ],
            'ui_bundle'       => $bundleInfo,
        ];

        // Amplop kode keluar offline. Password TIDAK ikut: perangkat hanya
        // menerima hash lambat dari kodenya, sehingga HP yang dibongkar tidak
        // membocorkan password pengawas — yang juga menjaga verify-exit.
        $offlineEnabled = (bool) $settingModel->getValue('kiosk_offline_exit_enabled', false);
        $exitPassword   = $offlineEnabled ? trim((string) $settingModel->getValue('kiosk_exit_password', '')) : '';
        if ($offlineEnabled && $exitPassword !== '') {

            // Membangun amplop = 7x PBKDF2 120rb-iterasi, diukur ~1.27 detik
            // waktu blocking worker PHP-FPM per request. Endpoint ini dipanggil
            // setiap start aplikasi, retry reload, mulai ujian, dan "Update UI"
            // manual — pagi ujian dengan puluhan device menyala berbarengan
            // adalah beban puncaknya, justru saat keandalan paling penting.
            // Caching aman: kode harian bersifat GLOBAL per sekolah (bukan per
            // device), jadi hash untuk satu hari identik untuk semua perangkat
            // berapa pun salt-nya — salt unik per request tidak menambah apa
            // pun. Yang harus tetap benar hanya salt BEDA antar hari, dan itu
            // terjaga karena key mengikutkan tanggal. Key juga mengikutkan
            // HASH password (bukan password mentah, demi §2.1) supaya §4.7
            // tetap terpenuhi: mengganti password mengubah amplop yang
            // disajikan seketika, tanpa langkah rotasi terpisah.
            $today = (new \DateTimeImmutable('now'))
                ->setTimezone(new \DateTimeZone(KioskOfflineCode::TIMEZONE))
                ->format('Y-m-d');
            // NB: colon/slash/dsb tidak boleh dipakai di cache key CI4
            // (reservedCharacters) — lihat juga komentar di verifyExit().
            $cacheKey = 'kiosk_offline_envelope_' . hash('sha256', $exitPassword) . '_' . $today;

            $cache = service('cache');
            $days = $cache->get($cacheKey);
            if (!is_array($days)) {
                $days = KioskOfflineCode::buildEnvelope($exitPassword);
                $cache->save($cacheKey, $days, 3600);
            }

            $payload['offline_exit'] = [
                'enabled'    => true,
                'iterations' => KioskOfflineCode::PBKDF2_ITERATIONS,
                'days'       => $days,
            ];
        } else {
            // Dikirim eksplisit, bukan dihilangkan: perangkat harus MENGHAPUS
            // amplop lamanya saat toggle dimatikan, dan blok yang hilang tidak
            // bisa dibedakan dari respons versi lama.
            $payload['offline_exit'] = ['enabled' => false, 'iterations' => 0, 'days' => []];
        }

        // Perangkat terblokir tetap dijawab 200 dengan konfigurasi lengkap,
        // bukan 4xx. Dua alasan: layar terkunci masih bisa menampilkan nama
        // sekolah alih-alih layar kosong, dan status galat mengundang aplikasi
        // memperlakukan ini sebagai gangguan jaringan lalu mencoba ulang —
        // padahal ini keputusan final, bukan kegagalan.
        //
        // APK lama tidak mengirim device_id sama sekali: mereka lolos di sini
        // dan tertangkap di kiosk-heartbeat.php beberapa detik kemudian.
        $deviceId = (string) ($this->request->getGet('device_id') ?? '');
        if (DeviceBan::isValidDeviceId($deviceId) && DeviceBan::isBanned($deviceId)) {
            $ban = (new KioskBannedDeviceModel())->activeFor($deviceId);
            $payload['blocked'] = [
                'reason' => $ban !== null ? $ban->reason : '',
                'since'  => $ban !== null ? $ban->banned_at : '',
            ];
        }

        $payload['heartbeat_interval_ms'] = 5000;
        $payload['server_time']           = time();

        return $this->protoResponse('KioskConfigResponse', $payload);
    }

    /**
     * Verify a proctor/teacher exit password.
     * POST /api/kiosk/verify-exit (application/x-protobuf KioskVerifyExitRequest)
     */
    public function verifyExit()
    {
        try {
            try {
                $body = $this->protoInput('KioskVerifyExitRequest');
            } catch (\InvalidArgumentException $e) {
                return $this->protoResponse('KioskVerifyExitResponse', ['status' => 'error', 'allowed' => false, 'message' => $e->getMessage()], 415);
            }

            $password = (string) ($body['password'] ?? $body['pin'] ?? '');

            $expectedSecret = env('KIOSK_APP_SECRET', '');
            if ($expectedSecret !== '') {
                $givenSecret = (string) ($body['app_secret'] ?? '');
                if (!hash_equals($expectedSecret, $givenSecret)) {
                    return $this->protoResponse('KioskVerifyExitResponse', ['status' => 'error', 'allowed' => false], 403);
                }
            }

            if ($password === '') {
                return $this->protoResponse('KioskVerifyExitResponse', ['status' => 'error', 'allowed' => false], 400);
            }

            $deviceId = (string) ($body['device_id'] ?? '');
            $deviceId = preg_replace('/[^a-zA-Z0-9_-]/', '', $deviceId);
            $hasValidDevice = ($deviceId !== '' && strlen($deviceId) <= 64);

            $ip          = (string) $this->request->getIPAddress();
            $primaryKey  = $hasValidDevice
                ? ('kiosk_exit_fail_dev_' . md5($deviceId))
                : ('kiosk_exit_fail_ip_' . md5($ip));
            $ipGlobalKey = 'kiosk_exit_fail_ip_global_' . md5($ip);

            $cache         = service('cache');
            $primaryFails  = (int) $cache->get($primaryKey);
            $ipGlobalFails = (int) $cache->get($ipGlobalKey);

            if ($primaryFails >= self::MAX_EXIT_FAILS || $ipGlobalFails >= self::MAX_EXIT_FAILS_IP) {
                return $this->protoResponse('KioskVerifyExitResponse', [
                    'status'   => 'error',
                    'ok'       => false,
                    'allowed'  => false,
                    'message'  => 'Terlalu banyak percobaan. Kunci dibuka sementara.',
                    'retry_in' => self::EXIT_LOCKOUT_SECONDS,
                ], 429);
            }

            $settingModel = new SettingModel();
            $expected = (string) $settingModel->getValue('kiosk_exit_password', '');

            if (trim($expected) === '') {
                return $this->protoResponse('KioskVerifyExitResponse', [
                    'status'  => 'error',
                    'ok'      => false,
                    'allowed' => false,
                    'message' => 'Password keluar belum dikonfigurasi oleh admin.',
                ], 403);
            }

            if (!hash_equals($expected, $password)) {
                $nextPrimary  = $primaryFails + 1;
                $nextIpGlobal = $ipGlobalFails + 1;
                $cache->save($primaryKey, $nextPrimary, self::EXIT_LOCKOUT_SECONDS);
                $cache->save($ipGlobalKey, $nextIpGlobal, self::EXIT_LOCKOUT_SECONDS);

                $remaining = min(
                    max(0, self::MAX_EXIT_FAILS - $nextPrimary),
                    max(0, self::MAX_EXIT_FAILS_IP - $nextIpGlobal)
                );

                return $this->protoResponse('KioskVerifyExitResponse', [
                    'status'             => 'error',
                    'ok'                 => false,
                    'allowed'            => false,
                    'message'            => 'Password salah.',
                    'remaining_attempts' => $remaining,
                ], 403);
            }

            $cache->delete($primaryKey);

            return $this->protoResponse('KioskVerifyExitResponse', ['status' => 'ok', 'ok' => true, 'valid' => true, 'allowed' => true]);
        } catch (\Throwable $e) {
            log_message('error', 'Kiosk verifyExit ERROR: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            return $this->protoResponse('KioskVerifyExitResponse', ['status' => 'error', 'allowed' => false], 500);
        }
    }

    /**
     * POST /api/kiosk/login-exit-token (application/x-protobuf KioskLoginExitTokenRequest)
     */
    public function loginExitToken()
    {
        try {
            if (!DeviceFlagService::isKioskAppContext($this->request)) {
                return $this->protoError([
                    'status'  => 'error',
                    'reason'  => 'kiosk_context_required',
                    'message' => 'Aksi keluar ini hanya tersedia melalui aplikasi CBT Kiosk.',
                ], 403);
            }

            try {
                $body = $this->protoInput('KioskLoginExitTokenRequest');
            } catch (\InvalidArgumentException $e) {
                return $this->protoError(['status' => 'error', 'message' => $e->getMessage()], 415);
            }

            $rawDevice = (string) ($body['device_id'] ?? '');
            if ($rawDevice === '') {
                $rawDevice = (string) $this->request->getHeaderLine('X-Kiosk-Device-Id');
            }
            $deviceId = trim($rawDevice);

            if (!DeviceBan::isValidDeviceId($deviceId)) {
                return $this->protoError([
                    'status'  => 'error',
                    'reason'  => 'invalid_device_id',
                    'message' => 'Identitas perangkat kiosk tidak valid.',
                ], 400);
            }

            if (DeviceBan::isBanned($deviceId)) {
                return $this->protoError([
                    'status'  => 'error',
                    'reason'  => 'device_banned',
                    'message' => 'Perangkat ini sedang diblokir dari mode kiosk. Hubungi pengawas untuk membuka blokir.',
                ], 403);
            }

            $redis = RedisClient::getInstance();
            if (!$redis) {
                return $this->protoError([
                    'status'  => 'error',
                    'reason'  => 'redis_unavailable',
                    'message' => 'Layanan verifikasi sementara tidak tersedia. Gunakan password pengawas jika perlu keluar.',
                ], 503);
            }

            $sessionUserId = (int) (session('user_id') ?? 0);
            $db            = \Config\Database::connect();

            if ($this->deviceHasPendingAttempts($db, $redis, $deviceId, $sessionUserId)) {
                try {
                    (new ActivityLogModel())->log(
                        'kiosk_exit_denied',
                        $sessionUserId > 0 ? $sessionUserId : null,
                        'kiosk_device',
                        null,
                        "Permintaan keluar pra-ujian ditolak: masih ada attempt aktif/terjeda pada device={$deviceId}"
                    );
                } catch (\Throwable $e) {
                    log_message('error', 'Kiosk loginExitToken audit error: ' . $e->getMessage());
                }

                return $this->protoError([
                    'status'  => 'error',
                    'reason'  => 'unfinished_attempt',
                    'message' => 'Perangkat atau akun ini masih memiliki ujian aktif/terkunci. Minta bantuan pengawas untuk keluar.',
                ], 403);
            }

            $token   = bin2hex(random_bytes(16));
            $payload = json_encode([
                'device_id'       => $deviceId,
                'session_user_id' => $sessionUserId,
                'created_at'      => time(),
            ]);

            if ($payload === false || !$redis->setex("kiosk_login_exit_token:{$token}", 60, $payload)) {
                return $this->protoError([
                    'status'  => 'error',
                    'reason'  => 'redis_unavailable',
                    'message' => 'Gagal menyiapkan token keluar sementara.',
                ], 503);
            }

            return $this->protoResponse('KioskLoginExitTokenResponse', [
                'status'     => 'ok',
                'ok'         => true,
                'token'      => $token,
                'expires_at' => time() + 60,
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Kiosk loginExitToken ERROR: ' . $e->getMessage());

            return $this->protoError([
                'status'  => 'error',
                'reason'  => 'internal_error',
                'message' => 'Gagal memproses permintaan keluar kiosk.',
            ], 500);
        }
    }

    /**
     * POST /api/kiosk/can-exit (application/x-protobuf KioskCanExitRequest)
     */
    public function canExit()
    {
        try {
            try {
                $body = $this->protoInput('KioskCanExitRequest');
            } catch (\InvalidArgumentException $e) {
                return $this->protoResponse('KioskCanExitResponse', ['status' => 'error', 'allowed' => false, 'message' => $e->getMessage()], 415);
            }

            $token = (string) ($body['token'] ?? $body['exit_token'] ?? '');

            if (!preg_match('/^[a-f0-9]{32}$/i', $token)) {
                return $this->protoResponse('KioskCanExitResponse', ['status' => 'error', 'allowed' => false], 403);
            }

            $redis = RedisClient::getInstance();
            if (!$redis) {
                return $this->protoResponse('KioskCanExitResponse', ['status' => 'error', 'allowed' => false], 503);
            }

            $rawWsToken = $redis->get("ws_student_token:{$token}");
            if (!$rawWsToken) {
                return $this->handleLoginExitCanExit($redis, $token);
            }

            $tokenData = json_decode((string) $rawWsToken, true);
            $attemptId = (int) ($tokenData['attempt_id'] ?? 0);
            if ($attemptId <= 0) {
                return $this->protoResponse('KioskCanExitResponse', ['status' => 'error', 'allowed' => false], 403);
            }

            $db = \Config\Database::connect();
            $attempt = $db->table('test_attempts')->select('status')->where('id', $attemptId)->get()->getRow();

            if (!$attempt || (int) $attempt->status !== 3) {
                return $this->protoResponse('KioskCanExitResponse', ['status' => 'error', 'allowed' => false], 403);
            }

            $userId  = (int) ($tokenData['user_id'] ?? 0);
            try {
                $pending = $db->table('test_attempts ta')
                    ->join('tests t', 't.id = ta.test_id', 'left')
                    ->where('ta.user_id', $userId)
                    ->whereIn('ta.status', AttemptStatus::activeQueryValues())
                    ->groupStart()
                        ->where('t.id IS NULL', null, false)
                        ->orWhere('t.deleted_at IS NULL', null, false)
                    ->groupEnd()
                    ->countAllResults();
            } catch (\Throwable $e) {
                $pending = $db->table('test_attempts')
                    ->where('user_id', $userId)
                    ->whereIn('status', AttemptStatus::activeQueryValues())
                    ->countAllResults();
            }

            if ($pending > 0) {
                try {
                    (new ActivityLogModel())->log(
                        'kiosk_exit_denied',
                        $userId,
                        'test',
                        (int) ($tokenData['test_id'] ?? 0),
                        "Kiosk tidak dilepas: masih ada {$pending} ujian yang belum selesai"
                    );
                } catch (\Throwable $e) {
                    log_message('error', 'Kiosk canExit audit error: ' . $e->getMessage());
                }

                return $this->protoResponse('KioskCanExitResponse', [
                    'status'  => 'error',
                    'allowed' => false,
                    'can_exit' => false,
                    'reason'  => 'unfinished_attempt',
                    'message' => 'Masih ada ujian yang belum selesai. Minta pengawas membuka kunci.',
                ], 403);
            }

            try {
                (new ActivityLogModel())->log('kiosk_exit', (int) ($tokenData['user_id'] ?? 0), 'test', (int) ($tokenData['test_id'] ?? 0), 'Kiosk mode dilepas setelah ujian selesai');
            } catch (\Throwable $e) {
                log_message('error', 'Kiosk canExit activity log error: ' . $e->getMessage());
            }

            return $this->protoResponse('KioskCanExitResponse', ['status' => 'ok', 'ok' => true, 'allowed' => true, 'can_exit' => true]);
        } catch (\Throwable $e) {
            log_message('error', 'Kiosk canExit ERROR: ' . $e->getMessage());
            return $this->protoResponse('KioskCanExitResponse', ['status' => 'error', 'allowed' => false], 500);
        }
    }

    private function handleLoginExitCanExit(object $redis, string $token)
    {
        $key          = "kiosk_login_exit_token:{$token}";
        $rawExitToken = $redis->get($key);
        if (!$rawExitToken) {
            return $this->protoResponse('KioskCanExitResponse', ['status' => 'error', 'allowed' => false], 403);
        }

        try {
            $redis->del($key);
        } catch (\Throwable $e) {
            log_message('warning', 'Kiosk handleLoginExitCanExit del failed: ' . $e->getMessage());
        }

        $exitData          = json_decode((string) $rawExitToken, true);
        $deviceId          = is_array($exitData) ? trim((string) ($exitData['device_id'] ?? '')) : '';
        $exitSessionUserId = is_array($exitData) ? (int) ($exitData['session_user_id'] ?? 0) : 0;

        if (!DeviceBan::isValidDeviceId($deviceId)) {
            return $this->protoResponse('KioskCanExitResponse', ['status' => 'error', 'allowed' => false], 403);
        }

        if (DeviceBan::isBanned($deviceId)) {
            return $this->protoResponse('KioskCanExitResponse', [
                'status'  => 'error',
                'allowed' => false,
                'reason'  => 'device_banned',
                'message' => 'Perangkat ini sedang diblokir dari mode kiosk.',
            ], 403);
        }

        $db = \Config\Database::connect();
        if ($this->deviceHasPendingAttempts($db, $redis, $deviceId, $exitSessionUserId)) {
            try {
                (new ActivityLogModel())->log(
                    'kiosk_exit_denied',
                    $exitSessionUserId > 0 ? $exitSessionUserId : null,
                    'kiosk_device',
                    null,
                    "Kiosk exit pra-ujian ditolak: masih ada attempt aktif/terjeda pada device={$deviceId}"
                );
            } catch (\Throwable $e) {
                log_message('error', 'Kiosk handleLoginExitCanExit audit error: ' . $e->getMessage());
            }

            return $this->protoResponse('KioskCanExitResponse', [
                'status'  => 'error',
                'allowed' => false,
                'reason'  => 'unfinished_attempt',
                'message' => 'Masih ada ujian yang belum selesai. Minta pengawas membuka kunci.',
            ], 403);
        }

        try {
            (new ActivityLogModel())->log(
                'kiosk_login_exit',
                $exitSessionUserId > 0 ? $exitSessionUserId : null,
                'kiosk_device',
                null,
                "Kiosk dilepas dari layar pra-ujian/login (device={$deviceId})"
            );
        } catch (\Throwable $e) {
            log_message('error', 'Kiosk handleLoginExitCanExit log error: ' . $e->getMessage());
        }

        return $this->protoResponse('KioskCanExitResponse', ['status' => 'ok', 'ok' => true, 'allowed' => true, 'can_exit' => true]);
    }

    private function deviceHasPendingAttempts(object $db, ?object $redis, string $deviceId, int $sessionUserId = 0): bool
    {
        $candidateUserIds = [];
        if ($sessionUserId > 0) {
            $candidateUserIds[$sessionUserId] = true;
        }

        if ($redis !== null) {
            try {
                $boundUser = $redis->get("kiosk_device_user:{$deviceId}");
                if ($boundUser !== false && $boundUser !== null && ctype_digit((string) $boundUser) && (int) $boundUser > 0) {
                    $candidateUserIds[(int) $boundUser] = true;
                }
            } catch (\Throwable $e) {
                log_message('warning', 'Kiosk deviceHasPendingAttempts Redis error: ' . $e->getMessage());
            }
        }

        try {
            $since     = date('Y-m-d H:i:s', time() - 43200); // 12 jam terakhir
            $eventRows = $db->table('exam_kiosk_events')
                ->select('student_id, event_details')
                ->where('event_type', 'kiosk_online')
                ->where('created_at >=', $since)
                ->like('event_details', $deviceId, 'both')
                ->orderBy('id', 'DESC')
                ->limit(50)
                ->get()
                ->getResultArray();

            foreach ($eventRows as $row) {
                $sid = (int) ($row['student_id'] ?? 0);
                if ($sid <= 0) {
                    continue;
                }
                $details = json_decode((string) ($row['event_details'] ?? ''), true);
                if (is_array($details) && (string) ($details['device_id'] ?? '') === $deviceId) {
                    $candidateUserIds[$sid] = true;
                }
            }
        } catch (\Throwable $e) {
            log_message('warning', 'Kiosk deviceHasPendingAttempts events query error: ' . $e->getMessage());
        }

        if ($candidateUserIds === []) {
            return false;
        }

        $userIds = array_keys($candidateUserIds);

        try {
            return $db->table('test_attempts ta')
                ->join('tests t', 't.id = ta.test_id', 'left')
                ->whereIn('ta.user_id', $userIds)
                ->whereIn('ta.status', AttemptStatus::activeQueryValues())
                ->groupStart()
                    ->where('t.id IS NULL', null, false)
                    ->orWhere('t.deleted_at IS NULL', null, false)
                ->groupEnd()
                ->countAllResults() > 0;
        } catch (\Throwable $e) {
            return $db->table('test_attempts')
                ->whereIn('user_id', $userIds)
                ->whereIn('status', AttemptStatus::activeQueryValues())
                ->countAllResults() > 0;
        }
    }

    /**
     * Perangkat melaporkan pemakaian kode keluar offline begitu jaringan pulih.
     *
     * POST /api/kiosk/offline-exit-log
     * { "device_id": "...", "events": [ { "at": 1757400000, "code_day": "2026-09-09", "app_version": "1.0.0" } ] }
     *
     * Rute ini tidak terautentikasi, sama seperti rute kiosk lain, sehingga ia
     * jalur tulis ke log aktivitas. Karena itu: jumlah event dibatasi, isinya
     * dibersihkan, dan pelapornya di-throttle per device.
     */
    public function offlineExitLog()
    {
        try {
            try {
                $body = $this->protoInput('KioskOfflineExitLogRequest');
            } catch (\InvalidArgumentException $e) {
                return $this->protoResponse('KioskOfflineExitLogResponse', ['status' => 'error', 'message' => $e->getMessage()], 415);
            }

            $deviceId = (string) ($body['device_id'] ?? '');
            if (!DeviceBan::isValidDeviceId($deviceId)) {
                return $this->protoResponse('KioskOfflineExitLogResponse', ['status' => 'error'], 400);
            }

            $rawEvents = $body['events'] ?? null;
            if (!is_array($rawEvents) || count($rawEvents) > self::MAX_RAW_EVENTS) {
                return $this->protoResponse('KioskOfflineExitLogResponse', ['status' => 'error'], 400);
            }

            $events = KioskOfflineCode::sanitizeEvents($rawEvents);
            if ($events === []) {
                return $this->protoResponse('KioskOfflineExitLogResponse', ['status' => 'ok', 'ok' => true, 'recorded' => 0]);
            }

            $cache    = service('cache');
            $cacheKey = 'kiosk_offline_log_' . md5($deviceId);
            $posts    = (int) $cache->get($cacheKey);
            if ($posts >= self::MAX_OFFLINE_LOG_POSTS) {
                return $this->protoResponse('KioskOfflineExitLogResponse', ['status' => 'error'], 429);
            }
            $cache->save($cacheKey, $posts + 1, self::OFFLINE_LOG_WINDOW_SECONDS);

            $log = new ActivityLogModel();
            foreach ($events as $event) {
                try {
                    $log->log(
                        'kiosk_offline_exit',
                        null,
                        'kiosk_device',
                        null,
                        sprintf(
                            'Kiosk dibuka dengan kode offline. device=%s kode_hari=%s waktu=%s app=%s',
                            $deviceId,
                            $event['code_day'],
                            date('Y-m-d H:i:s', $event['at']),
                            $event['app_version'] !== '' ? $event['app_version'] : '-'
                        )
                    );
                } catch (\Throwable $e) {
                    log_message('error', 'Kiosk offlineExitLog activity log error: ' . $e->getMessage());
                }
            }

            return $this->protoResponse('KioskOfflineExitLogResponse', ['status' => 'ok', 'ok' => true, 'recorded' => count($events)]);
        } catch (\Throwable $e) {
            log_message('error', 'Kiosk offlineExitLog ERROR: ' . $e->getMessage());

            return $this->protoResponse('KioskOfflineExitLogResponse', ['status' => 'error'], 500);
        }
    }
}