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

require_once dirname(__DIR__) . '/app/Libraries/Protobuf/ProtoWire.php';
require_once dirname(__DIR__) . '/app/Libraries/Protobuf/ProtoSchema.php';

use App\Libraries\Protobuf\ProtoSchema;

header('Content-Type: application/x-protobuf');
header('X-Proto-Schema: MaintenanceCheckResponse');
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
        if ($flagMode === 'deps' && is_array($data['down'] ?? null)) {
            $down = array_values(array_unique(array_merge($down, $data['down'])));
        }
        if ($mode === 'none') {
            $mode    = $flagMode;
            $message = (string) ($data['message'] ?? '');
            $ts      = (int) ($data['ts'] ?? 0);
        } elseif ($message === '' && !empty($data['message'])) {
            $message = (string) $data['message'];
        }
    } else {
        if ($mode === 'none') {
            $mode = $flagMode;
            $ts   = (int) @filemtime($flagPath);
        }
    }
}

$now      = time();
$clientIp = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
$cfIp     = trim((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));

$isTrustedProxyIp = static function (string $ip): bool {
    if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
        return false;
    }
    $trustedCidrs = [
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
                $trustedCidrs[] = $cidr;
            }
        }
    }
    foreach ($trustedCidrs as $cidr) {
        if (!str_contains($cidr, '/')) {
            if ($ip === $cidr) {
                return true;
            }
            continue;
        }
        [$subnet, $bitsStr] = explode('/', $cidr, 2);
        $ipBin  = @inet_pton($ip);
        $subBin = @inet_pton($subnet);
        if ($ipBin === false || $subBin === false || strlen($ipBin) !== strlen($subBin)) {
            continue;
        }
        $bits    = (int) $bitsStr;
        $maxBits = strlen($ipBin) * 8;
        if ($bits < 0 || $bits > $maxBits) {
            continue;
        }
        $bytes = intdiv($bits, 8);
        $rem   = $bits % 8;
        if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($subBin, 0, $bytes)) {
            continue;
        }
        if ($rem > 0) {
            $mask = (~((1 << (8 - $rem)) - 1)) & 0xFF;
            if ((ord($ipBin[$bytes]) & $mask) !== (ord($subBin[$bytes]) & $mask)) {
                continue;
            }
        }
        return true;
    }
    return false;
};

if ($cfIp !== '' && filter_var($cfIp, FILTER_VALIDATE_IP) !== false && $isTrustedProxyIp($clientIp)) {
    $clientIp = $cfIp;
}

// Bersihkan file rate-limit basi secara probabilistik agar direktori cache tidak menumpuk.
if (mt_rand(1, 50) === 1) {
    $staleCutoff = $now - (PROBE_RATE_WINDOW * 6);
    $staleFiles  = @glob(rtrim($cacheDir, '/') . '/maint_rl_*');
    if (is_array($staleFiles)) {
        foreach ($staleFiles as $sf) {
            $mtime = @filemtime($sf);
            if ($mtime !== false && $mtime < $staleCutoff) {
                @unlink($sf);
            }
        }
    }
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
    echo ProtoSchema::encode('MaintenanceCheckResponse', [
        'status'      => 'rate_limited',
        'maintenance' => $mode !== 'none',
        'mode'        => $mode,
        'down'        => $down,
        'redis_ok'    => false,
        'db_ok'       => false,
        'message'     => $message,
        'server_time' => $now,
        'ts'          => $ts,
        'now'         => $now,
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

echo ProtoSchema::encode('MaintenanceCheckResponse', [
    'status'      => $mode === 'none' ? 'ok' : 'maintenance',
    'maintenance' => $mode !== 'none',
    'mode'        => $mode,
    'down'        => $down,
    'redis_ok'    => (bool) $redisOk,
    'db_ok'       => (bool) $dbOk,
    'message'     => $message,
    'server_time' => $now,
    'ts'          => $ts,
    'now'         => $now,
]);
