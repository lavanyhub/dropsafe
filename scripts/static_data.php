<?php

/** What the browser demo needs to know, taken from the real shop: prices, stock, codes, states and courier times. */

declare(strict_types=1);

use DropSafe\App;
use DropSafe\Integration\Courier;
use DropSafe\Service\India;
use DropSafe\Service\Returns;

require __DIR__ . '/../vendor/autoload.php';

$app = new App(dirname(__DIR__));
$items = [];
foreach (
    $app->db->all('SELECT v.id, v.sku, v.colour, v.image, v.price, v.stock - v.reserved free, p.name, p.slug, p.category, p.tagline, p.description
        FROM variants v JOIN products p ON p.id = v.product_id WHERE p.active = 1 ORDER BY p.sort, v.id') as $v
) {
    $items[(int) $v['id']] = ['price' => (int) $v['price'], 'free' => (int) $v['free']] + $v;
}
$pins = [];
for ($zone = 110; $zone < 900; $zone++) {
    $pick = Courier::choose($app->courier->rates("{$zone}001", 800, false));
    $pins[$zone] = [
        (int) array_search(India::stateFor("{$zone}001"), India::STATES, true),
        ($pick['days'] ?? 0) + 2,
        (int) ($app->courier->rates("{$zone}001", 800, true) !== []),
    ];
}
echo json_encode([
    'items' => $items, 'coupons' => array_column($app->db->all('SELECT code, kind, value, min_subtotal, prepaid_only FROM coupons WHERE active = 1'), null, 'code'),
    'states' => India::STATES, 'pins' => $pins, 'reasons' => Returns::REASONS, 'freeFrom' => 149900, 'fee' => 7900,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
