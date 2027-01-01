<?php

declare(strict_types=1);

namespace DropSafe\Controller;

use DropSafe\Core\Response;

final class AdminController extends Controller
{
    public function login(): Response
    {
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
            if (!$this->app->limiter->allow("login:$ip", 5, 300)) {
                return $this->page('login', ['title' => 'Sign in', 'noindex' => true,
                    'error' => 'Too many tries. Please wait five minutes.'], 429);
            }
            $row = $this->app->db->one('SELECT * FROM admins WHERE email = ?', [$this->post('email')]);
            // Always run one verify, so response time does not reveal which emails exist.
            $hash = $row['password_hash'] ?? password_hash('no-such-user', PASSWORD_ARGON2ID);
            if (password_verify($this->post('password'), (string) $hash) && $row !== null) {
                $this->app->session->regenerate();
                $this->app->session->set('admin', (int) $row['id']);

                return Response::redirect('/admin');
            }
            $error = 'Email or password is wrong.';
        }

        return $this->page('login', ['title' => 'Sign in', 'noindex' => true, 'error' => $error], $error ? 401 : 200);
    }

    public function logout(): Response
    {
        $this->app->session->set('admin', null);
        $this->app->session->regenerate();

        return Response::redirect('/admin/login');
    }

    public function dashboard(): Response
    {
        $db = $this->app->db;

        return $this->guard(fn (): Response => $this->page('admin', [
            'title' => 'Sale control room',
            'noindex' => true,
            'money' => $db->one(
                "SELECT COUNT(*) orders, COALESCE(SUM(total), 0) revenue,
                 COALESCE(SUM(payment_method = 'cod'), 0) cod FROM orders WHERE confirmed_at IS NOT NULL"
            ),
            'stock' => $db->all(
                'SELECT p.name, v.sku, v.colour, v.hex, v.stock, v.reserved FROM variants v
                 JOIN products p ON p.id = v.product_id ORDER BY (v.stock - v.reserved), v.id'
            ),
            'orders' => $db->all('SELECT * FROM orders ORDER BY id DESC LIMIT 25'),
            'repeats' => (int) $db->value('SELECT COALESCE(SUM(deliveries - 1), 0) FROM webhook_events'),
            'queue' => $db->one(
                'SELECT COALESCE(SUM(sent_at IS NULL), 0) waiting, COALESCE(SUM(attempts > 1), 0) retried FROM outbox'
            ),
            'recon' => $this->app->reconciler->report(),
            'test' => $this->app->experiment->result('pdp_delivery_promise'),
        ]));
    }

    public function action(): Response
    {
        return $this->guard(function (): Response {
            $order = $this->app->orders->byPublicId($this->post('order'));
            if ($order !== null) {
                $id = (int) $order['id'];
                match ($this->post('do')) {
                    'verify' => $this->app->orders->confirmCod((string) $order['public_id']),
                    'refund' => $this->app->orders->requestRefund($id),
                    'ship' => $this->ship($order),
                    default => null,
                };
            }

            return Response::redirect('/admin');
        });
    }

    public function export(): Response
    {
        return $this->guard(function (): Response {
            $out = fopen('php://temp', 'w+');
            $rows = $this->app->db->all(
                'SELECT public_id, status, payment_method, subtotal/100 subtotal, discount/100 discount,
                 shipping/100 shipping, total/100 total, coupon_code, utm_source, utm_medium, utm_campaign,
                 rto_score, created_at, confirmed_at FROM orders ORDER BY id'
            );
            fputcsv($out, array_keys($rows[0] ?? ['public_id' => '']), ',', '"', '');
            foreach ($rows as $row) {
                // A leading = + - @ would run as a formula when the file is opened in Excel.
                fputcsv($out, array_map(
                    static fn (mixed $v): mixed => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'$v" : $v,
                    $row
                ), ',', '"', '');
            }
            rewind($out);

            return new Response((string) stream_get_contents($out), 200, [
                'Content-Type' => 'text/csv; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="orders.csv"',
            ]);
        });
    }

    /** @param array<string,mixed> $order */
    private function ship(array $order): void
    {
        $id = (int) $order['id'];
        $weight = (int) $this->app->db->value(
            'SELECT SUM(p.weight_g * i.qty) FROM order_items i JOIN variants v ON v.id = i.variant_id
             JOIN products p ON p.id = v.product_id WHERE i.order_id = ?',
            [$id]
        );
        if ($order['status'] === 'confirmed') {
            $parcel = $this->app->courier->book($order, $this->app->orders->lines($id), $weight);
            $this->app->orders->ship($id, $parcel['awb'], $parcel['courier']);
        }
    }

    /** @param callable():Response $then */
    private function guard(callable $then): Response
    {
        return $this->app->session->get('admin') ? $then() : Response::redirect('/admin/login');
    }
}
