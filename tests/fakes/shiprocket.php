<?php

/** Walks one paid order through the live Shiprocket client: booking, failed delivery, new attempt, lookup, return. */

declare(strict_types=1);

use DropSafe\App;

require __DIR__ . '/../../vendor/autoload.php';

$app = new App(dirname(__DIR__, 2));
$app->cache->forget('shiprocket_token');
$variant = (int) $app->db->value('SELECT id FROM variants WHERE stock - reserved > 2 LIMIT 1');
$buyer = ['name' => 'Asha Rao', 'email' => 'a@example.com', 'phone' => '9876543210', 'address' => '14, Lake View Road, Ward 3',
    'city' => 'Bengaluru', 'state' => 'Karnataka', 'pincode' => '560091'];
$order = $app->orders->place([$variant => 1], $buyer, 'prepaid', null);
$id = (int) $order['id'];
$app->orders->markPaid($order['gateway_order_id'], 'pay_sr' . bin2hex(random_bytes(4)), (int) $order['total']);
echo 'booked: ', var_export($app->orders->dispatch($id, $app->courier), true), "\n";
$awb = (string) $app->db->value('SELECT awb FROM shipments WHERE order_id = ?', [$id]);
$app->orders->courierUpdate($awb, 'ndr');
$day = new DateTimeImmutable('tomorrow', new DateTimeZone('Asia/Kolkata'));
$day = $day->format('N') === '7' ? $day->modify('+1 day') : $day;
echo 'new attempt: ', $app->orders->retryDelivery($id, $day->format('Y-m-d'), '', '', $app->courier) ?: 'accepted', "\n";
$app->db->run('UPDATE shipments SET checked_at = UTC_TIMESTAMP() WHERE awb <> ?', [$awb]);
echo 'lookup found news on ', $app->orders->checkQuietParcels($app->courier), " parcel\n";
$app->orders->courierUpdate($awb, 'delivered');
$return = $app->returns->request($id, [$variant => 1], 'size', '', '');
echo 'return pickup: ', var_export($app->returns->approve($return, $app->courier), true), "\n";
foreach (json_decode((string) file_get_contents('http://127.0.0.1:9099/seen'), true)['parcels'] as [$path, $body]) {
    echo "  $path ", implode(', ', array_slice(array_keys($body), 0, 4)), "\n";
}
