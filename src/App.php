<?php

declare(strict_types=1);

namespace DropSafe;

use DropSafe\Core\Cache;
use DropSafe\Core\Config;
use DropSafe\Core\Database;
use DropSafe\Core\RateLimiter;
use DropSafe\Core\Session;
use DropSafe\Core\View;
use DropSafe\Integration\MetaCapi;
use DropSafe\Integration\PaymentGateway;
use DropSafe\Integration\RazorpayGateway;
use DropSafe\Integration\Shiprocket;
use DropSafe\Integration\SimulatedGateway;
use DropSafe\Integration\WhatsApp;
use DropSafe\Service\Catalogue;
use DropSafe\Service\Experiment;
use DropSafe\Service\Orders;
use DropSafe\Service\Outbox;
use DropSafe\Service\Pricing;
use DropSafe\Service\Reconciler;
use DropSafe\Service\RtoRisk;
use DropSafe\Service\Stock;
use DropSafe\Service\Webhooks;

/** Small hand-written container: every dependency is visible in one place. */
final class App
{
    public readonly Config $config;
    public readonly Database $db;
    public readonly Cache $cache;
    public readonly Session $session;
    public readonly View $view;
    public readonly RateLimiter $limiter;
    public readonly PaymentGateway $gateway;
    public readonly Catalogue $catalogue;
    public readonly Pricing $pricing;
    public readonly Outbox $outbox;
    public readonly Orders $orders;
    public readonly Webhooks $webhooks;
    public readonly Experiment $experiment;
    public readonly Reconciler $reconciler;
    public readonly MetaCapi $capi;
    public readonly WhatsApp $whatsapp;
    public readonly Shiprocket $courier;
    public readonly string $url;

    public function __construct(public readonly string $root, ?string $dsn = null)
    {
        $c = $this->config = new Config("$root/.env");
        $this->url = rtrim($c->get('APP_URL', 'http://localhost:8080'), '/');
        $this->db = new Database(
            $dsn ?? $c->get('DB_DSN', 'mysql:host=127.0.0.1;dbname=dropsafe;charset=utf8mb4'),
            $c->get('DB_USER', 'app'),
            $c->get('DB_PASS', 'app')
        );
        $log = "$root/var/log";
        $this->cache = new Cache("$root/var/cache", $c->get('REDIS_HOST'));
        $this->session = new Session();
        $this->view = new View("$root/views");
        $this->limiter = new RateLimiter($this->db, $this->cache);
        $this->gateway = $c->has('RAZORPAY_KEY_ID')
            ? new RazorpayGateway($c->get('RAZORPAY_KEY_ID'), $c->get('RAZORPAY_KEY_SECRET'))
            : new SimulatedGateway($log);
        $this->catalogue = new Catalogue($this->db, $this->cache);
        $this->pricing = new Pricing($c->int('FREE_SHIPPING_FROM', 1499) * 100, $c->int('SHIPPING_FEE', 79) * 100);
        $this->outbox = new Outbox($this->db);
        $this->orders = new Orders(
            $this->db,
            new Stock($this->db),
            $this->pricing,
            new RtoRisk(),
            $this->outbox,
            $this->gateway,
            $c->int('RESERVATION_MINUTES', 15)
        );
        $this->webhooks = new Webhooks($this->db, $this->orders, $c->get('RAZORPAY_WEBHOOK_SECRET'));
        $this->experiment = new Experiment($this->db);
        $this->reconciler = new Reconciler($this->db);
        $version = $c->get('META_GRAPH_VERSION');
        $this->capi = new MetaCapi($c->get('META_PIXEL_ID'), $c->get('META_CAPI_TOKEN'), $version, $log);
        $this->whatsapp = new WhatsApp($c->get('WHATSAPP_PHONE_ID'), $c->get('WHATSAPP_TOKEN'), $version, $log);
        $this->courier = new Shiprocket($c->get('SHIPROCKET_TOKEN'));
    }

    /** @return array<string,callable(array<string,mixed>):void> */
    public function outboxHandlers(): array
    {
        return [
            'capi_purchase' => function (array $p): void {
                $order = $this->orders->byId((int) $p['order_id']);
                $url = "$this->url/thank-you/{$order['public_id']}";
                $this->capi->send(MetaCapi::event($order, $this->orders->lines((int) $order['id']), $url));
            },
            'whatsapp' => fn (array $p) => $this->whatsapp->send(
                $this->orders->byId((int) $p['order_id']),
                (string) $p['template']
            ),
            'refund' => function (array $p): void {
                $this->gateway->refund((string) $p['payment_id'], (int) $p['amount']);
                $this->db->run(
                    "UPDATE orders SET status = 'refunded' WHERE id = ? AND status = 'refund_due'",
                    [$p['order_id']]
                );
            },
        ];
    }
}
