<?php

declare(strict_types=1);

namespace DropSafe\Core;

final class RateLimiter
{
    public function __construct(private readonly Database $db, private readonly Cache $cache)
    {
    }

    public function allow(string $bucket, int $limit, int $seconds): bool
    {
        $bucket .= ':' . intdiv(time(), $seconds);
        $redis = $this->cache->redis();
        if ($redis !== null) {
            $hits = $redis->incr("rl:$bucket");
            if ($hits === 1) {
                $redis->expire("rl:$bucket", $seconds);
            }

            return $hits <= $limit;
        }
        $this->db->run(
            'INSERT INTO rate_hits (bucket, hits, expires_at) VALUES (?, 1, UTC_TIMESTAMP() + INTERVAL ? SECOND)
             ON DUPLICATE KEY UPDATE hits = hits + 1',
            [$bucket, $seconds]
        );

        return (int) $this->db->value('SELECT hits FROM rate_hits WHERE bucket = ?', [$bucket]) <= $limit;
    }
}
