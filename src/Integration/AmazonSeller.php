<?php

declare(strict_types=1);

namespace DropSafe\Integration;

use DropSafe\Core\Cache;

/**
 * Selling Partner API, written against Amazon's published models: Orders 2026-01-01 and Listings Items 2021-08-01.
 * India is served from the Europe endpoint.
 */
final class AmazonSeller implements Marketplace
{
    public const INDIA = 'A21TJRUUN4KGV';

    public function __construct(
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly string $refreshToken,
        private readonly string $sellerId,
        private readonly Cache $cache,
        private readonly string $api = 'https://sellingpartnerapi-eu.amazon.com',
        private readonly string $auth = 'https://api.amazon.com/auth/o2/token',
    ) {
    }

    public function name(): string
    {
        return 'amazon';
    }

    public function isLive(): bool
    {
        return $this->refreshToken !== '' && $this->clientId !== '' && $this->sellerId !== '';
    }

    /** Amazon reports changes by time, so $open is not needed: cancelled and shipped orders come back by themselves. */
    public function orders(string $since, array $open): array
    {
        $found = [];
        $query = ['lastUpdatedAfter' => $since, 'marketplaceIds' => self::INDIA, 'fulfilledBy' => 'MERCHANT', 'includedData' => 'PROCEEDS,FULFILLMENT'];
        do {
            $page = Http::get("$this->api/orders/2026-01-01/orders", $query, $this->headers());
            foreach ($page['orders'] ?? [] as $order) {
                $items = [];
                foreach ($order['orderItems'] ?? [] as $item) {
                    $sku = (string) ($item['product']['sellerSku'] ?? '');
                    $items[$sku] = ($items[$sku] ?? 0) + (int) ($item['quantityOrdered'] ?? 0);
                }
                $found[] = [
                    'id' => (string) $order['orderId'],
                    'state' => match ((string) ($order['fulfillment']['fulfillmentStatus'] ?? '')) {
                        'UNSHIPPED', 'PARTIALLY_SHIPPED' => 'open',
                        'SHIPPED' => 'shipped',
                        'CANCELLED' => 'cancelled',
                        default => 'other',
                    },
                    'items' => $items,
                    'total' => (int) round((float) ($order['proceeds']['grandTotal']['amount'] ?? 0) * 100),
                ];
            }
            $next = $page['pagination']['nextToken'] ?? null;
            $query['paginationToken'] = (string) $next;
        } while ($next !== null);

        return $found;
    }

    public function setStock(array $units): array
    {
        foreach ($units as $sku => $count) {
            $this->sendStock((string) $sku, $count);
        }

        return array_map(strval(...), array_keys($units));
    }

    private function sendStock(string $sku, int $units): void
    {
        Http::patch(
            "$this->api/listings/2021-08-01/items/" . rawurlencode($this->sellerId) . '/' . rawurlencode($sku)
                . '?marketplaceIds=' . self::INDIA,
            ['productType' => 'PRODUCT', 'patches' => [[
                'op' => 'replace',
                'path' => '/attributes/fulfillment_availability',
                'value' => [['fulfillment_channel_code' => 'DEFAULT', 'quantity' => $units]],
            ]]],
            $this->headers()
        );
    }

    /** @return list<string> */
    private function headers(): array
    {
        $token = $this->cache->remember('amazon_token', 3000, fn (): string => (string) Http::post($this->auth, [
            'grant_type' => 'refresh_token', 'refresh_token' => $this->refreshToken,
            'client_id' => $this->clientId, 'client_secret' => $this->clientSecret,
        ])['access_token']);

        return ["x-amz-access-token: $token"];
    }
}
