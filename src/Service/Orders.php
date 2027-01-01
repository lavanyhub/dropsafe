<?php

declare(strict_types=1);

namespace DropSafe\Service;

use DropSafe\Core\Database;
use DropSafe\Integration\Courier;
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
     * @param array<string,string> $buyer validated name, email, phone, address, city, state, pincode
     * @param array<string,mixed> $context utm_*, visitor, consent, tracking ids and the idempotency key
     * @return array<string,mixed> the order row
     */
    public function place(array $items, array $buyer, string $method, ?string $code, array $context = []): array
    {
        if ($items === []) {
            throw new CheckoutError('Your cart is empty.');
        }
        // A double click or a browser retry sends the same key: hand back the first order, never make a second.
        $key = $context['idempotency_key'] ?? null;
        if ($key !== null) {
            $existing = $this->db->one('SELECT * FROM orders WHERE idempotency_key = ?', [$key]);
            if ($existing !== null) {
                return $existing;
            }
        }
        $id = $this->db->transaction(function () use ($items, $buyer, $method, $code, $context): int {
            $marks = implode(',', array_fill(0, count($items), '?'));
            // Prices always come from the database; the browser never gets a say.
            $rows = $this->db->all("SELECT v.id, v.price FROM variants v JOIN products p ON p.id = v.product_id
                 WHERE p.active = 1 AND v.id IN ($marks)", array_keys($items));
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
                'INSERT INTO orders (public_id, status, payment_method, name, email, phone, address, city, state,
                 pincode, subtotal, discount, shipping, total, coupon_code, reserved_until, rto_score, rto_reasons, utm_source, utm_medium,
                 utm_campaign, visitor_id, confirmed_at, idempotency_key, consent, marketing_ok, ga_client_id, fbp, fbc,
                 ip, user_agent)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, IF(?, NULL, UTC_TIMESTAMP() + INTERVAL ? MINUTE), ?,?,?,?,?,?,
                 IF(?, UTC_TIMESTAMP(), NULL), ?,?,?,?,?,?,?,?)',
                [
                    bin2hex(random_bytes(8)), $status, $method, $buyer['name'], $buyer['email'], $buyer['phone'],
                    $buyer['address'], $buyer['city'] ?? '', $buyer['state'] ?? '', $buyer['pincode'], $quote['subtotal'], $quote['discount'], $quote['shipping'],
                    $quote['total'], $coupon['code'] ?? null, (int) ($status === 'confirmed'), $hold, $risk['score'],
                    json_encode($risk['reasons']), $context['utm_source'] ?? null, $context['utm_medium'] ?? null,
                    $context['utm_campaign'] ?? null, $context['visitor'] ?? '', (int) ($status === 'confirmed'),
                    $context['idempotency_key'] ?? null, (int) ($context['consent'] ?? 0),
                    (int) ($context['marketing_ok'] ?? 0), $context['ga_client_id'] ?? null, $context['fbp'] ?? null,
                    $context['fbc'] ?? null, $context['ip'] ?? null, $context['user_agent'] ?? null,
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

    /** Money from a payment link: turns a COD order into a prepaid one, or rescues an unpaid order. */
    public function markLinkPaid(string $linkId, string $paymentId, int $amount): string
    {
        return $this->db->transaction(function () use ($linkId, $paymentId, $amount): string {
            $order = $this->db->one('SELECT * FROM orders WHERE payment_link_id = ? FOR UPDATE', [$linkId]);
            if ($order === null) {
                return 'unknown_order';
            }
            $id = (int) $order['id'];
            if ($order['gateway_payment_id'] === $paymentId) {
                return 'already_done';
            }
            if ($amount !== (int) $order['total']) {
                return 'amount_mismatch';
            }
            $open = in_array($order['status'], ['awaiting_payment', 'cod_verify', 'confirmed'], true);
            if ($order['gateway_payment_id'] !== null || (!$open && $order['status'] !== 'expired')) {
                $this->refund($id, $paymentId, $amount, 'link paid after the order was already settled');

                return 'duplicate_payment_refunded';
            }
            $this->db->run('UPDATE orders SET gateway_payment_id = ? WHERE id = ?', [$paymentId, $id]);
            if ($order['status'] === 'expired') {
                try {
                    $this->stock->reserve($this->items($id), $id);
                } catch (OutOfStock) {
                    $this->db->run("UPDATE orders SET status = 'refund_due' WHERE id = ?", [$id]);
                    $this->refund($id, $paymentId, $amount, 'link paid after stock sold out');

                    return 'late_payment_refunded';
                }
            }
            $this->db->run(
                "UPDATE orders SET status = 'confirmed', payment_method = 'prepaid', reserved_until = NULL,
                 confirmed_at = COALESCE(confirmed_at, UTC_TIMESTAMP()) WHERE id = ?",
                [$id]
            );
            if ($order['confirmed_at'] === null) {
                $this->announce($id);
            }

            return 'confirmed';
        });
    }

    /** @return string the link, or an empty string when this order cannot take one */
    public function sendPaymentLink(int $id, string $returnUrl): string
    {
        $order = $this->byId($id);
        $allowed = in_array($order['status'], ['awaiting_payment', 'cod_verify', 'expired'], true)
            || ($order['status'] === 'confirmed' && $order['payment_method'] === 'cod');
        if (!$allowed || $order['gateway_payment_id'] !== null) {
            return '';
        }
        if ($order['payment_link_id'] === null) {
            $link = $this->gateway->createLink($order, $returnUrl);
            $this->db->run(
                'UPDATE orders SET payment_link_id = ?, payment_link_url = ? WHERE id = ?',
                [$link['id'], $link['url'], $id]
            );
            $order['payment_link_url'] = $link['url'];
        }
        $this->message($id, 'payment_link');

        return (string) $order['payment_link_url'];
    }

    /** Customer or admin changes their mind before the parcel leaves. */
    public function cancel(int $id): bool
    {
        return $this->db->transaction(function () use ($id): bool {
            $order = $this->db->one('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$id]);
            if ($order === null || !in_array($order['status'], ['confirmed', 'cod_verify'], true)) {
                return false;
            }
            $this->stock->release($this->items($id), $id);
            $paid = $order['gateway_payment_id'] !== null;
            $status = $paid ? 'refund_due' : 'cancelled';
            $this->db->run('UPDATE orders SET status = ?, reserved_until = NULL WHERE id = ?', [$status, $id]);
            if ($paid) {
                $this->giveBack($order, (int) $order['total'] - (int) $order['refunded'], 'cancelled before dispatch');
            }
            $this->message($id, 'cancelled');

            return true;
        });
    }

    /**
     * A marketplace sale takes stock from the same pool as the site.
     *
     * @param array<string,int> $skus
     */
    public function importMarketplace(string $externalId, array $skus, int $total, string $channel = 'amazon'): string
    {
        return $this->db->transaction(function () use ($externalId, $skus, $total, $channel): string {
            if ($this->db->value('SELECT 1 FROM orders WHERE external_id = ?', [$externalId])) {
                return 'known';
            }
            $items = [];
            foreach ($skus as $sku => $qty) {
                $variant = $this->db->value('SELECT id FROM variants WHERE sku = ?', [$sku]);
                if (!$variant || $qty < 1) {
                    return 'unknown_sku';
                }
                $items[(int) $variant] = $qty;
            }
            if ($items === []) {
                return 'unknown_sku';
            }
            $this->db->run(
                "INSERT INTO orders (public_id, status, payment_method, name, email, phone, address, pincode, subtotal, total,
                 channel, external_id, confirmed_at)
                 VALUES (?, 'confirmed', 'prepaid', ?, '', '', '', '', ?, ?, ?, ?, UTC_TIMESTAMP())",
                [bin2hex(random_bytes(8)), ucfirst($channel) . ' customer', $total, $total, $channel, $externalId]
            );
            $id = (int) $this->db->pdo->lastInsertId();
            $this->stock->reserve($items, $id);
            foreach ($items as $variantId => $qty) {
                $this->db->run(
                    'INSERT INTO order_items (order_id, variant_id, qty, unit_price)
                     SELECT ?, id, ?, price FROM variants WHERE id = ?',
                    [$id, $qty, $variantId]
                );
            }

            return 'imported';
        });
    }

    /** The marketplace collected the parcel, so the units have left the building. */
    public function marketplaceShipped(string $externalId): bool
    {
        return $this->db->transaction(function () use ($externalId): bool {
            $order = $this->db->one('SELECT id, status FROM orders WHERE external_id = ? FOR UPDATE', [$externalId]);
            if (($order['status'] ?? '') !== 'confirmed') {
                return false;
            }
            $this->stock->commit($this->items((int) $order['id']), (int) $order['id']);
            $this->db->run("UPDATE orders SET status = 'shipped' WHERE id = ?", [$order['id']]);

            return true;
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

    /** The customer went back and changed something: free the stock now instead of in 15 minutes. */
    public function abandon(int $id): bool
    {
        return $this->byId($id)['status'] === 'awaiting_payment' && $this->close($id, 'cancelled');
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

    public function ship(int $id, string $awb, string $courier, int $cost = 0, int $days = 4): bool
    {
        return $this->db->transaction(function () use ($id, $awb, $courier, $cost, $days): bool {
            $order = $this->db->one('SELECT status FROM orders WHERE id = ? FOR UPDATE', [$id]);
            if (($order['status'] ?? '') !== 'confirmed') {
                return false;
            }
            $this->stock->commit($this->items($id), $id);
            $this->db->run("UPDATE orders SET status = 'shipped' WHERE id = ?", [$id]);
            $this->db->run(
                'INSERT INTO shipments (order_id, awb, courier, cost, promised_on)
                 VALUES (?, ?, ?, ?, UTC_DATE() + INTERVAL ? DAY)',
                [$id, $awb, $courier, $cost, $days]
            );
            $this->event($id, 'booked', "Handed to $courier");
            $this->message($id, 'shipped');

            return true;
        });
    }

    /** Books the best courier, then marks the order as shipped. */
    public function dispatch(int $id, Courier $courier): bool
    {
        $order = $this->byId($id);
        if ($order['status'] !== 'confirmed' || $order['channel'] !== 'site') {
            return false; // Amazon parcels are booked inside Seller Central
        }
        $weight = (int) $this->db->value(
            'SELECT SUM(p.weight_g * i.qty) FROM order_items i JOIN variants v ON v.id = i.variant_id
             JOIN products p ON p.id = v.product_id WHERE i.order_id = ?',
            [$id]
        );
        // Two people pressing Ship together must not pay for two parcels.
        if (!$this->db->value('SELECT GET_LOCK(?, 0)', ["ship:$id"])) {
            return false;
        }
        try {
            $parcel = $courier->book($order, $this->lines($id), $weight);

            return $this->ship($id, $parcel['awb'], $parcel['courier'], $parcel['cost'], $parcel['days']);
        } finally {
            $this->db->value('SELECT RELEASE_LOCK(?)', ["ship:$id"]);
        }
    }

    /**
     * Courier status updates. The same news can arrive twice or in the wrong order, so each one is used once,
     * and a parcel that reached its end never moves again.
     *
     * @param string $eventId the courier's own time stamp for this news, or an empty string when there is none
     */
    public function courierUpdate(string $awb, string $state, string $eventId = ''): string
    {
        return $this->db->transaction(function () use ($awb, $state, $eventId): string {
            $row = $this->db->one('SELECT * FROM shipments WHERE awb = ? FOR UPDATE', [$awb]);
            if ($row === null || in_array($row['state'], ['delivered', 'rto'], true)) {
                return 'ignored';
            }
            if ($eventId !== '' && !$this->firstTime("courier:$awb:$state:$eventId")) {
                return 'repeat';
            }
            // A parcel on its way back can only arrive or get lost. Late news about the trip out is dropped.
            $backwards = $row['state'] === 'returning' && in_array($state, ['in_transit', 'out_for_delivery', 'ndr'], true);
            if ($backwards || ($state === $row['state'] && $state !== 'ndr')) {
                return 'ignored';
            }
            $id = (int) $row['order_id'];
            $tries = (int) $row['ndr_attempts'] + (int) ($state === 'ndr');
            $this->db->run('UPDATE shipments SET state = ?, ndr_attempts = ?, retry_on = NULL WHERE order_id = ?', [$state, $tries, $id]);
            $this->event($id, $state, $state === 'ndr' ? "Delivery attempt $tries failed" : '');
            if ($state === 'ndr') {
                $this->message($id, 'delivery_missed', (string) $tries);
            } elseif ($state === 'delivered') {
                $this->db->run("UPDATE orders SET status = 'delivered', delivered_at = UTC_TIMESTAMP() WHERE id = ?", [$id]);
                $this->message($id, 'review_request');
            } elseif ($state === 'rto') {
                $this->db->run("UPDATE orders SET status = 'rto' WHERE id = ?", [$id]);
                $this->stock->restock($this->items($id), $id);
                $order = $this->byId($id);
                if ($order['gateway_payment_id'] !== null) {
                    $this->giveBack($order, (int) $order['total'] - (int) $order['refunded'], 'parcel came back undelivered');
                }
            }

            return $state;
        });
    }

    /** Asks the courier to try again on a day the customer picked. Empty string means it worked. */
    public function retryDelivery(int $id, string $date, string $phone, string $note, Courier $courier): string
    {
        $row = $this->db->one('SELECT * FROM shipments WHERE order_id = ?', [$id]);
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('Asia/Kolkata'));
        $today = new \DateTimeImmutable('today', new \DateTimeZone('Asia/Kolkata'));
        if ($row === null || $row['state'] !== 'ndr') {
            return 'This parcel is not waiting for a new attempt.';
        }
        if ($row['retry_on'] !== null) {
            return 'A new attempt is already booked.';
        }
        if ($day === false || $day <= $today || $day > $today->modify('+4 days') || $day->format('N') === '7') {
            return 'Pick one of the next four days, except Sunday.';
        }
        if ($phone !== '' && preg_match('/^[6-9]\d{9}$/', $phone) !== 1) {
            return 'Please enter a 10-digit Indian mobile number.';
        }
        // Claim the day first, so two clicks make one request. Give it back if the courier says no.
        $claimed = $this->db->run(
            "UPDATE shipments SET retry_on = ? WHERE order_id = ? AND state = 'ndr' AND retry_on IS NULL",
            [$date, $id]
        )->rowCount();
        if ($claimed !== 1) {
            return 'A new attempt is already booked.';
        }
        try {
            $courier->reattempt((string) $row['awb'], $date, $phone, $note !== '' ? $note : 'Customer asked for a new attempt');
        } catch (\RuntimeException $e) {
            error_log('New attempt: ' . $e->getMessage());
            $this->db->run('UPDATE shipments SET retry_on = NULL WHERE order_id = ?', [$id]);

            return 'The courier did not accept this. Please try again in an hour.';
        }
        $this->event($id, 'retry', 'New attempt asked for on ' . $day->format('j M'));

        return '';
    }

    /** The courier sends each update once and never repeats a missed one, so quiet parcels are looked up. */
    public function checkQuietParcels(Courier $courier, int $limit = 100): int
    {
        $rows = $this->db->all(
            "SELECT awb FROM shipments WHERE state NOT IN ('delivered', 'rto', 'lost')
             AND (checked_at IS NULL OR checked_at < UTC_TIMESTAMP() - INTERVAL 6 HOUR) ORDER BY checked_at LIMIT " . $limit
        );
        $changed = 0;
        foreach ($rows as $row) {
            $this->db->run('UPDATE shipments SET checked_at = UTC_TIMESTAMP() WHERE awb = ?', [$row['awb']]);
            try {
                $news = $courier->track((string) $row['awb']);
            } catch (\RuntimeException $e) {
                error_log('Parcel lookup: ' . $e->getMessage());
                continue;
            }
            $known = $this->db->value('SELECT state FROM shipments WHERE awb = ?', [$row['awb']]);
            if ($news !== null && $news !== $known) {
                $changed += (int) !in_array($this->courierUpdate((string) $row['awb'], $news), ['ignored', 'repeat'], true);
            }
        }

        return $changed;
    }

    /** Gives back part of the money and keeps the order, for example after a scratched zip. */
    public function refundPart(int $id, int $paise, string $why): bool
    {
        return $this->db->transaction(function () use ($id, $paise, $why): bool {
            $order = $this->db->one('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$id]);
            $open = in_array($order['status'] ?? '', ['confirmed', 'shipped', 'delivered'], true);
            if (!$open || $paise < 100 || $paise > (int) $order['total'] - (int) $order['refunded']) {
                return false;
            }

            return $this->giveBack($order, $paise, $why);
        });
    }

    /**
     * Money back against the order's own payment. Must run inside a transaction that locked the order.
     *
     * @param array<string,mixed> $order
     */
    public function giveBack(array $order, int $paise, string $why): bool
    {
        if ($order['gateway_payment_id'] === null || $paise < 1) {
            return false;
        }
        $id = (int) $order['id'];
        // The check constraint on this column is the last guard against paying back more than we took.
        $this->db->run('UPDATE orders SET refunded = refunded + ? WHERE id = ?', [$paise, $id]);
        $part = (int) $this->db->value('SELECT refunded FROM orders WHERE id = ?', [$id]);
        $this->refund($id, (string) $order['gateway_payment_id'], $paise, $why, ":$part");
        if ($why !== 'cancelled before dispatch') {
            $this->message($id, 'refund_sent', "-$part", ['amount' => $paise]);
        }

        return true;
    }

    public function requestRefund(int $id): bool
    {
        return $this->db->transaction(function () use ($id): bool {
            $order = $this->db->one('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$id]);
            if ($order === null || $order['status'] !== 'confirmed' || $order['gateway_payment_id'] === null) { // COD has nothing to refund
                return false;
            }
            $this->stock->release($this->items($id), $id);
            $this->db->run("UPDATE orders SET status = 'refund_due' WHERE id = ?", [$id]);
            $this->giveBack($order, (int) $order['total'] - (int) $order['refunded'], 'requested by admin');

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
            'SELECT v.id variant_id, v.sku, p.name, p.category, v.colour, v.image, i.qty, i.unit_price FROM order_items i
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

    private function firstTime(string $event): bool
    {
        return $this->db->run("INSERT IGNORE INTO webhook_events (event_id, type) VALUES (?, 'courier')", [hash('xxh128', $event)])
            ->rowCount() === 1;
    }

    /** @return list<array<string,mixed>> */
    public function timeline(int $id): array
    {
        return $this->db->all('SELECT state, note, created_at FROM shipment_events WHERE order_id = ? ORDER BY id', [$id]);
    }

    public function event(int $id, string $state, string $note): void
    {
        $this->db->run('INSERT INTO shipment_events (order_id, state, note) VALUES (?, ?, ?)', [$id, $state, $note]);
    }

    private function announce(int $id): void
    {
        $order = $this->byId($id);
        if ($order['consent']) { // no consent, no ad platforms, on the server as well as in the browser
            $this->outbox->add('capi_purchase', "capi:{$order['public_id']}", ['order_id' => $id]);
            // Wait half an hour: if the browser reported this sale itself, the worker drops this message.
            $this->outbox->add('ga4_purchase', "ga4:{$order['public_id']}", ['order_id' => $id], 30);
        }
        $this->message($id, 'order_confirmed');
        $this->db->run(
            "INSERT INTO funnel_daily (day, step, hits) VALUES (UTC_DATE(), 'order', 1) ON DUPLICATE KEY UPDATE hits = hits + 1"
        );
    }

    /** @param array<string,int|string> $extra */
    public function message(int $id, string $template, string $suffix = '', array $extra = []): void
    {
        $payload = ['order_id' => $id, 'template' => $template] + $extra;
        $this->outbox->add('email', "em:$template$suffix:$id", $payload);
        $this->outbox->add('whatsapp', "wa:$template$suffix:$id", $payload);
    }

    private function refund(int $id, string $paymentId, int $amount, string $why, string $part = ''): void
    {
        $this->outbox->add(
            'refund',
            "refund:$paymentId$part",
            ['order_id' => $id, 'payment_id' => $paymentId, 'amount' => $amount, 'reason' => $why,
                'key' => hash('xxh128', "refund:$paymentId$part")]
        );
    }
}
