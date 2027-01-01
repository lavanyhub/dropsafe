<?php

declare(strict_types=1);

namespace DropSafe;

use DropSafe\Agent\ClaudeBrain;
use DropSafe\Agent\OpsAgent;
use DropSafe\Agent\RuleBrain;
use DropSafe\Agent\Toolbox;
use DropSafe\Core\Cache;
use DropSafe\Core\Config;
use DropSafe\Core\Database;
use DropSafe\Core\RateLimiter;
use DropSafe\Core\Session;
use DropSafe\Core\View;
use DropSafe\Integration\AmazonSeller;
use DropSafe\Integration\Courier;
use DropSafe\Integration\FlipkartSeller;
use DropSafe\Integration\Ga4;
use DropSafe\Integration\Mailer;
use DropSafe\Integration\Marketplace;
use DropSafe\Integration\MetaCapi;
use DropSafe\Integration\PaymentGateway;
use DropSafe\Integration\RazorpayGateway;
use DropSafe\Integration\SimulatedGateway;
use DropSafe\Integration\WhatsApp;
use DropSafe\Service\Audit;
use DropSafe\Service\Campaigns;
use DropSafe\Service\Catalogue;
use DropSafe\Service\Emails;
use DropSafe\Service\Experiment;
use DropSafe\Service\Links;
use DropSafe\Service\MarketSync;
use DropSafe\Service\Orders;
use DropSafe\Service\Outbox;
use DropSafe\Service\Pricing;
use DropSafe\Service\Reconciler;
use DropSafe\Service\Reports;
use DropSafe\Service\LateRisk;
use DropSafe\Service\Returns;
use DropSafe\Service\RealData;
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
    public readonly Courier $courier;
    public readonly Ga4 $ga4;
    public readonly Links $links;
    public readonly Stock $stock;
    public readonly Emails $emails;
    public readonly Audit $audit;
    public readonly Reports $reports;
    public readonly RealData $real;
    /** @var array<string,Marketplace> */
    public readonly array $markets;
    public readonly MarketSync $marketSync;
    public readonly Returns $returns;
    public readonly Campaigns $campaigns;
    public readonly OpsAgent $agent;
    public readonly bool $production;
    public readonly string $url;

    public function __construct(public readonly string $root, ?string $dsn = null)
    {
        $c = $this->config = new Config("$root/.env");
        $this->production = $c->get('APP_ENV') === 'production';
        $key = $c->get('APP_KEY');
        if ($this->production && strlen($key) < 32) {
            throw new \RuntimeException('APP_KEY is missing. Run: php bin/console key');
        }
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
            // In production a missing key must break payments loudly, never fall back to pretend money.
            : ($this->production ? new RazorpayGateway('', '') : new SimulatedGateway($log, $this->url));
        $this->catalogue = new Catalogue($this->db, $this->cache);
        $this->pricing = new Pricing($c->int('FREE_SHIPPING_FROM', 1499) * 100, $c->int('SHIPPING_FEE', 79) * 100);
        $this->outbox = new Outbox($this->db);
        $this->orders = new Orders(
            $this->db,
            $this->stock = new Stock($this->db),
            $this->pricing,
            new RtoRisk(),
            $this->outbox,
            $this->gateway,
            $c->int('RESERVATION_MINUTES', 15)
        );
        $hook = $c->get('RAZORPAY_WEBHOOK_SECRET');
        $this->webhooks = new Webhooks(
            $this->db,
            $this->orders,
            $this->production && $hook === 'local_webhook_secret' ? '' : $hook
        );
        $this->experiment = new Experiment($this->db);
        $this->reconciler = new Reconciler($this->db);
        $version = $c->get('META_GRAPH_VERSION');
        $this->capi = new MetaCapi(
            $c->get('META_PIXEL_ID'),
            $c->get('META_CAPI_TOKEN'),
            $version,
            $log,
            $c->get('META_TEST_CODE')
        );
        $this->whatsapp = new WhatsApp($c->get('WHATSAPP_PHONE_ID'), $c->get('WHATSAPP_TOKEN'), $version, $log);
        $this->courier = new Courier(
            $c->get('SHIPROCKET_EMAIL'),
            $c->get('SHIPROCKET_PASSWORD'),
            $c->get('PICKUP_PINCODE', '500081'),
            $this->cache,
            ['name' => $c->get('WAREHOUSE_NAME'), 'phone' => $c->get('WAREHOUSE_PHONE'), 'address' => $c->get('WAREHOUSE_ADDRESS'),
                'city' => $c->get('WAREHOUSE_CITY'), 'state' => $c->get('WAREHOUSE_STATE')],
            $c->get('SHIPROCKET_API_URL', 'https://apiv2.shiprocket.in/v1/external')
        );
        $this->returns = new Returns($this->db, $this->orders, $this->stock);
        $this->campaigns = new Campaigns($this->db, $this->outbox);
        $this->ga4 = new Ga4($c->get('GA4_MEASUREMENT_ID'), $c->get('GA4_API_SECRET'), $log);
        $this->links = new Links($this->url, $key !== '' ? $key : 'local-only-key');
        $this->audit = new Audit($this->db);
        $this->reports = new Reports($this->db);
        $this->real = new RealData($this->db, $this->cache, new LateRisk("$root/resources/model.json"), $root);
        $this->emails = new Emails($this->db, new Mailer([
            'host' => $c->get('SMTP_HOST'), 'port' => $c->int('SMTP_PORT', 587), 'user' => $c->get('SMTP_USER'),
            'pass' => $c->get('SMTP_PASS'), 'from' => $c->get('MAIL_FROM', 'hello@nomara.example'),
        ], $log), $this->view, $this->links);
        $amazon = new AmazonSeller(
            $c->get('AMAZON_CLIENT_ID'),
            $c->get('AMAZON_CLIENT_SECRET'),
            $c->get('AMAZON_REFRESH_TOKEN'),
            $c->get('AMAZON_SELLER_ID'),
            $this->cache,
            $c->get('AMAZON_API_URL', 'https://sellingpartnerapi-eu.amazon.com'),
            $c->get('AMAZON_AUTH_URL', 'https://api.amazon.com/auth/o2/token')
        );
        $this->markets = ['amazon' => $amazon, 'flipkart' => new FlipkartSeller(
            $c->get('FLIPKART_APP_ID'),
            $c->get('FLIPKART_APP_SECRET'),
            $c->get('FLIPKART_LOCATION_ID'),
            $this->cache,
            fn (): array => array_column($this->db->all(
                "SELECT sku, flipkart_fsn FROM variants WHERE flipkart_fsn <> ''"
            ), 'flipkart_fsn', 'sku'),
            $c->get('FLIPKART_API_URL', 'https://api.flipkart.net')
        )];
        $this->marketSync = new MarketSync($this->db, $this->orders);
        $this->agent = new OpsAgent(
            $this->db,
            new Toolbox($this->db, $this->reports, $this->reconciler),
            $c->has('ANTHROPIC_API_KEY') ? new ClaudeBrain(
                $c->get('ANTHROPIC_API_KEY'),
                $c->get('AGENT_MODEL', 'claude-haiku-5-5'),
                $c->get('ANTHROPIC_BASE_URL', 'https://api.anthropic.com')
            ) : new RuleBrain(),
            $this->orders,
            $this->outbox,
            $this->courier,
            $this->links,
            $this->audit
        );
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
            'ga4_purchase' => function (array $p): void {
                $order = $this->orders->byId((int) $p['order_id']);
                if ($order['browser_tracked_at'] === null) {
                    $this->ga4->send(Ga4::purchase($order, $this->orders->lines((int) $order['id'])));
                }
            },
            'email' => function (array $p): void {
                $order = $this->orders->byId((int) $p['order_id']);
                $this->emails->send((string) $p['template'], $order, $this->orders->lines((int) $order['id']), $p);
            },
            'whatsapp' => function (array $p): void {
                $order = $this->orders->byId((int) $p['order_id']);
                // Marketing needs permission. Order updates do not.
                if ($order['phone'] !== '' && ($p['template'] !== 'abandoned_cart' || $order['marketing_ok'])) {
                    $amount = isset($p['amount']) ? View::inr((int) $p['amount']) : null;
                    $this->whatsapp->send($order, (string) $p['template'], $amount);
                }
            },
            'campaign' => function (array $p): void {
                $sent = $this->emails->campaign($p);
                if ($sent === 'sent' && isset($p['order_id'])) {
                    $this->whatsapp->send($this->orders->byId((int) $p['order_id']), (string) $p['template'], "$this->url/bags");
                }
            },
            'refund' => function (array $p): void {
                $this->gateway->refund((string) $p['payment_id'], (int) $p['amount'], (string) $p['key']);
                $this->db->run(
                    "UPDATE orders SET status = 'refunded' WHERE id = ? AND status = 'refund_due'",
                    [$p['order_id']]
                );
            },
        ];
    }
}
