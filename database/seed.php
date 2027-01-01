<?php

/** Fictional brand, products and prices. @var DropSafe\App $app @var array<int,string> $argv */

declare(strict_types=1);

$catalogue = [
    ['ridge-24', 'Ridge 24 Backpack', 'Backpacks', 'one bag for the desk and the overnight bus',
        'A 24 litre backpack with a lay-flat main zip, a padded 15.6 inch laptop sleeve and two bottle pockets. Recycled polyester with a water-resistant coating: fine in a downpour, not for swimming.',
        ['Capacity' => '24 L', 'Fits laptop' => '15.6 inch', 'Size' => '30 × 15 × 47 cm', 'Weight' => '780 g'], 780,
        [['cobalt', 'Cobalt', '#2340D9', 2199, 40], ['moss', 'Moss', '#4A5A3A', 2199, 25], ['graphite', 'Graphite', '#363A44', 2199, 6]]],
    ['haul-38', 'Haul 38 Duffel', 'Duffels', 'three days of clothes, one shoulder',
        'A 38 litre duffel that fits most cabin limits. The front pocket takes tickets and a charger, and the reinforced base handles wet platforms.',
        ['Capacity' => '38 L', 'Fits laptop' => 'No sleeve', 'Size' => '50 × 25 × 27 cm', 'Weight' => '720 g'], 720,
        [['cobalt', 'Cobalt', '#2340D9', 2499, 18], ['moss', 'Moss', '#4A5A3A', 2499, 0]]],
    ['loop-6', 'Loop 6 Sling', 'Slings', 'phone, power bank, passport',
        'A 6 litre sling that sits flat on your back and swings to the front at security. Two zips, no maze of pockets.',
        ['Capacity' => '6 L', 'Fits laptop' => 'Tablet, 11 inch', 'Size' => '33 × 10 × 22 cm', 'Weight' => '340 g'], 340,
        [['graphite', 'Graphite', '#363A44', 1499, 30], ['cobalt', 'Cobalt', '#2340D9', 1499, 12]]],
    ['nest-tech', 'Nest Tech Organiser', 'Organisers', 'every cable, findable in the dark',
        'A structured pouch for chargers, cables and drives. Opens flat so you can see everything at once.',
        ['Capacity' => '2.5 L', 'Fits laptop' => 'No', 'Size' => '25 × 9 × 15 cm', 'Weight' => '210 g'], 210,
        [['cobalt', 'Cobalt', '#2340D9', 999, 60], ['graphite', 'Graphite', '#363A44', 999, 4]]],
];
foreach ($catalogue as $sort => [$slug, $name, $category, $tagline, $description, $specs, $weight, $variants]) {
    $app->db->run(
        'INSERT INTO products (slug, name, category, tagline, description, specs, weight_g, sort) VALUES (?,?,?,?,?,?,?,?)',
        [$slug, $name, $category, $tagline, $description, json_encode($specs, JSON_UNESCAPED_UNICODE), $weight, $sort]
    );
    $productId = $app->db->pdo->lastInsertId();
    foreach ($variants as [$key, $colour, $hex, $price, $stock]) {
        $app->db->run(
            'INSERT INTO variants (product_id, sku, colour, hex, image, price, stock) VALUES (?,?,?,?,?,?,?)',
            [$productId, strtoupper("$slug-$key"), $colour, $hex, "$slug-$key", $price * 100, $stock]
        );
        $app->db->run(
            "INSERT INTO stock_ledger (variant_id, action, qty) VALUES (?, 'opening', ?)",
            [$app->db->pdo->lastInsertId(), $stock]
        );
    }
}
$app->db->run("INSERT INTO coupons (code, kind, value, min_subtotal, prepaid_only, usage_limit) VALUES
    ('PREPAID5', 'percent', 5, 0, 1, NULL), ('FIRST200', 'flat', 20000, 150000, 0, 100)");
$app->cache->forget('catalogue');
echo "Catalogue seeded.\n";

if (in_array('--demo', $argv, true)) {
    // Synthetic shoppers pushed through the real order code, so the control room has something to show.
    mt_srand(7);
    $app->db->run('UPDATE variants SET stock = stock + 60 WHERE stock > 10');
    $ids = array_column($app->db->all('SELECT id FROM variants WHERE stock > 10'), 'id');
    $sources = [['instagram', 'paid'], ['google', 'cpc'], ['google', 'organic'], ['whatsapp', 'crm'], [null, null]];
    $names = ['Asha Rao', 'Imran Khan', 'Neha Gupta', 'Karthik Reddy', 'Meera Nair', 'Dev Patel', 'Sana Shaikh', 'Arjun Das'];
    $placed = [];
    for ($i = 0; $i < 900; $i++) {
        $visitor = substr(md5("v$i"), 0, 16);
        $arm = $app->experiment->expose('pdp_delivery_promise', $visitor);
        if (mt_rand(1, 1000) > ($arm === 'B' ? 200 : 130)) {
            continue;
        }
        $cod = mt_rand(1, 100) <= 45;
        [$source, $medium] = $sources[array_rand($sources)];
        $weak = mt_rand(1, 100) <= 22;
        $order = $app->orders->place(
            [(int) $ids[mt_rand(0, count($ids) - 1)] => 1],
            ['name' => $names[mt_rand(0, 7)], 'email' => "shopper$i@example.com", 'phone' => '9' . sprintf('%09d', $i * 7919),
                'address' => $weak ? 'near bus stand' : mt_rand(1, 400) . ', Lake View Road, Ward ' . mt_rand(1, 60), 'pincode' => '500081'],
            $cod ? 'cod' : 'prepaid',
            !$cod && mt_rand(0, 1) ? 'PREPAID5' : null,
            ['utm_source' => $source, 'utm_medium' => $medium, 'utm_campaign' => $source ? 'new_year_drop' : null, 'visitor' => $visitor]
        );
        if (!$cod && mt_rand(1, 100) <= 82) {
            $raw = json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => [
                'id' => "pay_demo$i", 'order_id' => $order['gateway_order_id'], 'amount' => (int) $order['total']]]]]);
            $sign = hash_hmac('sha256', $raw, $app->config->get('RAZORPAY_WEBHOOK_SECRET'));
            for ($r = mt_rand(1, 10) > 8 ? 2 : 1; $r > 0; $r--) {
                $app->webhooks->razorpay($raw, $sign, "evt_demo$i");
            }
        }
        $placed[] = $order['public_id'];
    }
    // GA4 normally misses some orders (ad blockers, closed tabs): drop about 9% here on purpose.
    $app->db->run('INSERT INTO ga4_purchases (transaction_id, value)
        SELECT public_id, total FROM orders WHERE confirmed_at IS NOT NULL AND MOD(id, 11) <> 0');
    echo count($placed) . " demo orders placed. GA4 sample deliberately incomplete.\n";
}
