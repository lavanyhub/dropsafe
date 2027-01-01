<?php

declare(strict_types=1);

namespace DropSafe\Service;

use DropSafe\Core\Database;
use DropSafe\Integration\AmazonSeller;

/** One pool of stock for the site and Amazon. Orders come in first, then the new stock count goes out. */
final class AmazonSync
{
    /** Units kept back from Amazon, because its stock count can be a few minutes old. */
    private const BUFFER = 2;

    public function __construct(
        private readonly Database $db,
        private readonly Orders $orders,
        private readonly AmazonSeller $amazon,
    ) {
    }

    /** @return array<string,int> */
    public function run(): array
    {
        $started = gmdate('Y-m-d\TH:i:s\Z', time() - 180); // overlap a little: a repeated order is harmless
        $since = (string) ($this->db->value("SELECT value FROM sync_state WHERE name = 'amazon_since'")
            ?: gmdate('Y-m-d\TH:i:s\Z', time() - 86400));
        $count = ['imported' => 0, 'known' => 0, 'unknown_sku' => 0, 'oversold' => 0, 'cancelled' => 0, 'stock_sent' => 0];
        foreach ($this->amazon->orders($since) as $order) {
            if ($order['status'] === 'CANCELLED') {
                $id = $this->db->value('SELECT id FROM orders WHERE external_id = ?', [$order['id']]);
                $count['cancelled'] += (int) ($id && $this->orders->cancel((int) $id));
            } elseif (in_array($order['status'], ['UNSHIPPED', 'PARTIALLY_SHIPPED'], true)) {
                try {
                    $count[$this->orders->importMarketplace($order['id'], $order['items'], $order['total'])]++;
                } catch (OutOfStock) {
                    $count['oversold']++;
                }
            }
        }
        foreach ($this->db->all('SELECT sku, stock - reserved AS free FROM variants') as $variant) {
            $units = max(0, (int) $variant['free'] - self::BUFFER);
            $key = 'amz:' . $variant['sku'];
            if ((string) $units !== (string) $this->db->value('SELECT value FROM sync_state WHERE name = ?', [$key])) {
                $this->amazon->setStock((string) $variant['sku'], $units);
                $this->db->run('REPLACE INTO sync_state VALUES (?, ?)', [$key, $units]);
                $count['stock_sent']++;
            }
        }
        $this->db->run("REPLACE INTO sync_state VALUES ('amazon_since', ?)", [$started]);

        return $count;
    }
}
