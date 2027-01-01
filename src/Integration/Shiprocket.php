<?php

declare(strict_types=1);

namespace DropSafe\Integration;

/** Books a parcel. Without a token it returns a made-up AWB so the whole flow still runs locally. */
final class Shiprocket
{
    private const API = 'https://apiv2.shiprocket.in/v1/external';

    public function __construct(private readonly string $token)
    {
    }

    /** @param array<string,mixed> $order
     *  @param list<array<string,mixed>> $lines
     *  @return array{awb:string,courier:string} */
    public function book(array $order, array $lines, int $weightG): array
    {
        if ($this->token === '') {
            return ['awb' => 'SIM' . strtoupper(bin2hex(random_bytes(5))), 'courier' => 'Simulated courier'];
        }
        $auth = ["Authorization: Bearer $this->token"];
        $created = Http::post(self::API . '/orders/create/adhoc', [
            'order_id' => $order['public_id'],
            'order_date' => $order['created_at'],
            'pickup_location' => 'Primary',
            'billing_customer_name' => $order['name'],
            'billing_last_name' => '',
            'billing_address' => $order['address'],
            'billing_city' => '',
            'billing_pincode' => $order['pincode'],
            'billing_state' => '',
            'billing_country' => 'India',
            'billing_email' => $order['email'],
            'billing_phone' => $order['phone'],
            'shipping_is_billing' => true,
            'order_items' => array_map(static fn (array $l): array => [
                'name' => $l['name'], 'sku' => $l['sku'], 'units' => (int) $l['qty'],
                'selling_price' => $l['unit_price'] / 100,
            ], $lines),
            'payment_method' => $order['payment_method'] === 'cod' ? 'COD' : 'Prepaid',
            'sub_total' => $order['total'] / 100,
            'length' => 45, 'breadth' => 32, 'height' => 16, 'weight' => $weightG / 1000,
        ], $auth);
        $awb = Http::post(self::API . '/courier/assign/awb', ['shipment_id' => $created['shipment_id']], $auth);

        return [
            'awb' => (string) ($awb['response']['data']['awb_code'] ?? throw new \RuntimeException('No AWB returned')),
            'courier' => (string) ($awb['response']['data']['courier_name'] ?? 'Unknown'),
        ];
    }
}
