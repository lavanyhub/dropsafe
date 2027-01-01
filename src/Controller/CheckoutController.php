<?php

declare(strict_types=1);

namespace DropSafe\Controller;

use DropSafe\Core\Response;
use DropSafe\Integration\Courier;
use DropSafe\Integration\Signature;
use DropSafe\Service\CheckoutError;
use DropSafe\Service\India;
use DropSafe\Service\OutOfStock;

final class CheckoutController extends Controller
{
    public function add(): Response
    {
        $id = (int) $this->post('variant');
        $qty = max(1, min(5, (int) $this->post('qty')));
        $line = $this->app->catalogue->cartLines([$id => $qty])[0] ?? null;
        if ($line === null || $line['free'] < 1) {
            return Response::json(['error' => 'That colour just sold out.'], 409);
        }
        $cart = $this->cart();
        $cart[$id] = min(5, ($cart[$id] ?? 0) + $qty);
        $this->saveCart($cart);

        $this->count('add');

        return Response::json([
            'count' => array_sum($cart),
            'mini' => $this->mini($cart, $line, $qty),
            'event' => [
                'event' => 'add_to_cart',
                'ecommerce' => [
                    'currency' => 'INR',
                    'value' => $line['price'] * $qty / 100,
                    'items' => [$this->ga4Item($line, $qty)],
                ],
            ],
        ]);
    }

    /** What the side panel shows after "Add to bag", with one bag that is not in the cart yet.
     *  @param array<int,int> $cart
     *  @param array<string,mixed> $line
     *  @return array<string,mixed> */
    private function mini(array $cart, array $line, int $qty): array
    {
        $lines = $this->app->catalogue->cartLines($cart);
        $quote = $this->app->pricing->quote($lines, null, 'prepaid');
        $have = array_column($lines, 'slug');
        $other = null;
        foreach (array_reverse($this->app->catalogue->all()) as $p) {
            $free = array_filter($this->app->catalogue->available((int) $p['id']), static fn (int $n): bool => $n > 0);
            if (!in_array($p['slug'], $have, true) && $free !== []) {
                $v = array_values(array_filter($p['variants'], static fn (array $v): bool => isset($free[(int) $v['id']])))[0];
                $other = ['name' => $p['name'], 'tagline' => $p['tagline'], 'slug' => $p['slug'], 'sku' => $v['sku'], 'image' => $v['image'], 'price' => (int) $v['price']];
                break;
            }
        }

        return [
            'name' => $line['name'], 'colour' => $line['colour'], 'image' => $line['image'], 'qty' => $qty, 'price' => (int) $line['price'],
            'subtotal' => $quote['subtotal'], 'left' => $quote['to_free_shipping'], 'other' => $other,
        ];
    }

    public function update(): Response
    {
        $cart = $this->cart();
        $id = (int) $this->post('variant');
        $qty = max(0, min(5, (int) $this->post('qty')));
        if ($qty === 0) {
            unset($cart[$id]);
        } elseif (isset($cart[$id])) {
            $cart[$id] = $qty;
        }
        $this->saveCart($cart);

        return Response::redirect('/checkout');
    }

    public function show(string $error = '', int $status = 200): Response
    {
        $lines = $this->app->catalogue->cartLines($this->cart());
        $items = array_map(fn (array $l): array => $this->ga4Item($l, $l['qty']), $lines);
        $session = $this->app->session;
        if ($lines !== [] && $status === 200) {
            $this->count('checkout');
        }
        if ($session->get('checkout_key') === null) {
            $session->set('checkout_key', bin2hex(random_bytes(16)));
        }

        return $this->page('checkout', [
            'title' => 'Checkout | Nomara',
            'noindex' => true,
            'lines' => $lines,
            'quote' => $this->quote('prepaid', $this->post('coupon')),
            'error' => $error,
            'old' => $_POST,
            'states' => India::STATES,
            'arm' => $lines === [] ? 'A' : $this->app->experiment->expose('checkout_prepaid_saving', $session->visitor()),
            'event' => $lines === [] ? null : [
                'event' => 'begin_checkout',
                'ecommerce' => [
                    'currency' => 'INR',
                    'value' => array_sum(array_map(static fn (array $l): int => $l['price'] * $l['qty'], $lines)) / 100,
                    'items' => $items,
                ],
            ],
        ], $status);
    }

    /** Can we deliver to this PIN code, by when, and is cash on delivery possible there? */
    public function pincode(): Response
    {
        $pin = $this->post('pincode');
        if (preg_match('/^[1-9]\d{5}$/', $pin) !== 1) {
            return Response::json(['error' => 'Enter a 6-digit PIN code.'], 422);
        }
        if (!$this->app->limiter->allow('pin:' . $this->ip(), 30, 60)) {
            return Response::json(['error' => 'Please wait a minute and try again.'], 429);
        }
        $weight = $this->weight();
        try {
            $prepaid = Courier::choose($this->app->courier->rates($pin, $weight, false));
            $cod = Courier::choose($this->app->courier->rates($pin, $weight, true));
        } catch (\RuntimeException $e) {
            error_log('Courier rates: ' . $e->getMessage());

            return Response::json(['serves' => true, 'cod' => true, 'text' => '', 'state' => India::stateFor($pin)]); // a courier outage must not block a sale
        }
        if ($prepaid === null) {
            return Response::json(['serves' => false, 'cod' => false, 'text' => 'Sorry, no courier reaches this PIN code yet.']);
        }
        $arrives = (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Kolkata')))->modify('+' . ($prepaid['days'] + 2) . ' days');

        return Response::json(['serves' => true, 'cod' => $cod !== null, 'state' => India::stateFor($pin), 'text' => 'Arrives by ' . $arrives->format('D, j M')
            . ($cod === null ? '. Online payment only here.' : '.')]);
    }

    /** Live total for the checkout page, from the same Pricing class that bills the order. */
    public function quoteJson(): Response
    {
        return Response::json($this->quote($this->post('method') === 'cod' ? 'cod' : 'prepaid', $this->post('coupon')));
    }

    public function place(): Response
    {
        $method = $this->post('method') === 'cod' ? 'cod' : 'prepaid';
        $buyer = [
            'name' => $this->post('name'),
            'email' => $this->post('email'),
            'phone' => substr((string) preg_replace('/\D/', '', $this->post('phone')), -10),
            'address' => $this->post('address'),
            'city' => $this->post('city'),
            'state' => $this->post('state'),
            'pincode' => $this->post('pincode'),
        ];
        [$field, $error] = match (true) {
            preg_match('/^[1-9]\d{5}$/', $buyer['pincode']) !== 1 => ['pincode', 'Please enter a 6-digit PIN code.'],
            mb_strlen($buyer['name']) < 2 || mb_strlen($buyer['name']) > 100 => ['name', 'Please enter your full name.'],
            preg_match('/^[6-9]\d{9}$/', $buyer['phone']) !== 1 => ['phone', 'Please enter a 10-digit Indian mobile number.'],
            filter_var($buyer['email'], FILTER_VALIDATE_EMAIL) === false => ['email', 'Please check your email address.'],
            mb_strlen($buyer['address']) < 8 || mb_strlen($buyer['address']) > 300 => ['address', 'Please enter your full address.'],
            mb_strlen($buyer['city']) < 2 || mb_strlen($buyer['city']) > 80 => ['city', 'Please enter your city or town.'],
            !in_array($buyer['state'], India::STATES, true) => ['state', 'Please pick your state.'],
            !$this->deliverable($buyer['pincode'], $method === 'cod') => ['pincode', $method === 'cod'
                ? 'Cash on delivery is not available at this PIN code. Please pay online.'
                : 'Sorry, no courier reaches this PIN code yet.'],
            default => ['', ''],
        };
        if ($error !== '') {
            return $this->wantsJson() ? Response::json(compact('error', 'field'), 422) : $this->show($error, 422);
        }
        $session = $this->app->session;
        $coupon = $this->post('coupon');
        // Same cart and same details = same order. Anything different is a new attempt, so free the old one first.
        $key = md5((string) json_encode([$session->get('checkout_key'), $this->cart(), $buyer, $method, $coupon]));
        $last = $this->app->orders->byPublicId((string) $session->get('last_order', ''));
        if ($last !== null && $last['idempotency_key'] !== $key) {
            $this->app->orders->abandon((int) $last['id']);
        }
        try {
            $order = $this->app->orders->place(
                $this->cart(),
                $buyer,
                $method,
                $coupon,
                $session->get('utm', []) + [
                    'visitor' => $session->visitor(),
                    'idempotency_key' => $key,
                    'marketing_ok' => $this->post('marketing') === '1',
                ] + $this->tracking()
            );
        } catch (OutOfStock | CheckoutError $e) {
            return $this->wantsJson()
                ? Response::json(['error' => $e->getMessage()], 409)
                : $this->show($e->getMessage(), 409);
        }
        $session->set('last_order', $order['public_id']);
        if ($order['payment_method'] === 'cod') {
            $this->saveCart([]);
            $session->set('checkout_key', null);

            return $this->go("/thank-you/{$order['public_id']}");
        }
        if ($order['status'] !== 'awaiting_payment') {
            $session->set('checkout_key', null);

            return $this->go("/thank-you/{$order['public_id']}");
        }

        return $this->wantsJson() ? Response::json(['pay' => $this->payment($order)]) : $this->go("/pay/{$order['public_id']}");
    }

    public function pay(string $publicId): Response
    {
        $order = $this->own($publicId);
        if ($order === null || $order['status'] !== 'awaiting_payment') {
            return Response::redirect($order === null ? '/' : "/thank-you/$publicId");
        }

        return $this->page('pay', [
            'title' => 'Pay | Nomara', 'noindex' => true, 'order' => $order, 'payment' => $this->payment($order),
        ]);
    }

    /** The page asks this every few seconds, so a payment confirmed by webhook moves the customer on by itself. */
    public function status(string $publicId): Response
    {
        $order = $this->own($publicId);
        if ($order === null) {
            return Response::json(['error' => 'not found'], 404);
        }
        $waiting = $order['status'] === 'awaiting_payment';
        $left = max(0, strtotime($order['reserved_until'] . ' UTC') - time());

        return Response::json($waiting && $left > 0 ? ['state' => 'waiting', 'left' => $left] : ['next' => "/thank-you/$publicId"]);
    }

    /** Browser callback. The signature, not the browser, proves the payment happened. */
    public function callback(): Response
    {
        $orderId = $this->post('razorpay_order_id');
        $paymentId = $this->post('razorpay_payment_id');
        $signature = $this->post('razorpay_signature');
        if (!Signature::validCheckout($orderId, $paymentId, $signature, $this->app->gateway->secret())) {
            return Response::json(['error' => 'Payment could not be verified.'], 400);
        }
        $row = $this->app->db->one('SELECT public_id, total FROM orders WHERE gateway_order_id = ?', [$orderId]);
        if ($row === null) {
            return Response::json(['error' => 'Unknown order.'], 404);
        }
        $this->app->orders->markPaid($orderId, $paymentId, (int) $row['total']);
        $this->saveCart([]);
        $this->app->session->set('checkout_key', null);
        if ($this->app->session->get('last_order') === null) {
            $this->app->session->set('last_order', $row['public_id']);
        }

        return $this->go("/thank-you/{$row['public_id']}");
    }

    public function thanks(string $publicId): Response
    {
        $order = $this->own($publicId);
        if ($order === null) {
            return Response::redirect('/');
        }
        $lines = $this->app->orders->lines((int) $order['id']);
        $event = null;
        if (in_array($order['status'], ['expired', 'cancelled'], true)) {
            $this->app->session->set('checkout_key', null);
        } elseif ($order['confirmed_at'] !== null) {
            $this->saveCart([]);
            $this->app->session->set('checkout_key', null);
        }
        // Fire the purchase event once per order, even if the page is refreshed.
        $tracked = $this->app->session->get('tracked', []);
        if ($order['confirmed_at'] !== null && !in_array($publicId, $tracked, true)) {
            $this->app->session->set('tracked', [...$tracked, $publicId]);
            $event = [
                'event' => 'purchase',
                'event_id' => $publicId, // same id as the server-side event, so Meta removes the duplicate
                'ecommerce' => [
                    'transaction_id' => $publicId,
                    'currency' => 'INR',
                    'value' => $order['total'] / 100,
                    'shipping' => $order['shipping'] / 100,
                    'coupon' => $order['coupon_code'] ?? '',
                    'items' => array_map(fn (array $l): array => $this->ga4Item($l, (int) $l['qty']), $lines),
                ],
            ];
        }

        return $this->page('thanks', [
            'title' => 'Your order | Nomara', 'noindex' => true, 'order' => $order, 'lines' => $lines, 'event' => $event,
            'track' => $this->app->links->track($publicId),
        ]);
    }

    /** The browser says it reported this sale to GA4, so the server does not need to. */
    public function tracked(): Response
    {
        $order = $this->own($this->post('order'));
        if ($order !== null) {
            $this->app->db->run('UPDATE orders SET browser_tracked_at = UTC_TIMESTAMP() WHERE id = ?', [$order['id']]);
        }

        return Response::json(['ok' => true]);
    }

    private function weight(): int
    {
        return array_sum(array_map(
            static fn (array $l): int => $l['weight_g'] * $l['qty'],
            $this->app->catalogue->cartLines($this->cart())
        )) ?: 500;
    }

    /** The page already told the customer, but the browser can be wrong or dishonest, so the server asks again. */
    private function deliverable(string $pin, bool $cod): bool
    {
        try {
            return $this->app->courier->rates($pin, $this->weight(), $cod) !== [];
        } catch (\RuntimeException) {
            return true; // a courier outage must not stop sales
        }
    }

    /** @param array<string,mixed> $order
     *  @return array<string,mixed> */
    private function payment(array $order): array
    {
        return [
            'order' => $order['gateway_order_id'], 'id' => $order['public_id'], 'amount' => (int) $order['total'],
            'left' => max(0, strtotime($order['reserved_until'] . ' UTC') - time()),
            'simulator' => $this->app->gateway->isSimulator(), 'key' => $this->app->config->get('RAZORPAY_KEY_ID'),
            'name' => $order['name'], 'email' => $order['email'], 'phone' => '+91' . $order['phone'],
        ];
    }

    private function go(string $to): Response
    {
        return $this->wantsJson() ? Response::json(['next' => $to]) : Response::redirect($to);
    }

    /** Ad and analytics ids are read only when the visitor said yes.
     *  @return array<string,mixed> */
    private function tracking(): array
    {
        if (($_COOKIE['consent'] ?? '') !== 'yes') {
            return ['consent' => 0];
        }
        $cookie = static function (string $name, string $shape): ?string {
            $value = $_COOKIE[$name] ?? null;

            return is_string($value) && preg_match($shape, $value) === 1 ? $value : null;
        };
        $ga = $cookie('_ga', '/^GA\d\.\d\.\d+\.\d+$/');

        return [
            'consent' => 1,
            'ga_client_id' => $ga === null ? null : implode('.', array_slice(explode('.', $ga), 2)),
            'fbp' => $cookie('_fbp', '/^fb\.\d\.\d+\.\d+$/'),
            'fbc' => $cookie('_fbc', '/^fb\.\d\.\d+\.[\w-]{1,160}$/'),
            'ip' => $this->ip(),
            'user_agent' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
        ];
    }

    /** Orders are visible only to the session that placed them, even though the ids are unguessable.
     *  @return array<string,mixed>|null */
    private function own(string $publicId): ?array
    {
        return hash_equals((string) $this->app->session->get('last_order', ''), $publicId)
            ? $this->app->orders->byPublicId($publicId)
            : null;
    }

    /** @return array<string,mixed> */
    private function quote(string $method, string $code): array
    {
        $coupon = null;
        $missing = null;
        if ($code !== '') {
            try {
                $coupon = $this->app->orders->coupon($code);
            } catch (CheckoutError $e) {
                $missing = $e->getMessage();
            }
        }
        $quote = $this->app->pricing->quote($this->app->catalogue->cartLines($this->cart()), $coupon, $method);

        return ['coupon_error' => $missing ?? $quote['coupon_error']] + $quote;
    }
}
