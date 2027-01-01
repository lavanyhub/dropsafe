<?php

declare(strict_types=1);

namespace DropSafe\Service;

use DropSafe\Core\Database;
use DropSafe\Integration\PaymentGateway;

final class Orders
{
    public function __construct(
        private readonly Database $db,
        private readonly Stock $stock,
        private readonly Pricing $pricing,
        private readonly RtoRisk $risk,
        private readonly Outbox $outbox,
        private readonly PaymentGateway $gateway,
        private readonly int $holdMinutes = 15,
    ) {
    }

    /**
     * @param array<int,int> $items variant id => qty
     * @param array<string,string> $buyer validated name, email, phone, address, pincode
     * @param array<string,?string> $context utm_source, utm_medium, utm_campaign, visitor
     * @return array<string,mixed> the order row
     */
    public function place(array $items, array $buyer, string $method, ?string $code, array $context = []): array
    {
        if ($items === []) {
            throw new CheckoutError('Your cart is empty.');
        }
        $id = $this->db->transaction(function () use ($items, $buyer, $method, $code, $context): int {
            $marks = implode(',', array_fill(0, count($items), '?'));
            // Prices always come from the database; the browser never gets a say.
            $rows = $this->db->all("SELECT id, price FROM variants WHERE id IN ($marks)", array_keys($items));
            if (count($rows) !== count($items)) {
                throw new CheckoutError('An item in your cart is no longer available.');
            }
            $lines = array_map(
                static fn (array $r): array => ['price' => (int) $r['price'], 'qty' => $items[(int) $r['id']]],
                $rows
            );
            $coupon = $code !== null && $code !== '' ? $this->coupon($code) : null;
            $quote = $this->pricing->quote($lines, $coupon, $method);
            if ($quote['coupon_error'] !== null) {
                throw new CheckoutError($quote['coupon_error']);
            }
            $history = $this->db->one(
                "SELECT COALESCE(SUM(status = 'rto'), 0) rto, COALESCE(SUM(status = 'delivered'), 0) ok
                 FROM orders WHERE phone = ?",
                [$buyer['phone']]
            );
            $risk = $this->risk->score([
                'method' => $method, 'total' => $quote['total'], 'address' => $buyer['address'],
                'name' => $buyer['name'], 'past_rto' => (int) $history['rto'], 'past_delivered' => (int) $history['ok'],
            ]);
            $status = match (true) {
                $method === 'prepaid' => 'awaiting_payment',
                $risk['score'] >= RtoRisk::VERIFY_FROM => 'cod_verify',
                default => 'confirmed',
            };
            $hold = $method === 'prepaid' ? $this->holdMinutes : 24 * 60;
            $this->db->run(
                'INSERT INTO orders (public_id, status, payment_method, name, email, phone, address, pincode, subtotal,
                 discount, shipping, total, coupon_code, reserved_until, rto_score, rto_reasons, utm_source, utm_medium,
                 utm_campaign, visitor_id, confirmed_at)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?, IF(?, NULL, UTC_TIMESTAMP() + INTERVAL ? MINUTE), ?,?,?,?,?,?,
                 IF(?, UTC_TIMESTAMP(), NULL))',
                [
                    bin2hex(random_bytes(8)), $status, $method, $buyer['name'], $buyer['email'], $buyer['phone'],
                    $buyer['address'], $buyer['pincode'], $quote['subtotal'], $quote['discount'], $quote['shipping'],
                    $quote['total'], $coupon['code'] ?? null, (int) ($status === 'confirmed'), $hold, $risk['score'],
                    json_encode($risk['reasons']), $context['utm_source'] ?? null, $context['utm_medium'] ?? null,
                    $context['utm_campaign'] ?? null, $context['visitor'] ?? '', (int) ($status === 'confirmed'),
                ]
            );
            $orderId = (int) $this->db->pdo->lastInsertId();
            $this->stock->reserve($items, $orderId);
            foreach ($rows as $row) {
                $this->db->run(
                    'INSERT INTO order_items (order_id, variant_id, qty, unit_price) VALUES (?, ?, ?, ?)',
                    [$orderId, $row['id'], $items[(int) $row['id']], $row['price']]
                );
            }
            if ($coupon !== null) {
                $used = $this->db->run(
                    'UPDATE coupons SET used = used + 1 WHERE code = ? AND (usage_limit IS NULL OR used < usage_limit)',
                    [$coupon['code']]
                )->rowCount();
                if ($used !== 1) {
                    throw new CheckoutError('That code has been fully used.');
                }
            }
            if ($status === 'confirmed') {
                $this->announce($orderId);
            } elseif ($status === 'cod_verify') {
                $this->message($orderId, 'cod_verify');
            }

            return $orderId;
        });
        // The gateway call happens AFTER commit: never hold row locks while waiting on the network.
        $order = $this->byId($id);
        if ($method === 'prepaid') {
            try {
                $gatewayId = $this->gateway->createOrder((int) $order['total'], (string) $order['public_id']);
            } catch (\Throwable $e) {
                $this->close($id, 'cancelled');
                throw new CheckoutError('Payments are not responding. You have not been charged, please try again.');
            }
            $this->db->run('UPDATE orders SET gateway_order_id = ? WHERE id = ?', [$gatewayId, $id]);
            $order['gateway_order_id'] = $gatewayId;
        }

        return $order;
    }

    /**
     * Called by BOTH the browser callback and the webhook, in any order, any number of times.
     * The row lock plus the status check make every call after the first a no-op.
     */
    public function markPaid(string $gatewayOrderId, string $paymentId, int $amount): string
    {
        return $this->db->transaction(function () use ($gatewayOrderId, $paymentId, $amount): string {
            $order = $this->db->one('SELECT * FROM orders WHERE gateway_order_id = ? FOR UPDATE', [$gatewayOrderId]);
            if ($order === null) {
                return 'unknown_order';
            }
            $id = (int) $order['id'];
            if ($order['gateway_payment_id'] === $paymentId) {
                return 'already_done';
            }
            if ($order['gateway_payment_id'] !== null) {
                $this->refund($id, $paymentId, $amount, 'second payment for the same order');

                return 'duplicate_payment_refunded';
            }
            if ($amount !== (int) $order['total']) {
                return 'amount_mismatch';
            }
            $this->db->run('UPDATE orders SET gateway_payment_id = ? WHERE id = ?', [$paymentId, $id]);
            if ($order['status'] !== 'awaiting_payment') {
                // Money arrived after the hold expired. Try to win the stock back; otherwise give the money back.
                try {
                    $this->stock->reserve($this->items($id), $id);
                } catch (OutOfStock) {
                    $this->db->run("UPDATE orders SET status = 'refund_due' WHERE id = ?", [$id]);
                    $this->refund($id, $paymentId, $amount, 'paid after the hold expired and stock sold out');

                    return 'late_payment_refunded';
                }
            }
            $this->db->run(
                "UPDATE orders SET status = 'confirmed', confirmed_at = UTC_TIMESTAMP(), reserved_until = NULL
                 WHERE id = ?",
                [$id]
            );
            $this->announce($id);

            return 'confirmed';
        });
    }

    public function confirmCod(string $publicId): bool
    {
        return $this->db->transaction(function () use ($publicId): bool {
            $order = $this->db->one('SELECT id, status FROM orders WHERE public_id = ? FOR UPDATE', [$publicId]);
            if ($order === null || $order['status'] !== 'cod_verify') {
                return false;
            }
            $this->db->run(
                "UPDATE orders SET status = 'confirmed', confirmed_at = UTC_TIMESTAMP(), reserved_until = NULL
                 WHERE id = ?",
                [$order['id']]
            );
            $this->announce((int) $order['id']);

            return true;
        });
    }

    /** Run every minute by cron: puts abandoned stock back on the shelf. */
    public function expireHolds(): int
    {
        $ids = $this->db->all(
            "SELECT id FROM orders WHERE status IN ('awaiting_payment', 'cod_verify')
             AND reserved_until < UTC_TIMESTAMP() LIMIT 500"
        );

        return count(array_filter($ids, fn (array $r): bool => $this->close((int) $r['id'], 'expired')));
    }

    public function ship(int $id, string $awb, string $courier): bool
    {
        return $this->db->transaction(function () use ($id, $awb, $courier): bool {
            $order = $this->db->one('SELECT status FROM orders WHERE id = ? FOR UPDATE', [$id]);
            if (($order['status'] ?? '') !== 'confirmed') {
                return false;
            }
            $this->stock->commit($this->items($id), $id);
            $this->db->run("UPDATE orders SET status = 'shipped' WHERE id = ?", [$id]);
            $this->db->run('INSERT INTO shipments (order_id, awb, courier) VALUES (?, ?, ?)', [$id, $awb, $courier]);
            $this->message($id, 'shipped');

            return true;
        });
    }

    /** Courier status updates. The third failed attempt means the parcel is coming back. */
    public function courierUpdate(string $awb, string $state): string
    {
        return $this->db->transaction(function () use ($awb, $state): string {
            $row = $this->db->one('SELECT * FROM shipments WHERE awb = ? FOR UPDATE', [$awb]);
            if ($row === null || in_array($row['state'], ['delivered', 'rto'], true)) {
                return 'ignored';
            }
            $id = (int) $row['order_id'];
            $tries = (int) $row['ndr_attempts'] + (int) ($state === 'ndr');
            $final = $state === 'ndr' && $tries >= 3 ? 'rto' : $state;
            $this->db->run(
                'UPDATE shipments SET state = ?, ndr_attempts = ? WHERE order_id = ?',
                [$final, $tries, $id]
            );
            if ($final === 'ndr') {
                $this->message($id, 'delivery_missed', (string) $tries);
            } elseif ($final === 'delivered') {
                $this->db->run("UPDATE orders SET status = 'delivered' WHERE id = ?", [$id]);
                $this->message($id, 'review_request');
            } elseif ($final === 'rto') {
                $this->db->run("UPDATE orders SET status = 'rto' WHERE id = ?", [$id]);
                $this->stock->restock($this->items($id), $id);
            }

            return $final;
        });
    }

    public function requestRefund(int $id): bool
    {
        return $this->db->transaction(function () use ($id): bool {
            $order = $this->db->one('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$id]);
            if ($order === null || $order['status'] !== 'confirmed' || $order['gateway_payment_id'] === null) {
                return false;
            }
            $this->stock->release($this->items($id), $id);
            $this->db->run("UPDATE orders SET status = 'refund_due' WHERE id = ?", [$id]);
            $this->refund($id, (string) $order['gateway_payment_id'], (int) $order['total'], 'requested by admin');

            return true;
        });
    }

    /** @return array<string,mixed> */
    public function byId(int $id): array
    {
        return $this->db->one('SELECT * FROM orders WHERE id = ?', [$id]) ?? throw new \RuntimeException('No such order');
    }

    /** @return array<string,mixed>|null */
    public function byPublicId(string $publicId): ?array
    {
        return $this->db->one('SELECT * FROM orders WHERE public_id = ?', [$publicId]);
    }

    /** @return array<int,int> */
    public function items(int $id): array
    {
        $rows = $this->db->all('SELECT variant_id, qty FROM order_items WHERE order_id = ?', [$id]);

        return array_map(intval(...), array_column($rows, 'qty', 'variant_id'));
    }

    /** @return list<array<string,mixed>> */
    public function lines(int $id): array
    {
        return $this->db->all(
            'SELECT v.sku, p.name, p.category, v.colour, v.image, i.qty, i.unit_price FROM order_items i
             JOIN variants v ON v.id = i.variant_id JOIN products p ON p.id = v.product_id WHERE i.order_id = ?',
            [$id]
        );
    }

    /** @return array<string,mixed> */
    public function coupon(string $code): array
    {
        $coupon = $this->db->one('SELECT * FROM coupons WHERE code = ?', [strtoupper(trim($code))]);

        return $coupon ?? throw new CheckoutError('We could not find that code.');
    }

    private function close(int $id, string $status): bool
    {
        return $this->db->transaction(function () use ($id, $status): bool {
            $order = $this->db->one('SELECT status, coupon_code FROM orders WHERE id = ? FOR UPDATE', [$id]);
            if (!in_array($order['status'] ?? '', ['awaiting_payment', 'cod_verify'], true)) {
                return false; // paid while we were waiting for the lock
            }
            $this->stock->release($this->items($id), $id);
            if ($order['coupon_code'] !== null) {
                $this->db->run('UPDATE coupons SET used = used - 1 WHERE code = ?', [$order['coupon_code']]);
            }
            $this->db->run('UPDATE orders SET status = ?, reserved_until = NULL WHERE id = ?', [$status, $id]);
            if ($status === 'expired') {
                $this->message($id, 'abandoned_cart');
            }

            return true;
        });
    }

    private function announce(int $id): void
    {
        $order = $this->byId($id);
        $this->outbox->add('capi_purchase', "capi:{$order['public_id']}", ['order_id' => $id]);
        $this->message($id, 'order_confirmed');
    }

    private function message(int $id, string $template, string $suffix = ''): void
    {
        $this->outbox->add('whatsapp', "wa:$template$suffix:$id", ['order_id' => $id, 'template' => $template]);
    }

    private function refund(int $id, string $paymentId, int $amount, string $why): void
    {
        $this->outbox->add(
            'refund',
            "refund:$paymentId",
            ['order_id' => $id, 'payment_id' => $paymentId, 'amount' => $amount, 'reason' => $why]
        );
    }
}
