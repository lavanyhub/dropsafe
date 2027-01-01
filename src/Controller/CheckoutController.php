<?php

declare(strict_types=1);

namespace DropSafe\Controller;

use DropSafe\Core\Response;
use DropSafe\Integration\Signature;
use DropSafe\Service\CheckoutError;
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
        $this->app->session->set('cart', $cart);

        return Response::json([
            'count' => array_sum($cart),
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
        $this->app->session->set('cart', $cart);

        return Response::redirect('/checkout');
    }

    public function show(string $error = '', int $status = 200): Response
    {
        $lines = $this->app->catalogue->cartLines($this->cart());
        $items = array_map(fn (array $l): array => $this->ga4Item($l, $l['qty']), $lines);

        return $this->page('checkout', [
            'title' => 'Checkout | Nomara',
            'noindex' => true,
            'lines' => $lines,
            'quote' => $this->quote('prepaid', $this->post('coupon')),
            'error' => $error,
            'old' => $_POST,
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
            'pincode' => $this->post('pincode'),
        ];
        $error = match (true) {
            mb_strlen($buyer['name']) < 2 || mb_strlen($buyer['name']) > 100 => 'Please enter your full name.',
            filter_var($buyer['email'], FILTER_VALIDATE_EMAIL) === false => 'Please check your email address.',
            preg_match('/^[6-9]\d{9}$/', $buyer['phone']) !== 1 => 'Please enter a 10-digit Indian mobile number.',
            mb_strlen($buyer['address']) < 8 || mb_strlen($buyer['address']) > 300 => 'Please enter your full address.',
            preg_match('/^[1-9]\d{5}$/', $buyer['pincode']) !== 1 => 'Please enter a 6-digit PIN code.',
            default => '',
        };
        if ($error !== '') {
            return $this->show($error, 422);
        }
        try {
            $utm = $this->app->session->get('utm', []);
            $order = $this->app->orders->place(
                $this->cart(),
                $buyer,
                $method,
                $this->post('coupon'),
                $utm + ['visitor' => $this->app->session->visitor()]
            );
        } catch (OutOfStock | CheckoutError $e) {
            return $this->show($e->getMessage(), 409);
        }
        $this->app->session->set('last_order', $order['public_id']);
        if ($method === 'cod') {
            $this->app->session->set('cart', []);

            return Response::redirect("/thank-you/{$order['public_id']}");
        }

        return Response::redirect("/pay/{$order['public_id']}");
    }

    public function pay(string $publicId): Response
    {
        $order = $this->own($publicId);
        if ($order === null || $order['status'] !== 'awaiting_payment') {
            return Response::redirect($order === null ? '/' : "/thank-you/$publicId");
        }

        return $this->page('pay', [
            'title' => 'Pay | Nomara',
            'noindex' => true,
            'order' => $order,
            'simulator' => $this->app->gateway->isSimulator(),
            'keyId' => $this->app->config->get('RAZORPAY_KEY_ID'),
        ]);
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
        $this->app->session->set('cart', []);

        return Response::redirect("/thank-you/{$row['public_id']}");
    }

    public function thanks(string $publicId): Response
    {
        $order = $this->own($publicId);
        if ($order === null) {
            return Response::redirect('/');
        }
        $lines = $this->app->orders->lines((int) $order['id']);
        $event = null;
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
        ]);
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
