<?php

declare(strict_types=1);

namespace DropSafe\Service;

use DropSafe\Core\Database;
use DropSafe\Integration\Marketplace;

/** One pool of stock for the site and every marketplace. Orders come in first, then the new stock count goes out. */
final class MarketSync
{
    /** Units kept back from marketplaces, because their stock count can be a few minutes old. */
    private const BUFFER = 2;

    public function __construct(private readonly Database $db, private readonly Orders $orders)
    {
    }

    /** @return array<string,int> */
    public function run(Marketplace $market): array
    {
        $name = $market->name();
        $started = gmdate('Y-m-d\TH:i:s\Z', time() - 180); // overlap a little: a repeated order is harmless
        $since = (string) ($this->db->value('SELECT value FROM sync_state WHERE name = ?', ["{$name}_since"])
            ?: gmdate('Y-m-d\TH:i:s\Z', time() - 86400));
        $open = array_column($this->db->all(
            "SELECT external_id FROM orders WHERE channel = ? AND status = 'confirmed' ORDER BY id DESC LIMIT 200",
            [$name]
        ), 'external_id');
        $count = ['imported' => 0, 'known' => 0, 'unknown_sku' => 0, 'oversold' => 0, 'cancelled' => 0, 'shipped' => 0, 'stock_sent' => 0];
        foreach ($market->orders($since, $open) as $order) {
            if ($order['state'] === 'cancelled') {
                $id = $this->db->value('SELECT id FROM orders WHERE external_id = ?', [$order['id']]);
                $count['cancelled'] += (int) ($id && $this->orders->cancel((int) $id));
            } elseif ($order['state'] === 'shipped') {
                $count['shipped'] += (int) $this->orders->marketplaceShipped($order['id']);
            } elseif ($order['state'] === 'open') {
                try {
                    $count[$this->orders->importMarketplace($order['id'], $order['items'], $order['total'], $name)]++;
                } catch (OutOfStock) {
                    $count['oversold']++;
                }
            }
        }
        $changed = [];
        foreach ($this->db->all('SELECT sku, stock - reserved AS free FROM variants') as $variant) {
            $units = max(0, (int) $variant['free'] - self::BUFFER);
            $last = $this->db->value('SELECT value FROM sync_state WHERE name = ?', [self::key($name, (string) $variant['sku'])]);
            if ((string) $units !== (string) $last) {
                $changed[(string) $variant['sku']] = $units;
            }
        }
        foreach (array_intersect($changed === [] ? [] : $market->setStock($changed), array_keys($changed)) as $sku) {
            $this->db->run('REPLACE INTO sync_state VALUES (?, ?)', [self::key($name, $sku), $changed[$sku]]);
            $count['stock_sent']++;
        }
        $this->db->run('REPLACE INTO sync_state VALUES (?, ?)', ["{$name}_since", $started]);

        return $count;
    }

    private static function key(string $market, string $sku): string
    {
        return substr($market, 0, 3) . ':' . hash('xxh64', $sku);
    }
}
