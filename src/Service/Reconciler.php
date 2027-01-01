<?php

declare(strict_types=1);

namespace DropSafe\Service;

use DropSafe\Core\Database;

/** Answers one KPI from the brief: are site orders and GA4 purchases within 5% of each other? */
final class Reconciler
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string,mixed> */
    public function report(): array
    {
        $site = (int) $this->db->value("SELECT COUNT(*) FROM orders WHERE confirmed_at IS NOT NULL AND channel = 'site'");
        $ga4 = (int) $this->db->value('SELECT COUNT(*) FROM ga4_purchases');
        $missing = $this->db->all(
            "SELECT o.public_id, o.payment_method, o.total, o.utm_source FROM orders o
             LEFT JOIN ga4_purchases g ON g.transaction_id = o.public_id
             WHERE o.confirmed_at IS NOT NULL AND o.channel = 'site' AND g.transaction_id IS NULL ORDER BY o.id DESC LIMIT 50"
        );
        $ghosts = (int) $this->db->value(
            'SELECT COUNT(*) FROM ga4_purchases g LEFT JOIN orders o ON o.public_id = g.transaction_id
             AND o.confirmed_at IS NOT NULL WHERE o.id IS NULL'
        );
        $wrongValue = (int) $this->db->value(
            'SELECT COUNT(*) FROM ga4_purchases g JOIN orders o ON o.public_id = g.transaction_id
             WHERE g.value <> o.total'
        );
        $gap = $site > 0 ? abs($site - $ga4) / $site : 0.0;

        return compact('site', 'ga4', 'missing', 'ghosts', 'wrongValue', 'gap') + ['ok' => $gap <= 0.05];
    }
}
