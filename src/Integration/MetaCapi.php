<?php

declare(strict_types=1);

namespace DropSafe\Integration;

/** Server-side purchase event. Shares its event_id with the browser pixel so Meta counts the sale once. */
final class MetaCapi
{
    public function __construct(
        private readonly string $pixelId,
        private readonly string $token,
        private readonly string $version,
        private readonly string $logDir,
        private readonly string $testCode = '',
    ) {
    }

    /** @param array<string,mixed> $order
     *  @param list<array<string,mixed>> $lines
     *  @return array<string,mixed> */
    public static function event(array $order, array $lines, string $url): array
    {
        $hash = static fn (string $v): string => hash('sha256', strtolower(trim($v)));

        return [
            'event_name' => 'Purchase',
            'event_time' => strtotime($order['confirmed_at'] . ' UTC'),
            'event_id' => $order['public_id'],
            'action_source' => 'website',
            'event_source_url' => $url,
            'user_data' => array_filter([
                // Sent unhashed because Meta requires it: these match the sale to the ad click.
                'client_ip_address' => $order['ip'] ?? null,
                'client_user_agent' => $order['user_agent'] ?? null,
                'fbp' => $order['fbp'] ?? null,
                'fbc' => $order['fbc'] ?? null,
                'em' => [$hash($order['email'])],
                'ph' => [$hash('91' . $order['phone'])],
                'zp' => [$hash($order['pincode'])],
                'country' => [$hash('in')],
            ]),
            'custom_data' => [
                'currency' => 'INR',
                'value' => $order['total'] / 100,
                'order_id' => $order['public_id'],
                'contents' => array_map(
                    static fn (array $l): array => ['id' => $l['sku'], 'quantity' => (int) $l['qty']],
                    $lines
                ),
            ],
        ];
    }

    /** @param array<string,mixed> $event */
    public function send(array $event): void
    {
        if ($this->pixelId === '' || $this->token === '' || $this->version === '') {
            file_put_contents("$this->logDir/capi.log", json_encode($event) . "\n", FILE_APPEND | LOCK_EX);

            return;
        }
        Http::post(
            "https://graph.facebook.com/$this->version/$this->pixelId/events",
            ['data' => [$event]] + ($this->testCode !== '' ? ['test_event_code' => $this->testCode] : []),
            ["Authorization: Bearer $this->token"]
        );
    }
}
