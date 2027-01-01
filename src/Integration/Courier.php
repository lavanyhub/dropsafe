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
    private const API = 'https://apiv2.shiprocket.in/v1/external';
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
        $created = $this->call('POST', '/orders/create/adhoc', [
            'order_id' => $order['public_id'], 'order_date' => $order['created_at'], 'pickup_location' => 'Primary',
            'billing_customer_name' => $order['name'], 'billing_last_name' => '', 'billing_address' => $order['address'],
            'billing_city' => '', 'billing_pincode' => $order['pincode'], 'billing_state' => '', 'billing_country' => 'India',
            'billing_email' => $order['email'], 'billing_phone' => $order['phone'], 'shipping_is_billing' => true,
            'order_items' => array_map(static fn (array $l): array => [
                'name' => $l['name'], 'sku' => $l['sku'], 'units' => (int) $l['qty'],
                'selling_price' => $l['unit_price'] / 100,
            ], $lines),
            'payment_method' => $cod ? 'COD' : 'Prepaid', 'sub_total' => $order['total'] / 100,
            'length' => 45, 'breadth' => 32, 'height' => 16, 'weight' => $weightG / 1000,
        ]);
        $awb = $this->call('POST', '/courier/assign/awb', [
            'shipment_id' => $created['shipment_id'] ?? throw new \RuntimeException('Shiprocket did not create the parcel.'),
            'courier_id' => $pick['id'],
        ]);

        return $result + [
            'awb' => (string) ($awb['response']['data']['awb_code'] ?? throw new \RuntimeException('No AWB returned.')),
        ];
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
            self::API . '/auth/login',
            ['email' => $this->email, 'password' => $this->password]
        )['token'] ?? throw new \RuntimeException('Shiprocket sign-in failed.')));
        $headers = ["Authorization: Bearer $token"];

        return $verb === 'GET' ? Http::get(self::API . $path, $data, $headers) : Http::post(self::API . $path, $data, $headers);
    }
}
