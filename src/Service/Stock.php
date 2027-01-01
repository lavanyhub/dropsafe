<?php

declare(strict_types=1);

namespace DropSafe\Service;

use DropSafe\Core\Database;

/**
 * stock    = units physically owned
 * reserved = units promised to an order that is not finished yet
 * A unit can be sold only while stock - reserved >= 1, checked and claimed in ONE statement.
 */
final class Stock
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @param array<int,int> $items variant id => qty. Must run inside a transaction. */
    public function reserve(array $items, int $orderId): void
    {
        ksort($items); // every transaction locks rows in the same order, which prevents most deadlocks
        foreach ($items as $variantId => $qty) {
            $claimed = $this->db->run(
                'UPDATE variants SET reserved = reserved + ? WHERE id = ? AND stock - reserved >= ?',
                [$qty, $variantId, $qty]
            )->rowCount();
            if ($claimed !== 1) {
                throw new OutOfStock($variantId);
            }
            $this->log($variantId, $orderId, 'reserve', $qty);
        }
    }

    /** @param array<int,int> $items */
    public function release(array $items, int $orderId): void
    {
        ksort($items);
        foreach ($items as $variantId => $qty) {
            $this->db->run('UPDATE variants SET reserved = reserved - ? WHERE id = ?', [$qty, $variantId]);
            $this->log($variantId, $orderId, 'release', $qty);
        }
    }

    /** Parcel handed to the courier: the unit leaves both counters.
     *  @param array<int,int> $items */
    public function commit(array $items, int $orderId): void
    {
        ksort($items);
        foreach ($items as $variantId => $qty) {
            $this->db->run(
                'UPDATE variants SET reserved = reserved - ?, stock = stock - ? WHERE id = ?',
                [$qty, $qty, $variantId]
            );
            $this->log($variantId, $orderId, 'commit', $qty);
        }
    }

    /** @param array<int,int> $items */
    public function restock(array $items, int $orderId): void
    {
        ksort($items);
        foreach ($items as $variantId => $qty) {
            $this->db->run('UPDATE variants SET stock = stock + ? WHERE id = ?', [$qty, $variantId]);
            $this->log($variantId, $orderId, 'restock', $qty);
        }
    }

    /** Recount by hand in the admin. Refused if it would break a promise already made to a customer. */
    public function setOwned(int $variantId, int $units): bool
    {
        $before = (int) $this->db->value('SELECT stock FROM variants WHERE id = ?', [$variantId]);
        $changed = $this->db->run(
            'UPDATE variants SET stock = ? WHERE id = ? AND reserved <= ?',
            [$units, $variantId, $units]
        )->rowCount();
        if ($changed === 1) {
            $this->db->run(
                "INSERT INTO stock_ledger (variant_id, action, qty) VALUES (?, 'adjust', ?)",
                [$variantId, $units - $before]
            );
        }

        return $changed === 1 || $before === $units;
    }

    private function log(int $variantId, int $orderId, string $action, int $qty): void
    {
        $this->db->run(
            'INSERT INTO stock_ledger (variant_id, order_id, action, qty) VALUES (?, ?, ?, ?)',
            [$variantId, $orderId, $action, $qty]
        );
    }
}
