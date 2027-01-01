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
        [['cobalt', 'Cobalt', '#2340D9', 2499, 18], ['moss', 'Moss', '#4A5A3A', 2499, 0], ['marigold', 'Marigold', '#F0A01C', 2499, 14]]],
    ['loop-6', 'Loop 6 Sling', 'Slings', 'phone, power bank, passport',
        'A 6 litre sling that sits flat on your back and swings to the front at security. Two zips, no maze of pockets.',
        ['Capacity' => '6 L', 'Fits laptop' => 'Tablet, 11 inch', 'Size' => '33 × 10 × 22 cm', 'Weight' => '340 g'], 340,
        [['graphite', 'Graphite', '#363A44', 1499, 30], ['cobalt', 'Cobalt', '#2340D9', 1499, 12], ['rani', 'Rani pink', '#C4215F', 1499, 16]]],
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

$app->db->run("INSERT IGNORE INTO redirects (from_path, to_path) VALUES ('/shop.php', '/'), ('/backpacks', '/p/ridge-24')");

if (in_array('--demo', $argv, true)) {
    // Sample shoppers pushed through the real order code, then moved back in time, so the control room has a history.
    mt_srand(7);
    $app->db->run('UPDATE variants SET stock = stock + 45 WHERE stock > 10');
    $ids = array_column($app->db->all('SELECT id FROM variants WHERE stock > 10'), 'id');
    $sources = [['instagram', 'paid'], ['instagram', 'paid'], ['google', 'cpc'], ['google', 'organic'], ['whatsapp', 'crm'], [null, null]];
    $names = ['Asha Rao', 'Imran Khan', 'Neha Gupta', 'Karthik Reddy', 'Meera Nair', 'Dev Patel', 'Sana Shaikh', 'Arjun Das'];
    $pins = ['500081', '560038', '110016', '400053', '600042', '700091', '781001', '302015'];
    $cities = ['Hyderabad', 'Bengaluru', 'New Delhi', 'Mumbai', 'Chennai', 'Kolkata', 'Guwahati', 'Jaipur'];
    $words = [ // by product, so nobody reviews a laptop sleeve on a sling
        'ridge-24' => [5 => 'The zip really does open all the way. My 15.6 inch laptop fits with the charger.', 4 => 'Good bag, survived a wet week on the metro. I wish it came with a chest strap.', 3 => 'Nice fabric but the side pocket is tight for my big bottle.'],
        'haul-38' => [5 => 'Three days in Coorg out of one bag, and it went in the overhead bin.', 4 => 'Carries well on the shoulder. Heavy once it is full, obviously.', 3 => 'Good bag, but I want a laptop sleeve in it.'],
        'loop-6' => [5 => 'Phone, passport, power bank, and I forget I am wearing it.', 4 => 'Kept everything dry on the bike. The strap took a day to soften.', 3 => 'Too small for my water bottle.'],
        'nest-tech' => [5 => 'I stopped buying new cables because I can finally find the old ones.', 4 => 'Opens flat on the train table. Could use one more loop.', 3 => 'My big laptop brick is a tight fit.'],
    ];
    $total = 1400;
    $placed = 0;
    $returns = 0;
    for ($i = 0; $i < $total; $i++) {
        $visitor = substr(md5("v$i"), 0, 16);
        $ago = (int) round((1 - ($i / $total) ** 0.62) * 29 * 1440) + mt_rand(0, 300); // more orders in recent days
        $arm = $app->experiment->expose('pdp_delivery_promise', $visitor);
        $roll = mt_rand(1, 1000);
        $buys = $arm === 'B' ? 175 : 120;
        if ($roll > $buys * 2) {
            continue; // looked, did not open the checkout
        }
        $checkout = $app->experiment->expose('checkout_prepaid_saving', $visitor);
        if ($roll > $buys) {
            continue; // opened the checkout, did not order
        }
        $pin = $pins[mt_rand(0, 7)];
        $cod = $pin !== '781001' && mt_rand(1, 100) <= ($checkout === 'B' ? 36 : 46); // no COD couriers there
        [$source, $medium] = $sources[array_rand($sources)];
        try {
            $order = $app->orders->place(
                [(int) $ids[min(count($ids) - 1, (int) abs(mt_rand(-5, 6)))] => mt_rand(1, 12) === 1 ? 2 : 1],
                ['name' => $names[mt_rand(0, 7)], 'email' => "shopper$i@example.com", 'phone' => '9' . sprintf('%09d', $i * 7919),
                    'address' => mt_rand(1, 100) <= 15 ? 'near bus stand' : mt_rand(1, 400) . ', Lake View Road, Ward ' . mt_rand(1, 60),
                    'city' => $cities[array_search($pin, $pins, true)], 'state' => \DropSafe\Service\India::stateFor($pin), 'pincode' => $pin],
                $cod ? 'cod' : 'prepaid',
                !$cod && mt_rand(0, 1) ? 'PREPAID5' : null,
                ['utm_source' => $source, 'utm_medium' => $medium, 'utm_campaign' => $source ? 'new_year_drop' : null,
                    'visitor' => $visitor, 'consent' => (int) (mt_rand(1, 100) <= 70), 'marketing_ok' => (int) (mt_rand(1, 100) <= 40)]
            );
        } catch (\DropSafe\Service\OutOfStock) {
            continue;
        }
        $id = (int) $order['id'];
        if (!$cod && mt_rand(1, 100) <= 86) {
            $raw = json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => [
                'id' => "pay_demo$i", 'order_id' => $order['gateway_order_id'], 'amount' => (int) $order['total']]]]]);
            $sign = hash_hmac('sha256', $raw, $app->config->get('RAZORPAY_WEBHOOK_SECRET'));
            for ($r = mt_rand(1, 10) > 8 ? 2 : 1; $r > 0; $r--) {
                $app->webhooks->razorpay($raw, $sign, "evt_demo$i");
            }
        } elseif ($order['status'] === 'cod_verify' && $ago > 1500) {
            mt_rand(1, 3) > 1 ? $app->orders->confirmCod($order['public_id']) : $app->orders->cancel($id);
        }
        if ($ago > 2600 && $app->orders->dispatch($id, $app->courier)) {
            $awb = (string) $app->db->value('SELECT awb FROM shipments WHERE order_id = ?', [$id]);
            if ($ago > 8000) {
                $bad = $cod && mt_rand(1, 100) <= ($order['rto_score'] >= 40 ? 55 : 14);
                $app->orders->courierUpdate($awb, $bad ? 'rto' : 'delivered');
                if (!$bad && $returns < 5 && mt_rand(1, 14) === 1) { // a few people change their mind
                    $ask = $app->returns->request($id, $app->orders->items($id), ['size', 'changed_mind', 'damaged'][$returns % 3], '', $cod ? 'sample@upi' : '');
                    if ($returns > 0) {
                        $app->returns->approve($ask, $app->courier);
                    }
                    if ($returns > 2) {
                        $app->returns->settle($ask, $app->orders->items($id), $cod ? 'UPI-SAMPLE' : '');
                    } elseif ($returns > 1) {
                        $app->returns->courierUpdate((string) $app->returns->byId($ask)['awb'], 'delivered');
                    }
                    $returns++;
                }
                if (!$bad && mt_rand(1, 7) === 1) {
                    $stars = [5, 5, 4, 4, 3][mt_rand(0, 4)];
                    $slug = (string) $app->db->value('SELECT p.slug FROM order_items i JOIN variants v ON v.id = i.variant_id JOIN products p ON p.id = v.product_id WHERE i.order_id = ? LIMIT 1', [$id]);
                    $body = $words[$slug][$stars] ?? null;
                    unset($words[$slug][$stars]); // everyone writes their own words
                }
                if (!$bad && isset($body, $stars)) {
                    $app->db->run('INSERT INTO reviews (product_id, order_id, rating, body, name, status)
                        SELECT v.product_id, i.order_id, ?, ?, ?, ? FROM order_items i JOIN variants v ON v.id = i.variant_id WHERE i.order_id = ?',
                        [$stars, $body, strtok($order['name'], ' '), $stars === 3 && $slug === 'loop-6' ? 'pending' : 'approved', $id]);
                    unset($body);
                }
            } elseif (mt_rand(1, 6) === 1) {
                $app->orders->courierUpdate($awb, 'ndr');
            } elseif ($ago > 3600) {
                $app->orders->courierUpdate($awb, $ago > 6200 ? 'out_for_delivery' : 'in_transit');
            }
        }
        $app->db->run('UPDATE orders SET created_at = created_at - INTERVAL ? MINUTE, confirmed_at = confirmed_at - INTERVAL ? MINUTE,
            reserved_until = reserved_until - INTERVAL ? MINUTE, delivered_at = delivered_at - INTERVAL ? MINUTE WHERE id = ?', [$ago, $ago, $ago, max(0, $ago - 5760), $id]);
        $placed++;
    }
    $app->orders->expireHolds();
    $app->db->run('DELETE FROM funnel_daily');
    $app->db->run("INSERT INTO funnel_daily (day, step, hits) SELECT DATE(confirmed_at), 'order', COUNT(*) FROM orders WHERE confirmed_at IS NOT NULL GROUP BY 1");
    foreach (['checkout' => 2.1, 'add' => 4.6, 'view' => 38] as $step => $times) {
        $app->db->run("INSERT INTO funnel_daily (day, step, hits) SELECT day, ?, ROUND(hits * ?) + MOD(DAY(day) * 7, 5) FROM funnel_daily WHERE step = 'order'", [$step, $times]);
    }
    // These shoppers do not exist, so their messages are never sent.
    $app->db->run('UPDATE outbox SET sent_at = UTC_TIMESTAMP(), attempts = 1');
    // GA4 normally misses some orders (ad blockers, closed tabs): about 9% are left out here on purpose.
    $app->db->run('INSERT INTO ga4_purchases (transaction_id, value)
        SELECT public_id, total FROM orders WHERE confirmed_at IS NOT NULL AND MOD(id, 11) <> 0');
    $app->agent->run();
    echo "$placed sample orders placed over 30 days. The GA4 sample is incomplete on purpose.\n";
}
