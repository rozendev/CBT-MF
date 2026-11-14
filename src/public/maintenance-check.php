<?php

/**
 * Standalone maintenance status probe — intentionally framework-free.
 *
 * Served directly by nginx (exact-match location, bypasses the maintenance
 * flag gate) so the maintenance troubleshooting page can poll it while the
 * app itself is unreachable. Answers with JSON only; never throws.
 *
 * Cannot share code with App\Libraries\DependencyHealth on purpose: loading
 * the framework needs the very dependencies this endpoint exists to report on.
 * Keep the timeouts here in step with that class.
 *
 * Response: { "mode": "deps"|"manual"|"none", "down": string[],
 *             "redis_ok": bool, "db_ok": bool, "message": string,
 *             "ts": int, "now": int }
 */

header('Content-Type: application/json');
header('Cache-Control: no-store, max-age=0');
http_response_code(200); // always 200: the BODY carries the state

const PROBE_TIMEOUT_SECONDS   = 2;
const PROBE_CACHE_TTL_SECONDS = 2;
const PROBE_RATE_WINDOW       = 10;
const PROBE_RATE_MAX          = 30;

$writable = dirname(__DIR__) . '/writable';
$cacheDir = is_dir($writable . '/cache') && is_writable($writable . '/cache')
    ? $writable . '/cache'
    : sys_get_temp_dir();

$flags    = [
    'manual' => $writable . '/.maintenance_manual',
    'deps'   => $writable . '/.maintenance_deps',
];

$mode    = 'none';
$message = '';
$down    = [];
$ts      = 0;

foreach ($flags as $flagMode => $flagPath) {
    $raw = is_file($flagPath) ? @file_get_contents($flagPath) : false;
    if ($raw === false) {
        continue;
    }

    $data = json_decode($raw, true);
    if (is_array($data)) {
        $mode    = $flagMode;
        $message = (string) ($data['message'] ?? '');
        $down    = is_array($data['down'] ?? null) ? array_values($data['down']) : [];
        $ts      = (int) ($data['ts'] ?? 0);
    } else {
        $mode = $flagMode;
        $ts   = (int) @filemtime($flagPath);
    }
    break; // manual takes precedence for display
}

$now      = time();
$clientIp = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
$cfIp     = trim((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
if (
    $cfIp !== ''
    && filter_var($cfIp, FILTER_VALIDATE_IP) !== false
    && preg_match('/\A(127\.|10\.|192\.168\.|172\.(1[6-9]|2[0-9]|3[01])\.|::1\z)/', $clientIp) === 1
) {
    $clientIp = $cfIp;
}

// Rate limit ringan per IP (berbasis lock file lokal agar tetap berjalan walau Redis mati).
$rlFile = rtrim($cacheDir, '/') . '/maint_rl_' . hash('sha256', $clientIp);
$rateExceeded = false;
$fh = @fopen($rlFile, 'c+');
if ($fh !== false) {
    if (@flock($fh, LOCK_EX)) {
        $rawRl = stream_get_contents($fh);
        $rlData = is_string($rawRl) && $rawRl !== '' ? json_decode($rawRl, true) : null;
        if (!is_array($rlData) || ($now - (int) ($rlData['start'] ?? 0)) >= PROBE_RATE_WINDOW) {
            $rlData = ['start' => $now, 'count' => 1];
        } else {
            $rlData['count'] = ((int) ($rlData['count'] ?? 0)) + 1;
        }
        $rateExceeded = $rlData['count'] > PROBE_RATE_MAX;
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, (string) json_encode($rlData));
        fflush($fh);
        @flock($fh, LOCK_UN);
    }
    fclose($fh);
}

if ($rateExceeded) {
    http_response_code(429);
    header('Retry-After: ' . PROBE_RATE_WINDOW);
    echo json_encode([
        'status'   => 'rate_limited',
        'mode'     => $mode,
        'down'     => $down,
        'redis_ok' => false,
        'db_ok'    => false,
        'message'  => $message,
        'ts'       => $ts,
        'now'      => $now,
    ]);
    exit;
}

// Micro-cache 2 detik untuk hasil probe Redis + MariaDB agar burst polling tidak membanjiri DB.
$probeCacheFile = rtrim($cacheDir, '/') . '/maint_probe_cache.json';
$cachedProbe = null;
$rawCache = is_file($probeCacheFile) ? @file_get_contents($probeCacheFile) : false;
if (is_string($rawCache) && $rawCache !== '') {
    $decodedCache = json_decode($rawCache, true);
    if (
        is_array($decodedCache)
        && isset($decodedCache['cached_at'], $decodedCache['redis_ok'], $decodedCache['db_ok'])
        && ($now - (int) $decodedCache['cached_at']) < PROBE_CACHE_TTL_SECONDS
    ) {
        $cachedProbe = $decodedCache;
    }
}

if ($cachedProbe !== null) {
    $redisOk = (bool) $cachedProbe['redis_ok'];
    $dbOk    = (bool) $cachedProbe['db_ok'];
} else {
    $redisOk = false;
    try {
        $redis = new Redis();
        if ($redis->connect(getenv('REDIS_HOST') ?: 'redis', (int) (getenv('REDIS_PORT') ?: 6379), PROBE_TIMEOUT_SECONDS)) {
            $redis->setOption(Redis::OPT_READ_TIMEOUT, PROBE_TIMEOUT_SECONDS);

            $password = (string) getenv('REDIS_PASSWORD');
            if ($password === '' || $redis->auth($password)) {
                $redisOk = (bool) $redis->ping();
            }
            $redis->close();
        }
    } catch (Throwable $e) {
        $redisOk = false;
    }

    // SELECT 1 rather than connect-only: a MariaDB that is read-only or out of
    // disk still completes a handshake while every write fails.
    $dbOk   = false;
    $mysqli = null;
    try {
        $mysqli = mysqli_init();
        if ($mysqli !== false) {
            $mysqli->options(MYSQLI_OPT_CONNECT_TIMEOUT, PROBE_TIMEOUT_SECONDS);
            $mysqli->options(MYSQLI_OPT_READ_TIMEOUT, PROBE_TIMEOUT_SECONDS);

            $connected = @$mysqli->real_connect(
                getenv('DB_HOST') ?: 'mariadb',
                getenv('DB_USERNAME') ?: '',
                getenv('DB_PASSWORD') ?: '',
                getenv('DB_DATABASE') ?: '',
                (int) (getenv('DB_PORT') ?: 3306),
            );

            if ($connected) {
                $result = @$mysqli->query('SELECT 1');
                if ($result !== false) {
                    $dbOk = true;
                    if ($result instanceof mysqli_result) {
                        $result->free();
                    }
                }
            }
        }
    } catch (Throwable $e) {
        $dbOk = false;
    } finally {
        if ($mysqli instanceof mysqli) {
            @$mysqli->close();
        }
    }

    $tmpProbe = @tempnam($cacheDir, 'mprobe_');
    if ($tmpProbe !== false) {
        @file_put_contents($tmpProbe, (string) json_encode([
            'cached_at' => $now,
            'redis_ok'  => $redisOk,
            'db_ok'     => $dbOk,
        ]));
        @rename($tmpProbe, $probeCacheFile);
    }
}

echo json_encode([
    'mode'     => $mode,
    'down'     => $down,
    'redis_ok' => (bool) $redisOk,
    'db_ok'    => (bool) $dbOk,
    'message'  => $message,
    'ts'       => $ts,
    'now'      => $now,
]);
