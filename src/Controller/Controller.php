<?php

declare(strict_types=1);

namespace DropSafe\Controller;

use DropSafe\App;
use DropSafe\Core\ClientIp;
use DropSafe\Core\Response;

abstract class Controller
{
    public function __construct(protected readonly App $app)
    {
    }

    /** @param array<string,mixed> $data */
    protected function page(string $template, array $data = [], int $status = 200): Response
    {
        return new Response($this->app->view->render($template, $data), $status);
    }

    protected function post(string $key): string
    {
        $value = $_POST[$key] ?? '';

        return is_string($value) ? trim($value) : '';
    }

    protected function query(string $key): string
    {
        $value = $_GET[$key] ?? '';

        return is_string($value) ? trim($value) : '';
    }

    protected function ip(): string
    {
        return ClientIp::from($_SERVER, $this->app->config->get('TRUST_CLOUDFLARE') === '1');
    }

    protected function wantsJson(): bool
    {
        return str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
    }

    /** @return array<int,int> */
    protected function cart(): array
    {
        return $this->app->session->get('cart', []);
    }

    /** @param array<int,int> $cart */
    protected function saveCart(array $cart): void
    {
        $this->app->session->set('cart', $cart);
        // Just a number, so that pages stored by the CDN can still show the right bag count.
        setcookie('bag', (string) array_sum($cart), ['path' => '/', 'samesite' => 'Lax', 'secure' => $this->secure()]);
    }

    protected function secure(): bool
    {
        return str_starts_with($this->app->url, 'https://');
    }

    protected function count(string $step): void
    {
        if (preg_match('/bot|crawl|spider|slurp|preview|lighthouse/i', (string) ($_SERVER['HTTP_USER_AGENT'] ?? '')) === 1) {
            return;
        }
        $this->app->db->run(
            'INSERT INTO funnel_daily (day, step, hits) VALUES (UTC_DATE(), ?, 1) ON DUPLICATE KEY UPDATE hits = hits + 1',
            [$step]
        );
    }

    /** GA4 item in the shape Google documents for e-commerce events.
     *  @param array<string,mixed> $line
     *  @return array<string,mixed> */
    protected function ga4Item(array $line, int $qty = 1): array
    {
        return [
            'item_id' => $line['sku'],
            'item_name' => $line['name'],
            'item_category' => $line['category'],
            'item_variant' => $line['colour'],
            'price' => (int) ($line['unit_price'] ?? $line['price']) / 100,
            'quantity' => $qty,
        ];
    }
}
