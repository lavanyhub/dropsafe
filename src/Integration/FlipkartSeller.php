<?php

declare(strict_types=1);

namespace DropSafe\Integration;

use DropSafe\Core\Cache;

/** Flipkart Marketplace Seller API v3, written from Flipkart's own documentation at seller.flipkart.com/api-docs. */
final class FlipkartSeller implements Marketplace
{
    private const OPEN = ['APPROVED', 'PACKING_IN_PROGRESS', 'PACKED', 'FORM_FAILED', 'READY_TO_DISPATCH'];
    private const GONE = ['PICKUP_COMPLETE', 'SHIPPED', 'DELIVERED', 'RETURN_REQUESTED', 'RETURNED'];

    /** @param \Closure():array<string,string> $listings SKU => Flipkart's product id (FSN) */
    public function __construct(
        private readonly string $appId,
        private readonly string $secret,
        private readonly string $location,
        private readonly Cache $cache,
        private readonly \Closure $listings,
        private readonly string $api = 'https://api.flipkart.net',
    ) {
    }

    public function name(): string
    {
        return 'flipkart';
    }

    public function isLive(): bool
    {
        return $this->appId !== '' && $this->secret !== '' && $this->location !== '';
    }

    public function orders(string $since, array $open): array
    {
        $pages = [Http::post("$this->api/sellers/v3/shipments/filter/", [
            'filter' => [
                'type' => 'preDispatch', 'states' => ['APPROVED', 'PACKED', 'READY_TO_DISPATCH'],
                // Orders can wait on hold before they reach us, so look back two more days.
                'orderDate' => ['from' => gmdate('Y-m-d\TH:i:s\Z', strtotime($since) - 2 * 86400), 'to' => gmdate('Y-m-d\TH:i:s\Z')],
            ],
            'pagination' => ['pageSize' => 20],
        ], $this->headers())];
        while (($pages[array_key_last($pages)]['hasMore'] ?? false) === true && count($pages) < 250) {
            $pages[] = Http::get($this->here((string) $pages[array_key_last($pages)]['nextPageUrl']), [], $this->headers());
        }
        // Cancelled and shipped orders leave that list, so the ones we still hold are asked for by number.
        foreach (array_chunk($open, 20) as $ids) {
            $pages[] = Http::get("$this->api/sellers/v3/shipments", ['orderIds' => implode(',', $ids)], $this->headers());
        }

        return self::byOrder(array_merge(...array_map(static fn (array $p): array => $p['shipments'] ?? [], $pages)));
    }

    /** One order can be split over several shipments, and the same line can show up on two pages.
     *  @param list<array<string,mixed>> $shipments
     *  @return list<array{id:string,state:'open'|'shipped'|'cancelled'|'other',items:array<string,int>,total:int}> */
    public static function byOrder(array $shipments): array
    {
        $lines = [];
        foreach ($shipments as $shipment) {
            foreach ($shipment['orderItems'] ?? [] as $item) {
                $lines[(string) $item['orderId']][(string) $item['orderItemId']] = $item;
            }
        }
        $orders = [];
        foreach ($lines as $id => $items) {
            $alive = array_filter($items, static fn (array $i): bool => $i['status'] !== 'CANCELLED');
            $states = array_column($alive, 'status');
            $skus = [];
            $total = 0;
            foreach ($alive as $item) {
                $skus[(string) $item['sku']] = ($skus[(string) $item['sku']] ?? 0) + (int) $item['quantity'];
                $total += (int) round((float) ($item['priceComponents']['totalPrice'] ?? 0) * 100);
            }
            $orders[] = ['id' => (string) $id, 'items' => $skus, 'total' => $total, 'state' => match (true) {
                $alive === [] => 'cancelled',
                array_diff($states, self::GONE) === [] => 'shipped',
                array_intersect($states, self::OPEN) !== [] => 'open',
                default => 'other',
            }];
        }

        return $orders;
    }

    public function setStock(array $units): array
    {
        $fsn = ($this->listings)();
        $sent = [];
        foreach (array_chunk(array_intersect_key($units, $fsn), 10, true) as $batch) { // ten is Flipkart's limit
            $body = [];
            foreach ($batch as $sku => $count) {
                $body[$sku] = ['product_id' => $fsn[$sku], 'locations' => [['id' => $this->location, 'inventory' => $count]]];
            }
            $reply = Http::post("$this->api/sellers/listings/v3/update/inventory", $body, $this->headers());
            foreach (array_keys($batch) as $sku) {
                // The call can succeed while one SKU inside it fails.
                if (strtolower((string) ($reply[$sku]['status'] ?? '')) !== 'failure' && isset($reply[$sku])) {
                    $sent[] = (string) $sku;
                } else {
                    error_log("Flipkart refused the stock of $sku.");
                }
            }
        }

        return $sent;
    }

    /** The next page address comes from the reply. Only its path is used, so our token never goes to another host. */
    private function here(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $query = (string) parse_url($url, PHP_URL_QUERY);

        return $this->api . (str_starts_with($path, '/sellers') ? '' : '/sellers') . $path . ($query === '' ? '' : "?$query");
    }

    /** @return list<string> */
    private function headers(): array
    {
        $token = $this->cache->remember('flipkart_token', 86400, fn (): string => (string) Http::get(
            "$this->api/oauth-service/oauth/token",
            ['grant_type' => 'client_credentials', 'scope' => 'Seller_Api'],
            ['Authorization: Basic ' . base64_encode("$this->appId:$this->secret")]
        )['access_token']);

        return ["Authorization: Bearer $token"];
    }
}
