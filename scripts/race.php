<?php

/**
 * 60 shoppers try to buy the last 5 bags at the same moment, twice:
 * once with the usual "read stock, check, write" code, once with DropSafe.
 *
 * @var string $root
 */

declare(strict_types=1);

use DropSafe\App;

$shoppers = 60;
$units = 5;
$setup = new App($root);
$setup->db->run("DELETE FROM products WHERE slug = 'race-test'");
$setup->db->run("INSERT INTO products (slug,name,category,tagline,description,specs,weight_g,sort)
    VALUES ('race-test','Race test','Test','-','-','{}',1,99)");
$product = (int) $setup->db->pdo->lastInsertId();
$setup->db->run('CREATE TABLE IF NOT EXISTS naive_stock (id INT PRIMARY KEY, stock INT NOT NULL)');
$setup->db->run('REPLACE INTO naive_stock VALUES (1, ?)', [$units]);
$setup->db->run(
    "INSERT INTO variants (product_id,sku,colour,hex,image,price,stock) VALUES (?,'RACE','-','#000000','-',99900,?)",
    [$product, $units]
);
$variant = (int) $setup->db->pdo->lastInsertId();
$firstOrder = (int) $setup->db->value('SELECT COALESCE(MAX(id), 0) FROM orders');
unset($setup); // never share one database connection between processes

$stampede = static function (callable $buy) use ($shoppers, $root): int {
    $start = microtime(true) + 1.5;
    $children = [];
    for ($i = 0; $i < $shoppers; $i++) {
        $pid = pcntl_fork();
        if ($pid === 0) {
            $app = new App($root);
            usleep((int) max(0, ($start - microtime(true)) * 1e6));
            exit($buy($app, $i) ? 1 : 0);
        }
        $children[] = $pid;
    }
    $sold = 0;
    foreach ($children as $pid) {
        pcntl_waitpid($pid, $status);
        $sold += pcntl_wexitstatus($status);
    }

    return $sold;
};

$naive = $stampede(static function (App $app): bool {
    $stock = (int) $app->db->value('SELECT stock FROM naive_stock WHERE id = 1');
    if ($stock < 1) {
        return false;
    }
    usleep(5000); // the time a real checkout spends on validation
    $app->db->run('UPDATE naive_stock SET stock = ? WHERE id = 1', [$stock - 1]);

    return true;
});

$safe = $stampede(static function (App $app, int $i) use ($variant): bool {
    try {
        $app->orders->place([$variant => 1], [
            'name' => 'Race', 'email' => "race$i@example.com", 'phone' => '9' . sprintf('%09d', $i),
            'address' => "12, Test Road, Block $i, Hyderabad", 'pincode' => '500081',
        ], 'cod', null);

        return true;
    } catch (\DropSafe\Service\OutOfStock) {
        return false;
    }
});

$app = new App($root);
$row = $app->db->one('SELECT stock, reserved FROM variants WHERE id = ?', [$variant]);
printf("%d shoppers, %d bags\n", $shoppers, $units);
printf("  Usual code: %2d orders accepted, oversold by %d\n", $naive, max(0, $naive - $units));
printf("  DropSafe:   %2d orders accepted, oversold by %d (stock %d, reserved %d)\n", $safe, max(0, $safe - $units), ...array_values($row));
// Clean up, so the demo never pollutes real reports.
$app->db->pdo->exec('DROP TABLE naive_stock');
$app->db->run("DELETE FROM outbox WHERE JSON_VALUE(payload, '$.order_id') > ?", [$firstOrder]);
$app->db->run('DELETE FROM order_items WHERE variant_id = ?', [$variant]);
$app->db->run('DELETE FROM stock_ledger WHERE variant_id = ?', [$variant]);
$app->db->run('DELETE o FROM orders o LEFT JOIN order_items i ON i.order_id = o.id WHERE o.id > ? AND i.order_id IS NULL', [$firstOrder]);
$app->db->run('DELETE FROM variants WHERE id = ?', [$variant]);
$app->db->run('DELETE FROM products WHERE id = ?', [$product]);
