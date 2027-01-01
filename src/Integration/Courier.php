<?php

declare(strict_types=1);

namespace DropSafe\Integration;

use DropSafe\Core\Cache;

/**
 * Shiprocket when an API user is set, otherwise a zone table that behaves the same way.
 * Shiprocket tokens last ten days, so the login is cached and renewed by itself.
 */
final class Courier
{
    /** First PIN digits by zone, seen from a Hyderabad warehouse. Rates in paise for the first and each extra 500 g. */
    private const ZONES = [
        ['name' => 'local', 'pins' => ['500', '501'], 'first' => 3800, 'next' => 1800, 'days' => [1, 2]],
        ['name' => 'south', 'pins' => ['50', '51', '52', '53', '56', '57', '58', '59', '60', '61', '62', '63', '64', '67', '68', '69'],
            'first' => 5200, 'next' => 2600, 'days' => [2, 4]],
        ['name' => 'metro', 'pins' => ['11', '40', '41', '70', '38'], 'first' => 6000, 'next' => 3200, 'days' => [3, 5]],
        ['name' => 'remote', 'pins' => ['18', '19', '737', '744', '78', '79'], 'first' => 9800, 'next' => 6200, 'days' => [6, 9]],
    ];
    private const ELSEWHERE = ['name' => 'national', 'first' => 7200, 'next' => 4000, 'days' => [4, 6]];

    public function __construct(
        private readonly string $email,
        private readonly string $password,
        private readonly string $pickupPin,
        private readonly Cache $cache,
        /** @var array{name?:string,phone?:string,address?:string,city?:string,state?:string} where returns go */
        private readonly array $warehouse = [],
        private readonly string $api = 'https://apiv2.shiprocket.in/v1/external',
    ) {
    }

    public function isLive(): bool
    {
        return $this->email !== '' && $this->password !== '';
    }

    /**
     * Every courier that can take this parcel, cheapest first.
     *
     * @return list<array{id:int,name:string,cost:int,days:int,cod:bool,rating:float}>
     */
    public function rates(string $pincode, int $weightG, bool $cod): array
    {
        $slab = (int) (ceil(max(1, $weightG) / 500) * 500);
        $key = "rates:$pincode:$slab:" . (int) $cod;

        return $this->cache->remember($key, 3600, function () use ($pincode, $slab, $cod): array {
            $found = $this->isLive() ? $this->liveRates($pincode, $slab, $cod) : $this->tableRates($pincode, $slab, $cod);
            usort($found, static fn (array $a, array $b): int => $a['cost'] <=> $b['cost']);

            return $found;
        });
    }

    /** Cheapest courier that is not badly rated and not much slower than the fastest one.
     *  @param list<array<string,mixed>> $rates
     *  @return array<string,mixed>|null */
    public static function choose(array $rates): ?array
    {
        if ($rates === []) {
            return null;
        }
        $fastest = min(array_column($rates, 'days'));
        foreach ($rates as $rate) {
            if ($rate['rating'] >= 3.5 && $rate['days'] <= $fastest + 2) {
                return $rate;
            }
        }

        return $rates[0];
    }

    /** @param array<string,mixed> $order
     *  @param list<array<string,mixed>> $lines
     *  @return array{awb:string,courier:string,cost:int,days:int} */
    public function book(array $order, array $lines, int $weightG): array
    {
        $cod = $order['payment_method'] === 'cod';
        $pick = self::choose($this->rates((string) $order['pincode'], $weightG, $cod));
        if ($pick === null) {
            throw new \RuntimeException('No courier serves this PIN code.');
        }
        $result = ['courier' => (string) $pick['name'], 'cost' => (int) $pick['cost'], 'days' => (int) $pick['days']];
        if (!$this->isLive()) {
            return $result + ['awb' => 'SIM' . strtoupper(bin2hex(random_bytes(5)))];
        }
        if ($order['city'] === '' || $order['state'] === '') {
            throw new \RuntimeException('The courier needs a city and a state for this order.');
        }
        $created = $this->call('POST', '/orders/create/adhoc', [
            'order_id' => $order['public_id'], 'order_date' => $order['created_at'], 'pickup_location' => 'Primary',
            'billing_customer_name' => $order['name'], 'billing_last_name' => '', 'billing_address' => $order['address'],
            'billing_city' => $order['city'], 'billing_pincode' => $order['pincode'], 'billing_state' => $order['state'], 'billing_country' => 'India',
            'billing_email' => $order['email'], 'billing_phone' => $order['phone'], 'shipping_is_billing' => true,
            'order_items' => self::goods($lines),
            'payment_method' => $cod ? 'COD' : 'Prepaid', 'sub_total' => $order['total'] / 100,
        ] + self::box($weightG));
        return $result + ['awb' => $this->assign($created, (int) $pick['id'])];
    }

    /** Collects a parcel from the customer and brings it to our warehouse.
     *  @param array<string,mixed> $order
     *  @param list<array<string,mixed>> $lines only the returned units
     *  @return array{awb:string,courier:string} */
    public function bookReturn(array $order, array $lines, int $weightG, int $returnId): array
    {
        if (!$this->isLive()) {
            return ['awb' => 'SIMR' . strtoupper(bin2hex(random_bytes(5))), 'courier' => 'Surface Saver'];
        }
        foreach (['name', 'phone', 'address', 'city', 'state'] as $field) {
            if (($this->warehouse[$field] ?? '') === '') {
                throw new \RuntimeException('Add the warehouse address to .env before booking return pickups.');
            }
        }
        $created = $this->call('POST', '/orders/create/return', [
            'order_id' => "R$returnId-{$order['public_id']}", 'order_date' => gmdate('Y-m-d'),
            'pickup_customer_name' => $order['name'], 'pickup_address' => $order['address'], 'pickup_city' => $order['city'],
            'pickup_state' => $order['state'], 'pickup_country' => 'India', 'pickup_pincode' => $order['pincode'],
            'pickup_email' => $order['email'], 'pickup_phone' => $order['phone'],
            'shipping_customer_name' => $this->warehouse['name'], 'shipping_address' => $this->warehouse['address'],
            'shipping_city' => $this->warehouse['city'], 'shipping_state' => $this->warehouse['state'], 'shipping_country' => 'India',
            'shipping_pincode' => $this->pickupPin, 'shipping_phone' => $this->warehouse['phone'],
            'order_items' => self::goods($lines), 'payment_method' => 'Prepaid',
            'sub_total' => array_sum(array_map(static fn (array $l): float => $l['unit_price'] * $l['qty'] / 100, $lines)),
        ] + self::box($weightG));

        return ['awb' => $this->assign($created, null), 'courier' => 'Return pickup'];
    }

    /** Failed delivery: ask for another attempt. The PIN code cannot be changed this way. */
    public function reattempt(string $awb, string $date, string $phone, string $note): void
    {
        if ($this->isLive()) {
            $this->call('POST', '/ndr/' . rawurlencode($awb) . '/action', array_filter([
                'action' => 're-attempt', 'comments' => mb_substr($note, 0, 200), 'deferred_date' => $date, 'phone' => $phone,
            ]));
        }
    }

    /** Where is it now? Null when the courier has nothing we act on. */
    public function track(string $awb): ?string
    {
        if (!$this->isLive()) {
            return null;
        }
        $reply = $this->call('GET', '/courier/track/awb/' . rawurlencode($awb), []);

        return ShiprocketStatus::state((int) ($reply['tracking_data']['shipment_status'] ?? 0));
    }

    /** @param array<string,mixed> $created */
    private function assign(array $created, ?int $courierId): string
    {
        $shipment = $created['shipment_id'] ?? throw new \RuntimeException('Shiprocket did not create the parcel.');
        $reply = $this->call('POST', '/courier/assign/awb', ['shipment_id' => $shipment]
            + ($courierId === null ? ['is_return' => 1] : ['courier_id' => $courierId]));
        $awb = (string) ($reply['response']['data']['awb_code'] ?? throw new \RuntimeException('No AWB returned.'));
        try {
            $this->call('POST', '/courier/generate/pickup', ['shipment_id' => [$shipment]]);
        } catch (\RuntimeException $e) {
            // The parcel exists and has its number. Losing that would book and pay for a second one.
            error_log("Pickup for $awb must be asked for by hand: " . $e->getMessage());
        }

        return $awb;
    }

    /** @param list<array<string,mixed>> $lines
     *  @return list<array<string,mixed>> */
    private static function goods(array $lines): array
    {
        return array_map(static fn (array $l): array => [
            'name' => $l['name'], 'sku' => $l['sku'], 'units' => (int) $l['qty'], 'selling_price' => $l['unit_price'] / 100,
        ], $lines);
    }

    /** @return array<string,int|float> */
    private static function box(int $weightG): array
    {
        return ['length' => 45, 'breadth' => 32, 'height' => 16, 'weight' => $weightG / 1000];
    }

    /** @return list<array<string,mixed>> */
    private function liveRates(string $pincode, int $grams, bool $cod): array
    {
        $reply = $this->call('GET', '/courier/serviceability/', [
            'pickup_postcode' => $this->pickupPin, 'delivery_postcode' => $pincode,
            'weight' => $grams / 1000, 'cod' => (int) $cod,
        ]);

        return array_map(static fn (array $c): array => [
            'id' => (int) $c['courier_company_id'], 'name' => (string) $c['courier_name'],
            'cost' => (int) round((float) $c['rate'] * 100), 'days' => max(1, (int) ($c['estimated_delivery_days'] ?? 5)),
            'cod' => (bool) ($c['cod'] ?? false), 'rating' => (float) ($c['rating'] ?? 4),
        ], $reply['data']['available_courier_companies'] ?? []);
    }

    /** @return list<array<string,mixed>> */
    private function tableRates(string $pincode, int $grams, bool $cod): array
    {
        if (preg_match('/^[1-8]\d{5}$/', $pincode) !== 1) {
            return [];
        }
        $zone = self::ELSEWHERE;
        $best = 0;
        foreach (self::ZONES as $candidate) {
            foreach ($candidate['pins'] as $prefix) {
                if (str_starts_with($pincode, $prefix) && strlen($prefix) > $best) {
                    [$zone, $best] = [$candidate, strlen($prefix)];
                }
            }
        }
        if ($cod && $zone['name'] === 'remote') {
            return [];
        }
        $base = $zone['first'] + max(0, intdiv($grams, 500) - 1) * $zone['next'] + ($cod ? 3500 : 0);

        return [
            ['id' => 1, 'name' => 'Surface Saver', 'cost' => $base, 'days' => $zone['days'][1], 'cod' => $cod, 'rating' => 4.1],
            ['id' => 2, 'name' => 'Air Express', 'cost' => (int) ($base * 1.45), 'days' => $zone['days'][0], 'cod' => $cod, 'rating' => 4.5],
            ['id' => 3, 'name' => 'Budget Road', 'cost' => (int) ($base * .88), 'days' => $zone['days'][1] + 3, 'cod' => $cod, 'rating' => 3.2],
        ];
    }

    /** @param array<string,mixed> $data
     *  @return array<string,mixed> */
    private function call(string $verb, string $path, array $data): array
    {
        $token = $this->cache->remember('shiprocket_token', 8 * 86400, fn (): string => (string) (Http::post(
            $this->api . '/auth/login',
            ['email' => $this->email, 'password' => $this->password]
        )['token'] ?? throw new \RuntimeException('Shiprocket sign-in failed.')));
        $headers = ["Authorization: Bearer $token"];

        return $verb === 'GET' ? Http::get($this->api . $path, $data, $headers) : Http::post($this->api . $path, $data, $headers);
    }
}
