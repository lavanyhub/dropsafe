<?php

declare(strict_types=1);

namespace DropSafe\Service;

use DropSafe\Core\Database;

/** Marketing messages. Each one needs a yes from the person, and can be stopped with one click. */
final class Campaigns
{
    private const QUIET_DAYS = 75;

    public function __construct(private readonly Database $db, private readonly Outbox $outbox)
    {
    }

    /** Step one of two: only the owner of the inbox can finish this. The answer is the same for every address. */
    public function ask(string $email): void
    {
        $email = strtolower($email);
        $row = $this->db->one('SELECT confirmed_at, asked_at < UTC_TIMESTAMP() - INTERVAL 1 DAY old FROM subscribers WHERE email = ?', [$email]);
        if ($row !== null && ($row['confirmed_at'] !== null || !$row['old'])) {
            return;
        }
        $this->db->run('INSERT INTO subscribers (email) VALUES (?) ON DUPLICATE KEY UPDATE asked_at = UTC_TIMESTAMP()', [$email]);
        $this->outbox->add('campaign', "sub:" . hash('xxh128', $email) . gmdate(':Ymd'), ['template' => 'confirm_signup', 'email' => $email]);
    }

    /** Step two: they pressed the link in the email. A new yes also cancels an old "stop". */
    public function confirm(string $email): bool
    {
        $done = $this->db->run(
            'UPDATE subscribers SET confirmed_at = UTC_TIMESTAMP() WHERE email = ? AND confirmed_at IS NULL',
            [$email]
        )->rowCount() === 1;
        if ($done) {
            $this->db->run('DELETE FROM unsubscribes WHERE email_hash = ?', [Emails::hash($email)]);
            $this->outbox->add('campaign', 'welcome:' . hash('xxh128', $email), ['template' => 'welcome', 'email' => $email]);
        }

        return $done;
    }

    /** Buyers who have been quiet for a while get one message, and then nothing until they buy again. */
    public function winBack(int $limit = 200): int
    {
        $rows = $this->db->all(
            "SELECT email, MAX(id) id, MAX(name) name, MAX(phone) phone FROM orders
             WHERE channel = 'site' AND email <> '' AND confirmed_at IS NOT NULL
             GROUP BY email HAVING MAX(confirmed_at) BETWEEN UTC_TIMESTAMP() - INTERVAL ? DAY AND UTC_TIMESTAMP() - INTERVAL ? DAY
             AND SUM(status = 'delivered') > 0 AND MAX(CASE WHEN marketing_ok THEN id END) = MAX(id) LIMIT " . $limit,
            [self::QUIET_DAYS + 30, self::QUIET_DAYS]
        );
        $queued = 0;
        foreach ($rows as $row) {
            // The key holds their last order, so the same silence never earns a second message.
            $queued += (int) $this->outbox->add('campaign', "back:{$row['id']}", [
                'template' => 'win_back', 'email' => $row['email'], 'name' => $row['name'], 'order_id' => (int) $row['id'],
            ]);
        }

        return $queued;
    }
}
