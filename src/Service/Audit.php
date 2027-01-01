<?php

declare(strict_types=1);

namespace DropSafe\Service;

use DropSafe\Core\Database;

/** Who changed what, from where. Rows are only ever added. */
final class Audit
{
    public function __construct(private readonly Database $db)
    {
    }

    public function log(?int $adminId, string $action, string $subject = '', string $detail = '', string $ip = ''): void
    {
        $this->db->run(
            'INSERT INTO audit_log (admin_id, action, subject, detail, ip) VALUES (?, ?, ?, ?, ?)',
            [$adminId, $action, mb_substr($subject, 0, 80), mb_substr($detail, 0, 400), $ip]
        );
    }
}
