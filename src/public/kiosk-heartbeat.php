<?php

/**
 * Kiosk heartbeat endpoint — intentionally framework-free.
 *
 * Served through the nginx `location ~ \.php$` regex (like
 * maintenance-check.php), so it bypasses the maintenance flag gate and
 * keeps working during manual maintenance mode. When Redis itself is
 * down it answers 503 {mode:redis} so the kiosk can back off.
 *
 * Contract (POST, JSON body):
 *   {token, device_id, battery, charging, network, app_version,
 *    overlay_guard, pinned, dnd}
 *   200 {"status":"ok","phase":"in_exam"|"post_submit_review"} | 401 {"status":"invalid_token"} |
 *   403 {"status":"device_banned"} | 429 {"status":"rate_limited"} |
 *   503 {"status":"maintenance","mode":"redis"}
 */

require_once dirname(__DIR__) . '/app/Libraries/Protobuf/ProtoWire.php';
require_once dirname(__DIR__) . '/app/Libraries/Protobuf/ProtoSchema.php';

use App\Libraries\Protobuf\ProtoSchema;

header('Content-Type: application/x-protobuf');
header('X-Proto-Schema: KioskHeartbeatResponse');
header('Cache-Control: no-store, max-age=0');

const HEARTBEAT_LIVE_TTL_SECONDS = 240; // > KioskPresence::PRUNE_SECONDS (120) agar audit offline sempat berjalan
const HEARTBEAT_RATE_WINDOW      = 60;
const HEARTBEAT_RATE_MAX_DEV     = 30;
const HEARTBEAT_RATE_MAX_IP      = 1200;
const HEARTBEAT_CONTEXT_TTL      = 30;
const HEARTBEAT_NEXT_INTERVAL_MS = 5000;

function emitHeartbeatProto(int $statusCode, array $payload): never
{
    http_response_code($statusCode);
    echo ProtoSchema::encode('KioskHeartbeatResponse', $payload);
    exit;
}

/**
 * Resolusi IP klien berbasis proxy tepercaya (selaras Config\App::$proxyIPs).
 */
function heartbeatClientIp(): string
{
    $remote = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    if ($remote === '' || filter_var($remote, FILTER_VALIDATE_IP) === false) {
        return 'unknown';
    }

    $trustedProxyCidrs = [
        '172.16.0.0/12',
        '10.0.0.0/8',
        '192.168.0.0/16',
        '127.0.0.0/8',
        '::1/128',
    ];
    $extra = getenv('app.trustedProxyIPs');
    if (is_string($extra) && trim($extra) !== '') {
        foreach (explode(',', $extra) as $cidr) {
            $cidr = trim($cidr);
            if ($cidr !== '') {
                $trustedProxyCidrs[] = $cidr;
            }
        }
    }

    $ipInCidr = static function (string $ip, string $cidr): bool {
        if (!str_contains($cidr, '/')) {
            return $ip === $cidr;
        }
        [$subnet, $bitsStr] = explode('/', $cidr, 2);
        $ipBin  = @inet_pton($ip);
        $subBin = @inet_pton($subnet);
        if ($ipBin === false || $subBin === false || strlen($ipBin) !== strlen($subBin)) {
            return false;
        }
        $bits    = (int) $bitsStr;
        $maxBits = strlen($ipBin) * 8;
        if ($bits < 0 || $bits > $maxBits) {
            return false;
        }
        $bytes = intdiv($bits, 8);
        $rem   = $bits % 8;
        if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($subBin, 0, $bytes)) {
            return false;
        }
        if ($rem > 0) {
            $mask = (~((1 << (8 - $rem)) - 1)) & 0xFF;
            if ((ord($ipBin[$bytes]) & $mask) !== (ord($subBin[$bytes]) & $mask)) {
                return false;
            }
        }
        return true;
    };

    foreach ($trustedProxyCidrs as $cidr) {
        if ($ipInCidr($remote, $cidr)) {
            $cfIp = trim((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
            if ($cfIp !== '' && filter_var($cfIp, FILTER_VALIDATE_IP) !== false) {
                return $cfIp;
            }
            break;
        }
    }

    return $remote;
}

try {
    $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    $raw         = file_get_contents('php://input');
    $req         = [];
    if ($raw !== false && $raw !== '') {
        if (!str_contains($contentType, 'application/x-protobuf')) {
            emitHeartbeatProto(415, ['status' => 'error', 'ok' => false, 'message' => 'Content-Type application/x-protobuf diperlukan.']);
        }
        try {
            $req = ProtoSchema::decode('KioskHeartbeatRequest', $raw);
        } catch (Throwable $e) {
            emitHeartbeatProto(400, ['status' => 'error', 'ok' => false, 'message' => 'Invalid Protobuf payload.']);
        }
    }

    $token       = trim((string) ($req['token'] ?? ''));
    $rawDeviceId = substr(trim((string) ($req['device_id'] ?? '')), 0, 64);

    $redis = new Redis();
    if (!$redis->connect(getenv('REDIS_HOST') ?: 'redis', (int) (getenv('REDIS_PORT') ?: 6379), 1.5)) {
        emitHeartbeatProto(503, ['status' => 'maintenance', 'ok' => false, 'mode' => 'redis']);
    }
    $password = (string) getenv('REDIS_PASSWORD');
    if ($password !== '' && !$redis->auth($password)) {
        emitHeartbeatProto(503, ['status' => 'maintenance', 'ok' => false, 'mode' => 'redis']);
    }

    // Wajib, dan wajib sebelum perintah pertama. Redis yang beku tetap
    // menyelesaikan handshake TCP, jadi timeout connect di atas tidak pernah
    // menyala — tanpa baris ini heartbeat menggantung selamanya, justru di
    // berkas yang seluruh gunanya adalah tetap hidup saat yang lain mati.
    $redis->setOption(Redis::OPT_READ_TIMEOUT, 3);

    // Rate limit per (IP, device_id) + plafon IP agar flood tidak menghantam token/DB.
    $clientIp   = heartbeatClientIp();
    $rlDeviceId = ($rawDeviceId !== '' && preg_match('/\A[A-Za-z0-9_-]+\z/', $rawDeviceId) === 1)
        ? $rawDeviceId
        : 'invalid';
    $rlLua = <<<'LUA'
local c = redis.call('INCR', KEYS[1])
if c == 1 then
    redis.call('EXPIRE', KEYS[1], tonumber(ARGV[1]))
end
return c
LUA;
    $devCount = (int) $redis->eval(
        $rlLua,
        ['kiosk_hb_rl:' . hash('sha256', $clientIp . '|' . $rlDeviceId), (string) HEARTBEAT_RATE_WINDOW],
        1
    );
    $ipCount = (int) $redis->eval(
        $rlLua,
        ['kiosk_hb_ip_rl:' . hash('sha256', $clientIp), (string) HEARTBEAT_RATE_WINDOW],
        1
    );
    if ($devCount > HEARTBEAT_RATE_MAX_DEV || $ipCount > HEARTBEAT_RATE_MAX_IP) {
        header('Retry-After: ' . HEARTBEAT_RATE_WINDOW);
        emitHeartbeatProto(429, ['status' => 'rate_limited', 'ok' => false]);
    }

    if ($token === '') {
        emitHeartbeatProto(401, ['status' => 'invalid_token', 'ok' => false]);
    }

    $ejectedGraceStop = false;
    // Prioritaskan token khusus heartbeat (kiosk_hb_token:*); fallback ke
    // ws_student_token:* agar APK lama tetap kompatibel 100% selama masa transisi.
    $sessionRaw       = $redis->get('kiosk_hb_token:' . $token);
    if ($sessionRaw === false || $sessionRaw === null || $sessionRaw === '') {
        $sessionRaw = $redis->get('ws_student_token:' . $token);
    }
    $session          = $sessionRaw !== false ? json_decode((string) $sessionRaw, true) : null;
    if (!is_array($session) || !isset($session['user_id'], $session['attempt_id'], $session['test_id'])) {
        // Fallback kompatibilitas APK lama: token ws_student_token yang baru dicabut
        // oleh proctor_eject berhenti rapi (200) alih-alih 401 "Sesi ujian diblokir".
        $ejectedKey = 'kiosk_hb_ejected_token:' . $token;
        $ejectedRaw = $redis->get($ejectedKey);
        $ejected    = $ejectedRaw !== false ? json_decode((string) $ejectedRaw, true) : null;
        if (is_array($ejected) && isset($ejected['user_id'], $ejected['attempt_id'], $ejected['test_id'])) {
            $redis->del($ejectedKey);
            $session          = $ejected;
            $ejectedGraceStop = true;
        } else {
            emitHeartbeatProto(401, ['status' => 'invalid_token', 'ok' => false]);
        }
    }

    $testId    = (int) $session['test_id'];
    $userId    = (int) $session['user_id'];
    $attemptId = (int) $session['attempt_id'];
    $tokenAuth = max(1, (int) ($session['auth_version'] ?? 1));
    if ($testId <= 0 || $userId <= 0 || $attemptId <= 0) {
        emitHeartbeatProto(401, ['status' => 'invalid_token', 'ok' => false]);
    }

    // Validasi status sesi/autentikasi di Redis sebelum lanjut ke DB atau menulis kiosk_live.
    $authStateRaw      = $redis->get("user_auth_state:{$userId}");
    $hasValidRedisAuth = false;
    if (is_string($authStateRaw) && $authStateRaw !== '') {
        $authState = json_decode($authStateRaw, true);
        if (
            !is_array($authState)
            || ((int) ($authState['is_active'] ?? 0)) !== 1
            || $tokenAuth < max(1, (int) ($authState['auth_version'] ?? 1))
        ) {
            emitHeartbeatProto(401, ['status' => 'invalid_token', 'ok' => false]);
        }
        $hasValidRedisAuth = true;
    }

    $boundHbDeviceId = isset($session['device_id']) && is_string($session['device_id']) ? trim($session['device_id']) : '';
    if ($boundHbDeviceId !== '' && ($rawDeviceId === '' || !hash_equals($boundHbDeviceId, $rawDeviceId))) {
        emitHeartbeatProto(401, ['status' => 'invalid_token', 'ok' => false]);
    }

    $loginToken = isset($session['login_token']) && is_string($session['login_token']) ? $session['login_token'] : '';
    if ($loginToken !== '') {
        $storedLoginToken = $redis->get("user_login_token:{$userId}");
        if (!is_string($storedLoginToken) || !hash_equals($storedLoginToken, $loginToken)) {
            emitHeartbeatProto(401, ['status' => 'invalid_token', 'ok' => false]);
        }
    }

    $makePdo = static function (): PDO {
        return new PDO(
            'mysql:host=' . (getenv('DB_HOST') ?: '127.0.0.1')
            . ';port=' . (getenv('DB_PORT') ?: '3306')
            . ';dbname=' . (getenv('DB_DATABASE') ?: 'cbt')
            . ';charset=utf8mb4',
            getenv('DB_USERNAME') ?: 'root',
            getenv('DB_PASSWORD') ?: '',
            [PDO::ATTR_TIMEOUT => 2, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
    };

    // Validasi attempt/user/test aktif atau fase post_submit_review (status=3) di MariaDB dengan micro-cache Redis 30s.
    $ctxKey   = "kiosk_hb_ctx:{$attemptId}";
    $ctxRaw   = $ejectedGraceStop ? false : $redis->get($ctxKey);
    $ctxOk    = $ejectedGraceStop ? true : null;
    $ctxPhase = $ejectedGraceStop ? 'post_submit_review' : 'in_exam';
    if (is_string($ctxRaw) && $ctxRaw !== '') {
        $ctxData = json_decode($ctxRaw, true);
        if (is_array($ctxData) && array_key_exists('ok', $ctxData)) {
            $ctxOk = (bool) $ctxData['ok']
                && (int) ($ctxData['user_id'] ?? 0) === $userId
                && (int) ($ctxData['test_id'] ?? 0) === $testId
                && $tokenAuth >= max(1, (int) ($ctxData['auth_version'] ?? 1));
            $cachedPhase = (string) ($ctxData['phase'] ?? 'in_exam');
            $ctxPhase    = in_array($cachedPhase, ['in_exam', 'paused', 'post_submit_review'], true) ? $cachedPhase : 'in_exam';
        }
    }

    if ($ctxOk === null) {
        try {
            $pdoCtx  = $makePdo();
            $stmtCtx = $pdoCtx->prepare(
                'SELECT ta.user_id, ta.test_id, ta.status, u.is_active, u.deleted_at AS user_deleted_at,
                        u.auth_version, t.deleted_at AS test_deleted_at
                 FROM test_attempts ta
                 INNER JOIN users u ON u.id = ta.user_id
                 INNER JOIN tests t ON t.id = ta.test_id
                 WHERE ta.id = ? LIMIT 1'
            );
            $stmtCtx->execute([$attemptId]);
            $ctxRow = $stmtCtx->fetch(PDO::FETCH_ASSOC);

            $ownerAndAuthOk = is_array($ctxRow)
                && (int) $ctxRow['user_id'] === $userId
                && (int) $ctxRow['test_id'] === $testId
                && (int) $ctxRow['is_active'] === 1
                && empty($ctxRow['user_deleted_at'])
                && empty($ctxRow['test_deleted_at'])
                && $tokenAuth >= max(1, (int) ($ctxRow['auth_version'] ?? 1));

            $attemptStatus = is_array($ctxRow) ? (int) $ctxRow['status'] : -1;
            if ($ownerAndAuthOk && in_array($attemptStatus, [0, 1], true)) {
                $validRow = true;
                $ctxPhase = 'in_exam';
            } elseif ($ownerAndAuthOk && in_array($attemptStatus, [2, 4], true)) {
                $validRow = true;
                $ctxPhase = 'paused';
            } elseif ($ownerAndAuthOk && $attemptStatus === 3) {
                $validRow = true;
                $ctxPhase = 'post_submit_review';
            } else {
                $validRow = false;
                $ctxPhase = 'invalid';
            }

            $ctxPayload = [
                'ok'           => $validRow,
                'phase'        => $ctxPhase,
                'user_id'      => is_array($ctxRow) ? (int) $ctxRow['user_id'] : 0,
                'test_id'      => is_array($ctxRow) ? (int) $ctxRow['test_id'] : 0,
                'auth_version' => is_array($ctxRow) ? max(1, (int) ($ctxRow['auth_version'] ?? 1)) : 1,
            ];
            $redis->setex($ctxKey, $validRow ? HEARTBEAT_CONTEXT_TTL : 15, (string) json_encode($ctxPayload));
            $ctxOk = $validRow;
        } catch (Throwable $e) {
            error_log('[kiosk-heartbeat] cek konteks gagal: ' . $e->getMessage());
            $ctxOk    = $hasValidRedisAuth;
            $ctxPhase = 'in_exam';
        }
    }

    if (!$ctxOk) {
        emitHeartbeatProto(401, ['status' => 'invalid_token', 'ok' => false]);
    }

    $key     = "kiosk_live:{$testId}:{$userId}";
    $now     = time();

    $battery = (int) ($req['battery'] ?? $req['battery_level'] ?? -1);
    if ($battery < 0 || $battery > 100) {
        $battery = -1;
    }

    $pinnedRaw = $req['pinned'] ?? $req['screen_pinned'] ?? null;
    if ($pinnedRaw === true || $pinnedRaw === 1 || $pinnedRaw === '1' || $pinnedRaw === 'yes') {
        $pinned = '1';
    } elseif ($pinnedRaw === false || $pinnedRaw === 0 || $pinnedRaw === '0' || $pinnedRaw === 'no') {
        $pinned = '0';
    } else {
        $pinned = 'unknown';
    }

    $dndRaw = $req['dnd'] ?? $req['dnd_status'] ?? null;
    $dnd = in_array($dndRaw, ['on', 'off', 'waived'], true) ? $dndRaw : 'unknown';

    $netRaw = $req['network'] ?? $req['network_type'] ?? '';
    $fields = [
        'battery'      => (string) $battery,
        'charging'     => (!empty($req['charging']) || !empty($req['is_charging'])) ? '1' : '0',
        'network'      => in_array($netRaw, ['wifi', 'mobile', 'none'], true) ? $netRaw : 'unknown',
        'app_version'  => substr((string) ($req['app_version'] ?? ''), 0, 32),
        'device_id'    => $rawDeviceId,
        'overlay_guard'=> (($req['overlay_guard'] ?? null) === true) ? '1' : '0',
        'pinned'       => $pinned,
        'dnd'          => $dnd,
        'ts'           => (string) $now,
    ];

    // Perangkat terblokir: jangan tulis kiosk_live sama sekali. Selain
    // menjawab 403 supaya aplikasi menampilkan layar terkunci, berhentinya
    // tulisan membuat heartbeat menjadi basi, sehingga KioskPresence menolak
    // tulisan jawaban setelah STALE_SECONDS. Lapis itu datang gratis.
    //
    // Bebas framework dengan sengaja, jadi tabelnya dibaca lewat PDO yang
    // sudah dipakai di berkas ini — bukan lewat App\Libraries\DeviceBan.
    $deviceId = $fields['device_id'];
    // \A dan \z, bukan ^ dan $ — lihat alasannya di DeviceBan::isValidDeviceId().
    if ($deviceId !== '' && preg_match('/\A[A-Za-z0-9_-]+\z/', $deviceId) === 1) {
        $banCacheKey  = 'kiosk_device_ban:' . $deviceId;
        $banReasonKey = 'kiosk_device_ban_reason:' . $deviceId;
        $cached       = $redis->get($banCacheKey);

        $isBanned        = null;
        $banReason       = '';
        $hasCachedReason = false;
        if ($cached === '1') {
            $isBanned     = true;
            $cachedReason = $redis->get($banReasonKey);
            if ($cachedReason !== false) {
                $banReason       = (string) $cachedReason;
                $hasCachedReason = true;
            }
        } elseif ($cached === '0') {
            $isBanned = false;
        }

        // Kueri di bawah menduplikasi KioskBannedDeviceModel::activeFor()
        // dengan sengaja — berkas ini bebas framework, lihat komentar di
        // model itu untuk alasannya.
        $fetchBanRow = static function () use ($deviceId, $makePdo): array|false {
            $pdoBan = $makePdo();
            $stmt   = $pdoBan->prepare(
                'SELECT reason FROM kiosk_banned_devices
                 WHERE device_id = ? AND unlocked_at IS NULL
                 ORDER BY id DESC LIMIT 1'
            );
            $stmt->execute([$deviceId]);

            return $stmt->fetch(PDO::FETCH_ASSOC);
        };

        if ($isBanned === null) {
            // Cache dingin atau rusak: tanya database. TIDAK boleh dianggap
            // "tidak terblokir" — itu jalur gagal-terbuka yang sunyi.
            try {
                $row             = $fetchBanRow();
                $isBanned        = $row !== false;
                $banReason       = $isBanned ? (string) $row['reason'] : '';
                $hasCachedReason = $isBanned;

                try {
                    $redis->setex($banCacheKey, 30, $isBanned ? '1' : '0');
                    if ($isBanned) {
                        $redis->setex($banReasonKey, 30, $banReason);
                    } else {
                        $redis->del($banReasonKey);
                    }
                } catch (Throwable $e) {
                    error_log('[kiosk-heartbeat] gagal menulis cache ban: ' . $e->getMessage());
                }
            } catch (Throwable $e) {
                // Gagal-tertutup di sini akan menolak SETIAP perangkat
                // saat database bermasalah sekejap, bukan hanya yang
                // terblokir — presence seluruh armada ujian ikut runtuh
                // karena masalah yang tak ada hubungannya dengan status
                // ban perangkat mana pun. Cabang ini sengaja tidak menulis
                // '0' ke cache, jadi verdict keliru itu tidak bertahan
                // melewati gangguan — heartbeat berikutnya menanyakan
                // ulang ke database. Alasan "situsnya toh sudah
                // maintenance" TIDAK berlaku di sini: berkas ini sengaja
                // dikecualikan dari gerbang maintenance nginx dan tetap
                // menjawab saat sisa situs tidak, dan catch (Throwable)
                // ini menyala untuk kegagalan apa pun — timeout,
                // max_connections habis, blip jaringan — bukan hanya
                // gangguan menyeluruh yang sudah ditandai deps:probe.
                error_log('[kiosk-heartbeat] cek ban gagal: ' . $e->getMessage());
                $isBanned  = false;
                $banReason = '';
            }
        }

        if ($isBanned) {
            if (!$hasCachedReason) {
                try {
                    $row = $fetchBanRow();
                    if ($row !== false) {
                        $banReason = (string) $row['reason'];
                        $redis->setex($banReasonKey, 30, $banReason);
                    }
                } catch (Throwable $e) {
                    error_log('[kiosk-heartbeat] gagal ambil alasan ban: ' . $e->getMessage());
                }
            }

            emitHeartbeatProto(403, ['status' => 'device_banned', 'ok' => false, 'device_blocked' => true, 'reason' => $banReason]);
        }
    }

    if ($ctxPhase === 'post_submit_review' || $ctxPhase === 'paused') {
        $redis->del($key);
        emitHeartbeatProto(200, [
            'status'           => 'ok',
            'ok'               => true,
            'phase'            => $ctxPhase,
            'server_time'      => $now,
            'next_interval_ms' => HEARTBEAT_NEXT_INTERVAL_MS,
        ]);
    }

    // Race-free audit of first heartbeat of a session:
    // HSETNX returns 1 only when the key is created.
    $isNew = $redis->hSetNx($key, 'ts', (string) $now);
    $redis->hMSet($key, $fields);
    $redis->expire($key, HEARTBEAT_LIVE_TTL_SECONDS);

    if ($isNew) {
        try {
            $pdo = $makePdo();
            $stmt = $pdo->prepare(
                'INSERT INTO exam_kiosk_events (exam_session_id, student_id, event_type, event_details, created_at)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $testId,
                $userId,
                'kiosk_online',
                json_encode([
                    'device_id'   => $fields['device_id'],
                    'battery'     => $fields['battery'],
                    'network'     => $fields['network'],
                    'app_version'  => $fields['app_version'],
                    'overlay_guard'=> $fields['overlay_guard'] === '1',
                    'pinned'       => $fields['pinned'],
                    'dnd'          => $fields['dnd'],
                ], JSON_UNESCAPED_UNICODE),
                date('Y-m-d H:i:s', $now),
            ]);
        } catch (Throwable $e) {
            // Audit is best-effort: a DB failure must not break the heartbeat.
            error_log('[kiosk-heartbeat] audit insert failed: ' . $e->getMessage());
        }
    }

    emitHeartbeatProto(200, [
        'status'           => 'ok',
        'ok'               => true,
        'phase'            => 'in_exam',
        'server_time'      => $now,
        'next_interval_ms' => HEARTBEAT_NEXT_INTERVAL_MS,
    ]);
} catch (Throwable $e) {
    error_log('[kiosk-heartbeat] error: ' . $e->getMessage());
    emitHeartbeatProto(503, ['status' => 'maintenance', 'ok' => false, 'mode' => 'redis']);
}
