<?php

declare(strict_types=1);

namespace DropSafe\Controller;

use DropSafe\Core\Response;
use DropSafe\Service\CheckoutError;
use DropSafe\Service\Returns;

/** What a customer can do after buying: follow, confirm, cancel, review, and stop marketing email. */
final class CareController extends Controller
{
    public function find(): Response
    {
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!$this->app->limiter->allow('track:' . $this->ip(), 10, 600)) {
                return $this->form('Too many tries. Please wait ten minutes.', 429);
            }
            $id = strtolower($this->post('order'));
            $phone = substr((string) preg_replace('/\D/', '', $this->post('phone')), -10);
            $order = preg_match('/^[0-9a-f]{16}$/', $id) === 1 ? $this->app->orders->byPublicId($id) : null;
            if ($order !== null && $phone !== '' && hash_equals((string) $order['phone'], $phone)) {
                return Response::redirect($this->app->links->track($id));
            }
            $error = 'We could not find an order with that number and phone.';
        }

        return $this->form($error, $error === '' ? 200 : 404);
    }

    public function track(string $publicId): Response
    {
        $order = $this->allowed('track', $publicId);
        if ($order === null) {
            return Response::redirect('/track');
        }
        $notice = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $problem = 'That is no longer possible for this order.';
            if ($this->post('do') === 'retry') {
                $phone = substr((string) preg_replace('/\D/', '', $this->post('phone')), -10);
                $problem = $this->app->orders->retryDelivery(
                    (int) $order['id'],
                    $this->post('date'),
                    $phone,
                    mb_substr($this->post('note'), 0, 150),
                    $this->app->courier
                );
            }
            $done = match ($this->post('do')) {
                'retry' => $problem === '',
                'confirm' => $this->app->orders->confirmCod($publicId),
                'cancel' => $order['channel'] === 'site' && $this->app->orders->cancel((int) $order['id']),
                default => false,
            };
            if ($done && $this->post('do') === 'cancel') {
                $this->app->audit->log(null, 'customer.cancel', $publicId, '', $this->ip());
            }
            $notice = $done ? 'Done. Your order is updated.' : $problem;
            $order = $this->app->orders->byPublicId($publicId);
        }
        $id = (int) $order['id'];

        return $this->page('track', [
            'title' => 'Your order | Nomara', 'noindex' => true, 'order' => $order, 'notice' => $notice,
            'lines' => $this->app->orders->lines($id), 'timeline' => $this->app->orders->timeline($id),
            'shipment' => $this->app->db->one('SELECT * FROM shipments WHERE order_id = ?', [$id]),
            'returns' => $this->app->returns->forOrder($id), 'canReturn' => $this->app->returns->returnable($id) !== [],
        ]);
    }

    public function return(string $publicId): Response
    {
        $order = $this->allowed('track', $publicId);
        $left = $order === null ? [] : $this->app->returns->returnable((int) $order['id']);
        if ($left === []) {
            return $this->note('This order cannot be returned', 'Returns are open for ' . Returns::WINDOW_DAYS . ' days after delivery.');
        }
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $items = [];
            foreach (array_keys($left) as $variant) {
                $items[$variant] = (int) $this->post("qty_$variant");
            }
            try {
                $id = $this->app->returns->request((int) $order['id'], $items, $this->post('reason'), $this->post('note'), $this->post('upi'));
                $this->app->audit->log(null, 'customer.return', (string) $id, $publicId, $this->ip());

                return Response::redirect($this->app->links->track($publicId));
            } catch (CheckoutError $e) {
                $error = $e->getMessage();
            }
        }

        return $this->page('return', [
            'title' => 'Return something | Nomara', 'noindex' => true, 'left' => $left, 'error' => $error, 'reasons' => Returns::REASONS,
            'lines' => $this->app->orders->lines((int) $order['id']), 'cash' => $order['gateway_payment_id'] === null,
        ], $error === '' ? 200 : 422);
    }

    /** The reply never says whether an address is already on the list. */
    public function newsletter(): Response
    {
        $email = $this->post('email');
        $ok = filter_var($email, FILTER_VALIDATE_EMAIL) !== false && strlen($email) <= 160;
        if ($ok && $this->app->limiter->allow('news:' . $this->ip(), 5, 600)) {
            $this->app->campaigns->ask($email);
        }
        $text = $ok ? 'Almost there. Press the link in the email we sent you.' : 'Please check your email address.';

        return $this->wantsJson() ? Response::json(['text' => $text], $ok ? 200 : 422) : $this->note($ok ? 'Check your inbox' : 'That did not work', $text);
    }

    public function join(): Response
    {
        $email = (string) base64_decode(strtr($this->query('e'), '-_', '+/'), true);
        if ($email === '' || !$this->app->links->valid('join', $email, $this->query('k'))) {
            return $this->note('This link is not valid', 'Please sign up again at the bottom of any page.');
        }
        // Mail scanners open links by themselves, so only a press of the button counts as a yes.
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->app->campaigns->confirm($email);

            return $this->note('You are on the list', 'Your first-order code is in your inbox.');
        }

        return $this->page('join', ['title' => 'Confirm your email | Nomara', 'noindex' => true]);
    }

    public function review(string $publicId): Response
    {
        $order = $this->allowed('review', $publicId);
        if ($order === null || $order['status'] !== 'delivered') {
            return $this->note('Reviews open after delivery', 'Use the link in your email once your parcel has arrived.');
        }
        $items = $this->app->db->all(
            'SELECT DISTINCT p.id, p.name, v.image FROM order_items i JOIN variants v ON v.id = i.variant_id
             JOIN products p ON p.id = v.product_id LEFT JOIN reviews r ON r.product_id = p.id AND r.order_id = i.order_id
             WHERE i.order_id = ? AND r.id IS NULL',
            [$order['id']]
        );
        if ($items === []) {
            return $this->note('Thank you', 'You have already reviewed everything in this order.');
        }
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $rating = (int) $this->post('rating');
            $body = $this->post('body');
            $product = (int) $this->post('product');
            if ($rating < 1 || $rating > 5 || mb_strlen($body) < 10 || mb_strlen($body) > 600) {
                $error = 'Please pick a rating and write between 10 and 600 letters.';
            } elseif (in_array($product, array_map(intval(...), array_column($items, 'id')), true)) {
                $this->app->db->run(
                    'INSERT IGNORE INTO reviews (product_id, order_id, rating, body, name) VALUES (?, ?, ?, ?, ?)',
                    [$product, $order['id'], $rating, $body, mb_substr(strtok((string) $order['name'], ' ') ?: 'Customer', 0, 60)]
                );

                return $this->note('Thank you for the honest words', 'We read every review before it goes up. Good or bad, it stays as you wrote it.');
            }
        }

        return $this->page('review', ['title' => 'Write a review | Nomara', 'noindex' => true, 'items' => $items, 'error' => $error]);
    }

    public function unsubscribe(): Response
    {
        $email = (string) base64_decode(strtr($this->query('e'), '-_', '+/'), true);
        if ($email === '' || !$this->app->links->valid('stop', $email, $this->query('k'))) {
            return $this->note('This link is not valid', 'Please use the newest email we sent you.');
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->app->emails->unsubscribe($email);

            return $this->note('You are off the list', 'We will still write about orders you place.');
        }

        return $this->page('unsubscribe', ['title' => 'Stop marketing email | Nomara', 'noindex' => true]);
    }

    /** @return array<string,mixed>|null */
    private function allowed(string $purpose, string $publicId): ?array
    {
        return $this->app->links->valid($purpose, $publicId, $this->query('k')) ? $this->app->orders->byPublicId($publicId) : null;
    }

    private function form(string $error, int $status): Response
    {
        return $this->page('find', ['title' => 'Track your order | Nomara', 'noindex' => true, 'error' => $error], $status);
    }

    private function note(string $heading, string $body): Response
    {
        return $this->page('message', ['title' => "$heading | Nomara", 'noindex' => true, 'heading' => $heading, 'body' => $body]);
    }
}
