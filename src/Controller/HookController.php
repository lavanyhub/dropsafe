<?php

declare(strict_types=1);

namespace DropSafe\Controller;

use DropSafe\Core\Response;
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

    public function courier(): Response
    {
        $secret = $this->app->config->get('COURIER_WEBHOOK_TOKEN');
        $given = (string) ($_SERVER['HTTP_X_API_KEY'] ?? '');
        if ($secret === '' || !hash_equals($secret, $given)) {
            return Response::json(['error' => 'unauthorised'], 401);
        }
        $body = json_decode((string) file_get_contents('php://input'), true) ?? [];
        $state = (string) ($body['state'] ?? '');
        if (!in_array($state, ['in_transit', 'ndr', 'delivered', 'rto'], true)) {
            return Response::json(['error' => 'unknown state'], 422);
        }

        return Response::json(['result' => $this->app->orders->courierUpdate((string) ($body['awb'] ?? ''), $state)]);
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
}
