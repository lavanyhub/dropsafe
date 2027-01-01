<?php

declare(strict_types=1);

namespace DropSafe\Controller;

use DropSafe\Core\Response;
use DropSafe\Integration\ShiprocketStatus;
use DropSafe\Integration\Signature;

final class HookController extends Controller
{
    public function razorpay(): Response
    {
        $raw = (string) file_get_contents('php://input');
        $out = $this->app->webhooks->razorpay(
            $raw,
            (string) ($_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? ''),
            (string) ($_SERVER['HTTP_X_RAZORPAY_EVENT_ID'] ?? '')
        );

        return Response::json(['result' => $out['result']], $out['status']);
    }

    /** Shiprocket's own message format. It is sent once and never repeated, so bin/console parcels catches the misses. */
    public function courier(): Response
    {
        $secret = $this->app->config->get('COURIER_WEBHOOK_TOKEN');
        $given = (string) ($_SERVER['HTTP_X_API_KEY'] ?? '');
        if ($secret === '' || !hash_equals($secret, $given)) {
            return Response::json(['error' => 'unauthorised'], 401);
        }
        $body = json_decode((string) file_get_contents('php://input'), true) ?? [];
        $awb = is_scalar($body['awb'] ?? null) ? (string) $body['awb'] : '';
        $status = (int) ($body['shipment_status_id'] ?? $body['current_status_id'] ?? 0);
        $state = ShiprocketStatus::state($status);
        if ($awb === '' || $state === null) {
            return Response::json(['result' => 'nothing to do']); // always 200: the courier tests the address with sample data
        }
        // Return parcels have their own numbers, so the AWB decides which journey this is.
        $result = $this->app->db->value('SELECT 1 FROM returns WHERE awb = ?', [$awb])
            ? $this->app->returns->courierUpdate($awb, $state)
            : $this->app->orders->courierUpdate($awb, $state, "$status " . (is_scalar($body['current_timestamp'] ?? null) ? $body['current_timestamp'] : ''));

        return Response::json(['result' => $result]);
    }

    /**
     * Simulator only. "closed" is the case that loses real shops money: the customer pays,
     * then the browser dies before the callback. Only the webhook can save that order.
     */
    public function simulate(): Response
    {
        if (!$this->app->gateway->isSimulator()) {
            return Response::json(['error' => 'not available'], 404);
        }
        $orderId = $this->post('order_id');
        $row = $this->app->db->one('SELECT total, public_id FROM orders WHERE gateway_order_id = ?', [$orderId]);
        if ($row === null) {
            return Response::json(['error' => 'unknown order'], 404);
        }
        if ($this->post('mode') === 'failed') {
            return Response::json(['failed' => 'The bank declined this payment. Nothing was charged.']);
        }
        $paymentId = 'pay_sim' . bin2hex(random_bytes(6));
        if ($this->post('mode') === 'closed') {
            $raw = json_encode([
                'event' => 'payment.captured',
                'payload' => ['payment' => ['entity' => [
                    'id' => $paymentId, 'order_id' => $orderId, 'amount' => (int) $row['total'],
                ]]],
            ], JSON_THROW_ON_ERROR);
            $signature = hash_hmac('sha256', $raw, $this->app->config->get('RAZORPAY_WEBHOOK_SECRET'));
            // Delivered twice on purpose: providers promise "at least once", not "exactly once".
            $first = $this->app->webhooks->razorpay($raw, $signature, "evt_$paymentId");
            $second = $this->app->webhooks->razorpay($raw, $signature, "evt_$paymentId");

            return Response::json(['first' => $first['result'], 'second' => $second['result']]);
        }

        return Response::json([
            'razorpay_order_id' => $orderId,
            'razorpay_payment_id' => $paymentId,
            'razorpay_signature' => Signature::checkout($orderId, $paymentId, $this->app->gateway->secret()),
        ]);
    }

    /** Simulator only: the page behind a pretend payment link. */
    public function link(string $code): Response
    {
        $order = $this->app->gateway->isSimulator()
            ? $this->app->db->one('SELECT * FROM orders WHERE payment_link_id = ?', ["plink_$code"]) : null;
        if ($order === null) {
            return Response::redirect('/');
        }
        $track = $this->app->links->track((string) $order['public_id']);
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $order['gateway_payment_id'] === null) {
            $raw = json_encode(['event' => 'payment_link.paid', 'payload' => [
                'payment_link' => ['entity' => ['id' => $order['payment_link_id']]],
                'payment' => ['entity' => ['id' => 'pay_sim' . bin2hex(random_bytes(6)), 'order_id' => 'order_link',
                    'amount' => (int) $order['total']]],
            ]], JSON_THROW_ON_ERROR);
            $secret = $this->app->config->get('RAZORPAY_WEBHOOK_SECRET');
            $this->app->webhooks->razorpay($raw, hash_hmac('sha256', $raw, $secret), 'evt_' . bin2hex(random_bytes(8)));

            return Response::redirect($track);
        }

        return $this->page('link', ['title' => 'Payment link | Nomara', 'noindex' => true, 'order' => $order, 'track' => $track]);
    }

    /** Real-visitor speed numbers. Anything that does not look like one is dropped. */
    public function vitals(): Response
    {
        $body = json_decode((string) file_get_contents('php://input', false, null, 0, 2000), true);
        if (is_array($body) && is_array($body['m'] ?? null) && $this->app->limiter->allow('vitals:' . $this->ip(), 30, 60)) {
            $top = ['LCP' => 60000, 'INP' => 20000, 'CLS' => 10];
            $page = preg_match('/^[a-z-]{1,20}$/', (string) ($body['p'] ?? '')) === 1 ? $body['p'] : 'other';
            foreach ($top as $metric => $limit) {
                $value = $body['m'][$metric] ?? null;
                if (is_numeric($value) && $value >= 0 && $value < $limit) {
                    $this->app->db->run(
                        'INSERT INTO web_vitals (metric, value, page, device) VALUES (?, ?, ?, ?)',
                        [$metric, round((float) $value, 4), $page, ($body['d'] ?? '') === 'mobile' ? 'mobile' : 'desktop']
                    );
                }
            }
        }

        return new Response('', 204);
    }
}
