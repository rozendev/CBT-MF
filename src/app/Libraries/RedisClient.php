<?php

namespace App\Libraries;

class RedisClient
{
    /**
     * Connect timeout. Bounds the case where Redis is gone or the network is
     * partitioned.
     */
    public const CONNECT_TIMEOUT_SECONDS = 2;

    /**
     * Read timeout. Bounds the case that actually took the site down: Redis
     * alive but frozen — OOM, an AOF rewrite stall, swap thrash, or a paused
     * container. The TCP handshake still completes from the listen backlog, so
     * connect() succeeds instantly and the connect timeout never fires. Without
     * this option phpredis waits forever on the reply, pinning one php-fpm
     * worker per request until the pool is exhausted and the whole site,
     * /admin included, stops answering.
     *
     * MUST stay above zero: phpredis reads 0 as "wait forever", which is the
     * default and was the bug.
     */
    public const READ_TIMEOUT_SECONDS = 3;

    private static ?\Redis $instance = null;
    private static float $lastPingAt = 0.0;
    private const PING_CACHE_SECONDS = 2.0;

    public static function getInstance(): ?\Redis
    {
        if (self::$instance && self::$instance->isConnected()) {
            $now = microtime(true);
            if (($now - self::$lastPingAt) < self::PING_CACHE_SECONDS) {
                return self::$instance;
            }
            try {
                if (self::$instance->ping()) {
                    self::$lastPingAt = $now;
                    return self::$instance;
                }
            } catch (\Throwable $e) {
                self::$instance = null;
                self::$lastPingAt = 0.0;
            }
        }

        try {
            $redis = new \Redis();
            $config = RedisConnectionConfig::fromEnvironment();
            $host = $config->host;
            $port = $config->port;
            $password = $config->password;

            if (!$redis->connect($host, $port, self::CONNECT_TIMEOUT_SECONDS)) {
                log_message('error', "Could not connect to Redis at {$host}:{$port}");
                return null;
            }

            // Before AUTH, not after: a frozen Redis blocks on the auth reply
            // just as readily as on any other command.
            $redis->setOption(\Redis::OPT_READ_TIMEOUT, self::READ_TIMEOUT_SECONDS);

            if ($password !== '') {
                if (!$redis->auth($password)) {
                    log_message('error', "Redis authentication failed at {$host}:{$port}");
                    return null;
                }
            }

            self::$instance = $redis;
            self::$lastPingAt = microtime(true);
            return $redis;
        } catch (\Throwable $e) {
            log_message('error', 'Redis connection exception (' . get_class($e) . ')');
            return null;
        }
    }

    /**
     * Drops the cached connection so the next getInstance() dials again.
     * Used by tests; also the honest way to recover after a connection has
     * been seen to misbehave.
     */
    public static function reset(): void
    {
        if (self::$instance !== null) {
            try {
                self::$instance->close();
            } catch (\Throwable $e) {
                // Already broken — nothing to salvage.
            }
        }

        self::$instance = null;
        self::$lastPingAt = 0.0;
    }
}
