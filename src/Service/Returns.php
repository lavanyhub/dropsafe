<?php

declare(strict_types=1);

namespace DropSafe\Service;

use DropSafe\Core\Database;
use DropSafe\Integration\Courier;

/**
 * Returns after delivery: requested > pickup booked > on the way > arrived > refunded.
 * Money moves only after a person has looked at the bag.
 */
final class Returns
{
    public const WINDOW_DAYS = 7;
    public const REASONS = [
        'size' => 'Wrong size for me', 'changed_mind' => 'Changed my mind', 'not_as_shown' => 'Not like the pictures',
        'damaged' => 'Arrived damaged', 'wrong_item' => 'You sent the wrong item',
    ];
    /** Our mistake, so the customer gets the shipping fee back too. */
    private const OUR_FAULT = ['not_as_shown', 'damaged', 'wrong_item'];

    public function __construct(private readonly Database $db, private readonly Orders $orders, private readonly Stock $stock)
    {
    }

    /** What is left to return. Units in an open or finished return do not count twice.
     *  @return array<int,int> variant id => units */
    public function returnable(int $orderId): array
    {
        $order = $this->orders->byId($orderId);
        $late = $order['delivered_at'] === null
            || strtotime($order['delivered_at'] . ' UTC') < time() - self::WINDOW_DAYS * 86400;
        if ($order['status'] !== 'delivered' || $order['channel'] !== 'site' || $late) {
            return [];
        }
        $taken = array_column($this->db->all(
            "SELECT i.variant_id, SUM(i.qty) qty FROM return_items i JOIN returns r ON r.id = i.return_id
             WHERE r.order_id = ? AND r.status <> 'rejected' GROUP BY i.variant_id",
            [$orderId]
        ), 'qty', 'variant_id');
        $left = [];
        foreach ($this->orders->items($orderId) as $variant => $qty) {
            $left[$variant] = $qty - (int) ($taken[$variant] ?? 0);
        }

        return array_filter($left, static fn (int $n): bool => $n > 0);
    }

    /** @param array<int,int> $items variant id => units */
    public function request(int $orderId, array $items, string $reason, string $note, string $upi): int
    {
        $items = array_filter($items, static fn (int $n): bool => $n > 0);
        if ($items === [] || !isset(self::REASONS[$reason])) {
            throw new CheckoutError('Please pick what you want to return and why.');
        }

        return $this->db->transaction(function () use ($orderId, $items, $reason, $note, $upi): int {
            $order = $this->db->one('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$orderId]);
            $left = $this->returnable($orderId);
            foreach ($items as $variant => $qty) {
                if ($qty > ($left[$variant] ?? 0)) {
                    throw new CheckoutError('That item can no longer be returned.');
                }
            }
            $cash = $order['gateway_payment_id'] === null;
            if ($cash && preg_match('/^[a-zA-Z0-9._-]{2,60}@[a-zA-Z]{2,20}$/', $upi) !== 1) {
                throw new CheckoutError('You paid in cash, so please add a UPI ID for the refund, such as name@bank.');
            }
            $this->db->run(
                'INSERT INTO returns (order_id, reason, note, amount, upi) VALUES (?, ?, ?, ?, ?)',
                [$orderId, $reason, mb_substr($note, 0, 300), $this->worth($order, $items, $reason), $cash ? $upi : null]
            );
            $id = (int) $this->db->pdo->lastInsertId();
            foreach ($items as $variant => $qty) {
                $this->db->run('INSERT INTO return_items (return_id, variant_id, qty) VALUES (?, ?, ?)', [$id, $variant, $qty]);
            }
            $this->orders->event($orderId, 'return', 'Return asked for');
            $this->orders->message($orderId, 'return_received', (string) $id);

            return $id;
        });
    }

    /**
     * The customer's share of what they really paid. Discounts are split by price, and the last unit takes the
     * rounding, so all the parts always add up to the whole.
     *
     * @param array<string,mixed> $order
     * @param array<int,int> $items
     */
    public function worth(array $order, array $items, string $reason): int
    {
        $price = $all = $unitsBack = $units = 0;
        $before = $this->db->one(
            "SELECT COALESCE(SUM(amount), 0) amount, COALESCE(SUM(IF(status = 'refunded', 0, amount)), 0) promised, (SELECT COALESCE(SUM(i.qty), 0) FROM return_items i JOIN returns x
               ON x.id = i.return_id WHERE x.order_id = ? AND x.status <> 'rejected') units
             FROM returns WHERE order_id = ? AND status <> 'rejected'",
            [$order['id'], $order['id']]
        );
        $unitsBefore = (int) $before['units'];
        foreach ($this->orders->lines((int) $order['id']) as $line) {
            $back = $items[(int) $line['variant_id']] ?? 0;
            $price += $back * $line['unit_price'];
            $all += $line['qty'] * $line['unit_price'];
            $unitsBack += $back;
            $units += $line['qty'];
        }
        $goods = (int) $order['total'] - (int) $order['shipping'];
        $last = $unitsBack + $unitsBefore === $units;
        $fee = $last && in_array($reason, self::OUR_FAULT, true) ? (int) $order['shipping'] : 0;
        $share = $last ? $goods - (int) $before['amount'] : intdiv($goods * $price, max(1, $all));
        $left = $goods + $fee - (int) $order['refunded'] - (int) $before['promised'];

        return max(0, min($share + $fee, $left));
    }

    /** Staff say yes: the courier goes to the customer's door. */
    public function approve(int $id, Courier $courier): bool
    {
        $return = $this->byId($id);
        if ($return === null || $return['status'] !== 'requested' || !$this->db->value('SELECT GET_LOCK(?, 0)', ["return:$id"])) {
            return false;
        }
        try {
            $order = $this->orders->byId((int) $return['order_id']);
            $lines = $this->lines($id);
            $weight = array_sum(array_map(static fn (array $l): int => $l['weight_g'] * $l['qty'], $lines));
            $parcel = $courier->bookReturn($order, $lines, $weight, $id);
            $this->db->run(
                "UPDATE returns SET status = 'pickup_booked', awb = ?, courier = ? WHERE id = ? AND status = 'requested'",
                [$parcel['awb'], $parcel['courier'], $id]
            );
            $this->orders->event((int) $order['id'], 'return', 'Pickup booked');
            $this->orders->message((int) $order['id'], 'return_pickup', (string) $id);

            return true;
        } finally {
            $this->db->value('SELECT RELEASE_LOCK(?)', ["return:$id"]);
        }
    }

    public function reject(int $id): bool
    {
        $done = $this->db->run(
            "UPDATE returns SET status = 'rejected', upi = NULL, closed_at = UTC_TIMESTAMP() WHERE id = ? AND status IN ('requested', 'arrived')",
            [$id]
        )->rowCount() === 1;
        if ($done) {
            $order = (int) $this->byId($id)['order_id'];
            $this->orders->event($order, 'return', 'Return not accepted');
            $this->orders->message($order, 'return_rejected', (string) $id);
        }

        return $done;
    }

    /** News about a return parcel. It never moves backwards, and arriving is not the same as being accepted. */
    public function courierUpdate(string $awb, string $state): string
    {
        $next = match ($state) {
            'in_transit', 'out_for_delivery' => 'on_the_way',
            'delivered' => 'arrived',
            default => null,
        };
        if ($next === null) {
            return 'ignored';
        }
        $from = $next === 'arrived' ? "('pickup_booked', 'on_the_way')" : "('pickup_booked')";
        $moved = $this->db->run("UPDATE returns SET status = ? WHERE awb = ? AND status IN $from", [$next, $awb])->rowCount();

        return $moved === 1 ? $next : 'ignored';
    }

    /**
     * The bag is on the table. Good units go back on sale, damaged ones do not, and the money goes back once.
     *
     * @param array<int,int> $good variant id => units that can be sold again
     */
    public function settle(int $id, array $good, string $reference = ''): bool
    {
        return $this->db->transaction(function () use ($id, $good, $reference): bool {
            $return = $this->db->one('SELECT * FROM returns WHERE id = ?', [$id]);
            if ($return === null) {
                return false;
            }
            $orderId = (int) $return['order_id'];
            $order = $this->db->one('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$orderId]);
            $claimed = $this->db->run(
                "UPDATE returns SET status = 'refunded', closed_at = UTC_TIMESTAMP(), paid_reference = ?
                 WHERE id = ? AND status IN ('pickup_booked', 'on_the_way', 'arrived')",
                [mb_substr($reference, 0, 60), $id]
            )->rowCount();
            if ($claimed !== 1) {
                return false;
            }
            $cash = $order['gateway_payment_id'] === null;
            if ($cash && $reference === '') {
                throw new CheckoutError('Send the UPI refund first, then add its reference number here.');
            }
            $shelf = [];
            foreach ($this->lines($id) as $line) {
                $ok = max(0, min((int) $line['qty'], $good[(int) $line['variant_id']] ?? 0));
                $this->db->run(
                    'UPDATE return_items SET resellable = ? WHERE return_id = ? AND variant_id = ?',
                    [$ok, $id, $line['variant_id']]
                );
                if ($ok > 0) {
                    $shelf[(int) $line['variant_id']] = $ok;
                }
            }
            $this->stock->restock($shelf, $orderId);
            // Never more than what is left, even if part of the money went back earlier.
            $amount = min((int) $return['amount'], (int) $order['total'] - (int) $order['refunded']);
            if ($cash) {
                $this->db->run('UPDATE orders SET refunded = refunded + ? WHERE id = ?', [$amount, $orderId]);
                $this->db->run('UPDATE returns SET upi = NULL WHERE id = ?', [$id]); // it has done its job
                $this->orders->message($orderId, 'refund_sent', "-return$id", ['amount' => $amount]);
            } else {
                $this->orders->giveBack($order, $amount, "return $id");
            }
            $open = (int) $this->db->value(
                "SELECT (SELECT SUM(qty) FROM order_items WHERE order_id = ?) - COALESCE((SELECT SUM(i.qty) FROM return_items i
                 JOIN returns r ON r.id = i.return_id WHERE r.order_id = ? AND r.status = 'refunded'), 0)",
                [$orderId, $orderId]
            );
            if ($open === 0) {
                $this->db->run("UPDATE orders SET status = 'returned' WHERE id = ?", [$orderId]);
            }
            $this->orders->event($orderId, 'return', 'Return checked and refunded');

            return true;
        });
    }

    /** @return array<string,mixed>|null */
    public function byId(int $id): ?array
    {
        return $this->db->one('SELECT * FROM returns WHERE id = ?', [$id]);
    }

    /** @return list<array<string,mixed>> */
    public function lines(int $id): array
    {
        return $this->db->all(
            'SELECT i.variant_id, i.qty, i.resellable, v.sku, v.colour, p.name, p.weight_g, o.unit_price FROM return_items i
             JOIN returns r ON r.id = i.return_id JOIN order_items o ON o.order_id = r.order_id AND o.variant_id = i.variant_id
             JOIN variants v ON v.id = i.variant_id JOIN products p ON p.id = v.product_id WHERE i.return_id = ?',
            [$id]
        );
    }

    /** @return list<array<string,mixed>> each with its lines */
    public function forOrder(int $orderId): array
    {
        return array_map(
            fn (array $r): array => $r + ['lines' => $this->lines((int) $r['id'])],
            $this->db->all('SELECT * FROM returns WHERE order_id = ? ORDER BY id DESC', [$orderId])
        );
    }

    /** @return list<array<string,mixed>> */
    public function queue(): array
    {
        return array_map(
            fn (array $r): array => $r + ['lines' => $this->lines((int) $r['id'])],
            $this->db->all("SELECT r.*, o.public_id, o.name, o.payment_method, o.gateway_payment_id FROM returns r JOIN orders o ON o.id = r.order_id
                ORDER BY FIELD(r.status, 'requested', 'arrived', 'on_the_way', 'pickup_booked', 'refunded', 'rejected'), r.id DESC LIMIT 100")
        );
    }
}
