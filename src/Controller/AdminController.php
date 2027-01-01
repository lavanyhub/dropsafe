<?php

declare(strict_types=1);

namespace DropSafe\Controller;

use DropSafe\Core\Response;
use DropSafe\Core\Totp;
use DropSafe\Service\India;

/** Sign-in, overview and orders. Every admin page goes through guard(). */
class AdminController extends Controller
{
    private const ORDERS_PER_PAGE = 30;

    public function login(): Response
    {
        $error = '';
        $session = $this->app->session;
        $pending = (int) $session->get('pending_admin', 0);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $email = strtolower($this->post('email'));
            // Limited by address AND by account, so switching IP does not help a guesser.
            if (
                !$this->app->limiter->allow('login:' . $this->ip(), 8, 300)
                || ($email !== '' && !$this->app->limiter->allow('login-as:' . hash('xxh128', $email), 10, 900))
            ) {
                return $this->loginPage('Too many tries. Please wait a few minutes.', $pending > 0, 429);
            }
            if ($pending > 0 && $this->post('code') !== '') {
                $row = $this->app->db->one('SELECT * FROM admins WHERE id = ?', [$pending]);
                $step = Totp::verify((string) $row['totp_secret'], $this->post('code'), (int) $row['totp_last']);
                if ($step !== null) {
                    $this->app->db->run('UPDATE admins SET totp_last = ? WHERE id = ?', [$step, $pending]);

                    return $this->enter($pending);
                }
                $this->app->audit->log($pending, 'login.bad_code', '', '', $this->ip());

                return $this->loginPage('That code is wrong or already used. Wait for the next one.', true, 401);
            }
            $row = $this->app->db->one('SELECT * FROM admins WHERE email = ?', [$email]);
            // Always run one verify, so response time does not reveal which emails exist.
            $hash = $row['password_hash'] ?? '$argon2id$v=19$m=65536,t=4,p=1$d2hvLWlzLXRoaXM$AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA';
            if (password_verify($this->post('password'), (string) $hash) && $row !== null) {
                if ($row['totp_secret'] === null) {
                    return $this->enter((int) $row['id']);
                }
                $session->regenerate();
                $session->set('pending_admin', (int) $row['id']);

                return Response::redirect('/admin/login');
            }
            $this->app->audit->log(null, 'login.failed', $email, '', $this->ip());
            $error = 'Email or password is wrong.';
        }

        return $this->loginPage($error, $pending > 0, $error !== '' ? 401 : 200);
    }

    public function logout(): Response
    {
        $this->app->session->set('admin', null);
        $this->app->session->set('pending_admin', null);
        $this->app->session->regenerate();

        return Response::redirect('/admin/login');
    }

    public function overview(): Response
    {
        return $this->guard(fn (): Response => $this->admin('overview', 'Overview', $this->numbers() + [
            'run' => $this->app->db->one('SELECT * FROM agent_runs ORDER BY id DESC LIMIT 1'),
            'proposals' => $this->app->db->all(
                "SELECT * FROM agent_actions WHERE status = 'proposed' ORDER BY id DESC LIMIT 8"
            ),
        ]));
    }

    /** The overview asks for this every 20 seconds while it is open. */
    public function live(): Response
    {
        return $this->guard(fn (): Response => Response::json($this->numbers()));
    }

    public function orders(): Response
    {
        return $this->guard(function (): Response {
            $status = preg_match('/^[a-z_]{1,20}$/', $this->query('status')) === 1 ? $this->query('status') : '';
            $search = mb_substr($this->query('q'), 0, 60);
            $page = max(1, (int) $this->query('page'));
            $where = '(? = \'\' OR status = ?) AND (? = \'\' OR public_id = ? OR phone = ? OR name LIKE ? OR email = ?)';
            $like = addcslashes($search, '%_\\') . '%';
            $args = [$status, $status, $search, $search, $search, $like, $search];

            return $this->admin('orders', 'Orders', [
                'rows' => $this->app->db->all(
                    "SELECT * FROM orders WHERE $where ORDER BY id DESC LIMIT " . (self::ORDERS_PER_PAGE + 1)
                    . ' OFFSET ' . (($page - 1) * self::ORDERS_PER_PAGE),
                    $args
                ),
                'perPage' => self::ORDERS_PER_PAGE, 'pageNo' => $page, 'status' => $status, 'search' => $search,
                'counts' => array_column($this->app->db->all('SELECT status, COUNT(*) n FROM orders GROUP BY status'), 'n', 'status'),
            ]);
        });
    }

    public function order(string $publicId): Response
    {
        return $this->guard(function () use ($publicId): Response {
            $order = $this->app->orders->byPublicId($publicId);
            if ($order === null) {
                return Response::redirect('/admin/orders');
            }
            $id = (int) $order['id'];
            $weight = (int) $this->app->db->value(
                'SELECT SUM(p.weight_g * i.qty) FROM order_items i JOIN variants v ON v.id = i.variant_id
                 JOIN products p ON p.id = v.product_id WHERE i.order_id = ?',
                [$id]
            );
            $rates = [];
            if ($order['status'] === 'confirmed' && $order['channel'] === 'site') {
                try {
                    $rates = $this->app->courier->rates((string) $order['pincode'], $weight, $order['payment_method'] === 'cod');
                } catch (\RuntimeException $e) {
                    error_log('Courier rates: ' . $e->getMessage());
                }
            }

            return $this->admin('order', 'Order ' . $publicId, [
                'order' => $order, 'lines' => $this->app->orders->lines($id), 'rates' => $rates,
                'pick' => \DropSafe\Integration\Courier::choose($rates),
                'shipment' => $this->app->db->one('SELECT * FROM shipments WHERE order_id = ?', [$id]),
                'timeline' => $this->app->orders->timeline($id), 'returns' => $this->app->returns->forOrder($id),
                'messages' => $this->app->db->all(
                    "SELECT topic, JSON_VALUE(payload, '$.template') template, sent_at, attempts, last_error FROM outbox
                     WHERE order_id = ? ORDER BY id",
                    [$id]
                ),
            ], 'orders');
        });
    }

    public function act(): Response
    {
        return $this->guard(function (int $admin): Response {
            $order = $this->app->orders->byPublicId($this->post('order'));
            if ($order === null) {
                return Response::redirect('/admin/orders');
            }
            $id = (int) $order['id'];
            $public = (string) $order['public_id'];
            $do = $this->post('do');
            try {
                $done = match ($do) {
                    'verify' => $this->app->orders->confirmCod($public),
                    'ship' => $this->app->orders->dispatch($id, $this->app->courier),
                    'link' => $this->app->orders->sendPaymentLink($id, $this->app->links->track($public)) !== '',
                    'refund_part' => $this->isOwner($admin) && $this->app->orders->refundPart($id, (int) round((float) $this->post('amount') * 100), 'goodwill'),
                    'retry' => $this->app->orders->retryDelivery($id, $this->post('date'), '', 'Shop asked for a new attempt', $this->app->courier) === '',
                    'address' => $this->fixAddress($order),
                    'cancel' => $this->isOwner($admin) && $this->app->orders->cancel($id),
                    default => false,
                };
            } catch (\RuntimeException $e) {
                error_log("Admin $do: " . $e->getMessage());
                $done = false;
            }
            $this->app->audit->log($admin, "order.$do", $public, $done ? 'done' : 'refused', $this->ip());
            $this->flash($done ? 'Order updated.' : 'That could not be done for this order.');

            return Response::redirect("/admin/orders/$public");
        });
    }

    /** Orders placed before city and state were asked for can be completed here, so the courier accepts them.
     *  @param array<string,mixed> $order */
    private function fixAddress(array $order): bool
    {
        $city = $this->post('city');
        $state = $this->post('state');
        if ($order['status'] !== 'confirmed' || mb_strlen($city) < 2 || mb_strlen($city) > 80 || !in_array($state, India::STATES, true)) {
            return false;
        }

        return $this->app->db->run('UPDATE orders SET city = ?, state = ? WHERE id = ?', [$city, $state, $order['id']])->rowCount() === 1;
    }

    public function export(): Response
    {
        return $this->guard(function (int $admin): Response {
            $what = $this->query('what') === 'customers' ? 'customers' : 'orders';
            if ($what === 'customers' && !$this->isOwner($admin)) {
                return $this->refuse();
            }
            $sql = $what === 'orders'
                ? 'SELECT public_id, channel, status, payment_method, subtotal/100 subtotal, discount/100 discount,
                   shipping/100 shipping, total/100 total, refunded/100 refunded, city, state, coupon_code, utm_source, utm_medium, utm_campaign,
                   rto_score, created_at, confirmed_at FROM orders ORDER BY id'
                : "SELECT email, MAX(name) name, COUNT(*) orders, SUM(total - refunded)/100 spent, MIN(confirmed_at) first_order,
                   MAX(confirmed_at) last_order, MAX(marketing_ok) may_email FROM orders
                   WHERE confirmed_at IS NOT NULL AND email <> '' GROUP BY email ORDER BY spent DESC";
            $this->app->audit->log($admin, "export.$what", '', '', $this->ip());
            $out = fopen('php://temp', 'w+');
            $rows = $this->app->db->all($sql);
            fputcsv($out, array_keys($rows[0] ?? ['empty' => '']), ',', '"', '');
            foreach ($rows as $row) {
                // A leading = + - @ would run as a formula when the file is opened in Excel.
                fputcsv($out, array_map(
                    static fn (mixed $v): mixed => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'$v" : $v,
                    $row
                ), ',', '"', '');
            }
            rewind($out);

            return new Response((string) stream_get_contents($out), 200, [
                'Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => "attachment; filename=\"$what.csv\"",
            ]);
        });
    }

    /** @param callable(int):Response $then */
    protected function guard(callable $then): Response
    {
        $admin = (int) $this->app->session->get('admin', 0);
        $row = $admin > 0 ? $this->app->db->one('SELECT id, totp_secret FROM admins WHERE id = ?', [$admin]) : null;
        if ($row === null) {
            return $this->wantsJson() ? Response::json(['error' => 'signed out'], 401) : Response::redirect('/admin/login');
        }
        // On the live site a password alone is not enough: set up the second step before anything else.
        $path = (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);
        if ($this->app->production && $row['totp_secret'] === null && !str_starts_with($path, '/admin/security')) {
            return Response::redirect('/admin/security');
        }

        return $then($admin);
    }

    protected function isOwner(int $admin): bool
    {
        return $this->app->db->value('SELECT role FROM admins WHERE id = ?', [$admin]) === 'owner';
    }

    protected function refuse(): Response
    {
        $this->flash('Only the owner can do that.');

        return Response::redirect('/admin');
    }

    protected function flash(string $text): void
    {
        $this->app->session->set('flash', $text);
    }

    /** @param array<string,mixed> $data */
    protected function admin(string $template, string $title, array $data = [], string $section = ''): Response
    {
        $html = $this->app->view->render("admin/$template", $data + [
            'title' => "$title | Nomara admin", 'heading' => $title, 'section' => $section !== '' ? $section : $template,
            'flash' => $this->app->session->pull('flash', ''),
            'isOwner' => $this->isOwner((int) $this->app->session->get('admin', 0)),
        ], 'admin/layout');

        return new Response($html);
    }

    private function enter(int $id): Response
    {
        $this->app->session->regenerate();
        $this->app->session->set('pending_admin', null);
        $this->app->session->set('admin', $id);
        $this->app->session->set('admin_since', time());
        $this->app->session->set('seen', time());
        $this->app->audit->log($id, 'login.ok', '', '', $this->ip());

        return Response::redirect('/admin');
    }

    private function loginPage(string $error, bool $needCode, int $status): Response
    {
        return new Response($this->app->view->render('admin/login', [
            'title' => 'Sign in | Nomara admin', 'error' => $error, 'needCode' => $needCode,
        ], 'admin/bare'), $status);
    }

    /** @return array<string,mixed> */
    private function numbers(): array
    {
        $r = $this->app->reports;
        $recon = $this->app->reconciler->report();

        return [
            'daily' => $r->daily(30), 'week' => $r->headline(7), 'funnel' => $r->funnel(7), 'sources' => $r->sources(30),
            'stock' => array_slice($r->stock(), 0, 9), 'attention' => $r->attention(), 'road' => $r->road(), 'vitals' => $r->vitals(),
            'gap' => ['value' => $recon['gap'], 'ok' => $recon['ok'], 'site' => $recon['site'], 'ga4' => $recon['ga4']],
            'latest' => $this->app->db->all(
                'SELECT public_id, name, total, status, channel, created_at FROM orders ORDER BY id DESC LIMIT 7'
            ),
        ];
    }
}
