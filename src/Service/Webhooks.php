<?php

declare(strict_types=1);

namespace DropSafe\Service;

use DropSafe\Core\Database;
use DropSafe\Integration\Signature;

final class Webhooks
{
    public function __construct(
        private readonly Database $db,
        private readonly Orders $orders,
        private readonly string $secret,
    ) {
    }

    /** @return array{status:int,result:string} */
    public function razorpay(string $rawBody, string $signature, string $eventId): array
    {
        // Verify the raw bytes. Re-encoding the JSON first would change them and break the signature.
        if (!Signature::validWebhook($rawBody, $signature, $this->secret)) {
            return ['status' => 400, 'result' => 'bad_signature'];
        }
        $event = json_decode($rawBody, true);
        $payment = $event['payload']['payment']['entity'] ?? null;
        $eventId = $eventId !== '' ? $eventId : hash('sha256', $rawBody);
        $type = (string) ($event['event'] ?? '');

        $result = 'ignored';
        if ($type === 'payment.captured' && is_array($payment)) {
            $result = $this->orders->markPaid(
                (string) $payment['order_id'],
                (string) $payment['id'],
                (int) $payment['amount']
            );
        }
        if ($type === 'payment_link.paid' && is_array($payment)) {
            $result = $this->orders->markLinkPaid(
                (string) ($event['payload']['payment_link']['entity']['id'] ?? ''),
                (string) $payment['id'],
                (int) $payment['amount']
            );
        }
        // Recorded after the work: if we crash midway Razorpay retries, and markPaid is safe to repeat.
        $this->db->run(
            'INSERT INTO webhook_events (event_id, type) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE deliveries = deliveries + 1',
            [mb_substr($eventId, 0, 64), mb_substr($type, 0, 60)]
        );

        return ['status' => 200, 'result' => $result];
    }
}
