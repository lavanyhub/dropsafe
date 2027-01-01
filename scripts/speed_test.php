<?php

/** Times the dashboard's questions on 1,067,371 real sales rows (UCI Online Retail II), before and after tuning.
 *  php scripts/speed_test.php <retail.csv> <empty database DSN>     writes resources/speed.json */

declare(strict_types=1);

[, $csv, $dsn] = $argv;
$db = new PDO($dsn, getenv('DB_USER') ?: 'app', getenv('DB_PASS') ?: 'app', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_LOCAL_INFILE => true]);
$db->exec('DROP TABLE IF EXISTS sales_daily, sales');
$db->exec('CREATE TABLE sales (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, invoice VARCHAR(8) NOT NULL, sku VARCHAR(14) NOT NULL, qty INT NOT NULL,
    at DATETIME NOT NULL, price DECIMAL(10,3) NOT NULL, customer INT UNSIGNED NULL, country VARCHAR(24) NOT NULL) ENGINE=InnoDB');
$in = fopen($csv, 'r');
fgetcsv($in, null, ',', '"', '');
$start = microtime(true);
$db->beginTransaction();
for ($rows = []; ; ) {
    $row = fgetcsv($in, null, ',', '"', '');
    if ($row !== false) {
        $rows[] = '(' . implode(',', array_map(static fn (string $v): string => $v === '' ? 'NULL' : $db->quote($v), $row)) . ')';
    }
    if ($rows !== [] && ($row === false || count($rows) === 2000)) {
        $db->exec('INSERT INTO sales (invoice, sku, qty, at, price, customer, country) VALUES ' . implode(',', $rows));
        $rows = [];
    }
    if ($row === false) {
        break;
    }
}
$db->commit();
$loaded = microtime(true) - $start;
$db->query('ANALYZE TABLE sales')->fetchAll();
$ask = [
    'Sales per day for one month' => ["SELECT DATE(at) d, ROUND(SUM(qty * price), 2) v FROM sales WHERE at >= '2011-11-01' AND at < '2011-12-01' GROUP BY d ORDER BY d", null],
    'Ten best sellers of a week' => ["SELECT sku, SUM(qty) n FROM sales WHERE at >= '2011-11-14' AND at < '2011-11-21' GROUP BY sku ORDER BY n DESC, sku LIMIT 10", null],
    'Everything one customer bought' => ["SELECT invoice, sku, qty, price FROM sales WHERE customer = 17850 ORDER BY at, id", null],
    'Two years of daily sales' => ['SELECT DATE(at) d, ROUND(SUM(qty * price), 2) v FROM sales GROUP BY d ORDER BY d', 'SELECT d, v FROM sales_daily ORDER BY d'],
];
$time = static function (string $sql) use ($db): array {
    $runs = [];
    for ($i = 0; $i < 12; $i++) {
        $t = microtime(true);
        $rows = $db->query($sql)->fetchAll(PDO::FETCH_NUM);
        $runs[] = (microtime(true) - $t) * 1000;
    }
    $runs = array_slice($runs, 1); // the first run only warms the cache
    sort($runs);

    return [round($runs[5], 2), md5(json_encode($rows)), count($rows)];
};
$looked = static fn (string $sql): int => (int) array_sum(array_column($db->query("EXPLAIN $sql")->fetchAll(PDO::FETCH_ASSOC), 'rows'));
$before = [];
foreach ($ask as $name => [$sql]) {
    $before[$name] = [...$time($sql), $looked($sql)];
}
$start = microtime(true);
$db->exec('ALTER TABLE sales ADD KEY at_cover (at, sku, qty, price), ADD KEY customer_at (customer, at)');
$db->exec('CREATE TABLE sales_daily (d DATE PRIMARY KEY, v DECIMAL(14,2) NOT NULL) AS SELECT DATE(at) d, ROUND(SUM(qty * price), 2) v FROM sales GROUP BY d');
$db->query('ANALYZE TABLE sales')->fetchAll();
$tuning = microtime(true) - $start;
$out = ['rows' => (int) $db->query('SELECT COUNT(*) FROM sales')->fetchColumn(), 'server' => 'MariaDB ' . preg_replace('/-.*/', '', str_replace('5.5.5-', '', $db->getAttribute(PDO::ATTR_SERVER_VERSION))),
    'load_seconds' => round($loaded, 1), 'tuning_seconds' => round($tuning, 1), 'when' => gmdate('Y-m-d'), 'questions' => []];
foreach ($ask as $name => [$sql, $faster]) {
    $now = [...$time($faster ?? $sql), $looked($faster ?? $sql)];
    if ($now[1] !== $before[$name][1]) {
        exit("The answer changed for: $name\n");
    }
    $out['questions'][] = ['name' => $name, 'before' => $before[$name][0], 'after' => $now[0], 'read_before' => $before[$name][3], 'read_after' => $now[3], 'rows' => $now[2], 'how' => $faster ? 'A small daily summary table' : 'The right index'];
}
file_put_contents(dirname(__DIR__) . '/resources/speed.json', json_encode($out, JSON_PRETTY_PRINT) . "\n");
print_r($out);
