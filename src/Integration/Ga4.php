<?php

declare(strict_types=1);

namespace DropSafe\Integration;

/** GA4 Measurement Protocol: reports the sales a browser never could, such as COD confirmed on WhatsApp later. */
final class Ga4
{
    public function __construct(
        private readonly string $measurementId,
        private readonly string $secret,
        private readonly string $logDir,
    ) {
    }

    /** @param array<string,mixed> $order
     *  @param list<array<string,mixed>> $lines
     *  @return array<string,mixed> */
    public static function purchase(array $order, array $lines): array
    {
        return [
            'client_id' => $order['ga_client_id'] ?: crc32((string) $order['visitor_id']) . '.' . strtotime((string) $order['created_at']),
            'timestamp_micros' => strtotime($order['confirmed_at'] . ' UTC') * 1000000,
            'events' => [['name' => 'purchase', 'params' => [
                'transaction_id' => $order['public_id'],
                'currency' => 'INR',
                'value' => $order['total'] / 100,
                'shipping' => $order['shipping'] / 100,
                'coupon' => $order['coupon_code'] ?? '',
                'items' => array_map(static fn (array $l): array => [
                    'item_id' => $l['sku'], 'item_name' => $l['name'], 'item_variant' => $l['colour'],
                    'price' => $l['unit_price'] / 100, 'quantity' => (int) $l['qty'],
                ], $lines),
            ]]],
        ];
    }

    /** @param array<string,mixed> $payload */
    public function send(array $payload): void
    {
        if ($this->measurementId === '' || $this->secret === '') {
            file_put_contents("$this->logDir/ga4.log", json_encode($payload) . "\n", FILE_APPEND | LOCK_EX);

            return;
        }
        Http::post('https://www.google-analytics.com/mp/collect?' . http_build_query([
            'measurement_id' => $this->measurementId, 'api_secret' => $this->secret,
        ]), $payload);
    }
}
