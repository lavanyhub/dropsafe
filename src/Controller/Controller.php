<?php

declare(strict_types=1);

namespace DropSafe\Controller;

use DropSafe\App;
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

    /** @return array<int,int> */
    protected function cart(): array
    {
        return $this->app->session->get('cart', []);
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
