<?php

namespace App\Libraries;

use App\Models\SettingModel;

/**
 * Satu sumber kebenaran untuk rem login per-IP.
 *
 * Format kunci, penambahan hitungan, penghapusan, dan pendaftaran dipakai oleh
 * LoginRateLimitFilter, AuthController (reset-on-success), command auth:unblock,
 * dan SuspendController. Tidak ada salinan kedua yang bisa menyimpang.
 */
class LoginThrottle
{
    /** Jendela hitung ulang, konstan (lihat spec: knob utama adalah jumlah, bukan durasi). */
    public const WINDOW_SECONDS = 900;

    /** Dipakai bila setting login_ip_max_attempts belum ada di DB. */
    public const DEFAULT_MAX_ATTEMPTS = 50;

    /** Dipakai bila setting login_pair_max_attempts belum ada di DB. */
    public const DEFAULT_PAIR_MAX_ATTEMPTS = 10;

    private const PREFIX             = 'login_attempts_ip:';
    private const PAIR_PREFIX        = 'login_attempts_pair:';
    private const ACCESS_REQ_PREFIX  = 'access_req_pair:';

    public static function key(string $ip): string
    {
        return self::PREFIX . $ip;
    }

    public static function pairKey(string $ip, string $username): string
    {
        $normalized = mb_strtolower(trim($username));
        return self::PAIR_PREFIX . md5($ip) . ':' . hash('sha256', $normalized);
    }

    public static function accessRequestPairKey(string $ip, string $username): string
    {
        $normalized = mb_strtolower(trim($username));
        return self::ACCESS_REQ_PREFIX . md5($ip) . ':' . hash('sha256', $normalized);
    }

    public static function hitAccessRequestPair(string $ip, string $username): ?int
    {
        $redis = RedisClient::getInstance();
        if (!$redis) {
            return null;
        }
        $key   = self::accessRequestPairKey($ip, $username);
        $count = (int) $redis->incr($key);
        if ($count === 1) {
            $redis->expire($key, self::WINDOW_SECONDS);
        }
        return $count;
    }

    public static function clearAccessRequestPair(string $ip, string $username): void
    {
        $normalized = trim($username);
        if ($normalized === '') {
            return;
        }
        try {
            $redis = RedisClient::getInstance();
            if ($redis) {
                $redis->del(self::accessRequestPairKey($ip, $normalized));
            }
        } catch (\Throwable $e) {
            log_message('error', 'LoginThrottle::clearAccessRequestPair gagal: ' . $e->getMessage());
        }
    }

    /**
     * INCR hitungan IP; pasang TTL pada hit pertama; kembalikan hitungan kini.
     * Null bila Redis tak tersedia. Sengaja TIDAK menelan exception: pemanggil
     * (filter) yang memutuskan fail-open, supaya keputusan A hidup di satu tempat.
     */
    public static function hit(string $ip): ?int
    {
        $redis = RedisClient::getInstance();
        if (!$redis) {
            return null;
        }
        $key   = self::key($ip);
        $count = (int) $redis->incr($key);
        if ($count === 1) {
            $redis->expire($key, self::WINDOW_SECONDS);
        }
        return $count;
    }

    /**
     * INCR hitungan per-(IP, username) dengan TTL WINDOW_SECONDS.
     */
    public static function hitPair(string $ip, string $username): ?int
    {
        $redis = RedisClient::getInstance();
        if (!$redis) {
            return null;
        }
        $key   = self::pairKey($ip, $username);
        $count = (int) $redis->incr($key);
        if ($count === 1) {
            $redis->expire($key, self::WINDOW_SECONDS);
        }
        return $count;
    }

    public static function maxAttempts(): int
    {
        // Ambang tak boleh pernah menjatuhkan pembaca (filter login, command,
        // halaman admin). Bila tabel settings sesaat tak terbaca, jatuh ke
        // default — konsisten dengan semangat fail-open (keputusan A).
        try {
            return (int) (new SettingModel())->getValue('login_ip_max_attempts', self::DEFAULT_MAX_ATTEMPTS);
        } catch (\Throwable $e) {
            log_message('error', 'LoginThrottle::maxAttempts fallback ke default: ' . $e->getMessage());
            return self::DEFAULT_MAX_ATTEMPTS;
        }
    }

    public static function pairMaxAttempts(): int
    {
        try {
            return (int) (new SettingModel())->getValue('login_pair_max_attempts', self::DEFAULT_PAIR_MAX_ATTEMPTS);
        } catch (\Throwable $e) {
            log_message('error', 'LoginThrottle::pairMaxAttempts fallback ke default: ' . $e->getMessage());
            return self::DEFAULT_PAIR_MAX_ATTEMPTS;
        }
    }

    public static function clearForPair(string $ip, string $username): void
    {
        $normalized = trim($username);
        if ($normalized === '') {
            return;
        }
        try {
            $redis = RedisClient::getInstance();
            if ($redis) {
                $redis->del(self::pairKey($ip, $normalized));
            }
        } catch (\Throwable $e) {
            log_message('error', 'LoginThrottle::clearForPair gagal: ' . $e->getMessage());
        }
    }

    public static function clearForIp(string $ip): void
    {
        try {
            $redis = RedisClient::getInstance();
            if ($redis) {
                $redis->del(self::key($ip));
                $pairPrefix = self::PAIR_PREFIX . md5($ip) . ':';
                $cursor = null;
                do {
                    $keys = $redis->scan($cursor, $pairPrefix . '*', 200);
                    if (!is_array($keys)) {
                        break;
                    }
                    foreach ($keys as $key) {
                        $redis->del($key);
                    }
                } while ($cursor !== null && $cursor > 0);
            }
        } catch (\Throwable $e) {
            log_message('error', 'LoginThrottle::clearForIp gagal: ' . $e->getMessage());
        }
    }

    /**
     * @return array<string,int> ip => hitungan kini, untuk diagnostik admin/CLI.
     */
    public static function activeBlocks(): array
    {
        $out = [];
        try {
            $redis = RedisClient::getInstance();
            if (!$redis) {
                return $out;
            }
            $cursor = null;
            do {
                $keys = $redis->scan($cursor, self::PREFIX . '*', 500);
                if (!is_array($keys)) {
                    break;
                }
                foreach ($keys as $key) {
                    $ip       = substr($key, strlen(self::PREFIX));
                    $out[$ip] = (int) $redis->get($key);
                }
            } while ($cursor !== null && $cursor > 0);
        } catch (\Throwable $e) {
            log_message('error', 'LoginThrottle::activeBlocks gagal: ' . $e->getMessage());
        }
        return $out;
    }

    public static function clearAll(): int
    {
        $removed = 0;
        try {
            $redis = RedisClient::getInstance();
            if (!$redis) {
                return 0;
            }
            $cursor = null;
            do {
                $keys = $redis->scan($cursor, self::PREFIX . '*', 500);
                if (!is_array($keys)) {
                    break;
                }
                foreach ($keys as $key) {
                    $redis->del($key);
                    $removed++;
                }
            } while ($cursor !== null && $cursor > 0);
            $pairCursor = null;
            do {
                $pairKeys = $redis->scan($pairCursor, self::PAIR_PREFIX . '*', 500);
                if (!is_array($pairKeys)) {
                    break;
                }
                foreach ($pairKeys as $key) {
                    $redis->del($key);
                    $removed++;
                }
            } while ($pairCursor !== null && $pairCursor > 0);
        } catch (\Throwable $e) {
            log_message('error', 'LoginThrottle::clearAll gagal: ' . $e->getMessage());
        }
        return $removed;
    }
}
