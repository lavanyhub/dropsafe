<?php

declare(strict_types=1);

namespace DropSafe\Core;

/** Redis when it is there, files when it is not (shared hosting). */
final class Cache
{
    private ?\Redis $redis = null;

    public function __construct(private readonly string $dir, string $redisHost = '')
    {
        if ($redisHost !== '' && class_exists(\Redis::class)) {
            try {
                $redis = new \Redis();
                if (@$redis->connect($redisHost, 6379, 0.2)) {
                    $this->redis = $redis;
                }
            } catch (\RedisException) {
                $this->redis = null;
            }
        }
    }

    public function redis(): ?\Redis
    {
        return $this->redis;
    }

    /** @param callable():mixed $make */
    public function remember(string $key, int $ttl, callable $make): mixed
    {
        $file = $this->dir . '/' . hash('xxh128', $key) . '.json';
        $raw = $this->redis !== null
            ? $this->redis->get("ds:$key")
            : (is_file($file) && filemtime($file) > time() - $ttl ? file_get_contents($file) : false);
        if (is_string($raw)) {
            return json_decode($raw, true);
        }
        $value = $make();
        $json = json_encode($value, JSON_THROW_ON_ERROR);
        $this->redis !== null
            ? $this->redis->setex("ds:$key", $ttl, $json)
            : file_put_contents($file, $json, LOCK_EX);

        return $value;
    }

    public function forget(string $key): void
    {
        $this->redis?->del("ds:$key");
        @unlink($this->dir . '/' . hash('xxh128', $key) . '.json');
    }
}
