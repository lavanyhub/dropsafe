<?php

declare(strict_types=1);

namespace DropSafe\Service;

use DropSafe\Core\Database;

final class Outbox
{
    private const MAX_ATTEMPTS = 6;

    public function __construct(private readonly Database $db)
    {
    }

    /** @param array<string,mixed> $payload
     *  @return bool false when this message was already queued once */
    public function add(string $topic, string $dedupeKey, array $payload, int $delayMinutes = 0): bool
    {
        return $this->db->run(
            'INSERT IGNORE INTO outbox (topic, dedupe_key, payload, available_at)
             VALUES (?, ?, ?, UTC_TIMESTAMP() + INTERVAL ? MINUTE)',
            [$topic, $dedupeKey, json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $delayMinutes]
        )->rowCount() === 1;
    }

    /**
     * SKIP LOCKED lets several workers run at once without sending anything twice.
     *
     * @param array<string,callable(array<string,mixed>):void> $handlers
     */
    public function work(array $handlers, int $limit = 50): int
    {
        $sent = 0;
        while ($sent < $limit) {
            $found = $this->db->transaction(function () use ($handlers): bool {
                $job = $this->db->one(
                    'SELECT * FROM outbox WHERE sent_at IS NULL AND available_at <= UTC_TIMESTAMP() AND attempts < ?
                     ORDER BY id LIMIT 1 FOR UPDATE SKIP LOCKED',
                    [self::MAX_ATTEMPTS]
                );
                if ($job === null) {
                    return false;
                }
                try {
                    $handlers[$job['topic']](json_decode((string) $job['payload'], true));
                    $this->db->run(
                        'UPDATE outbox SET sent_at = UTC_TIMESTAMP(), attempts = attempts + 1 WHERE id = ?',
                        [$job['id']]
                    );
                } catch (\Throwable $e) {
                    $this->db->run(
                        'UPDATE outbox SET attempts = attempts + 1, last_error = ?,
                         available_at = UTC_TIMESTAMP() + INTERVAL POW(2, attempts) MINUTE WHERE id = ?',
                        [mb_substr($e->getMessage(), 0, 250), $job['id']]
                    );
                }

                return true;
            });
            if (!$found) {
                break;
            }
            $sent++;
        }

        return $sent;
    }
}
