<?php

declare(strict_types=1);

namespace DropSafe\Controller;

use DropSafe\Core\Response;

final class ShopController extends Controller
{
    public function home(): Response
    {
        return $this->page('home', [
            'title' => 'Nomara: travel bags that tell you when they are really in stock',
            'description' => 'Backpacks, duffels and organisers. Live stock, free shipping from ₹1,499, COD available.',
            'products' => $this->app->catalogue->all(),
            'canonical' => '/',
            'pageName' => 'home',
            'stock' => $this->app->cache->remember('home_stock', 30, fn (): array => array_column($this->app->db->all(
                'SELECT product_id, SUM(stock - reserved) free FROM variants GROUP BY product_id'
            ), 'free', 'product_id')),
        ]);
    }

    public function product(string $slug): Response
    {
        $product = $this->app->catalogue->find($slug);
        if ($product === null) {
            return $this->notFound();
        }
        $this->count('view');
        $free = $this->app->catalogue->available((int) $product['id']);
        $variant = $product['variants'][0];
        foreach ($product['variants'] as $candidate) {
            if ($candidate['sku'] === ($_GET['v'] ?? '')) {
                $variant = $candidate;
            }
        }

        return $this->page('product', [
            'title' => "{$product['name']}: {$product['tagline']} | Nomara",
            'description' => mb_substr((string) $product['description'], 0, 155),
            'canonical' => "/p/$slug",
            'product' => $product,
            'variant' => $variant,
            'free' => $free,
            'reviews' => $this->app->catalogue->reviews((int) $product['id']),
            'rating' => $this->app->catalogue->rating((int) $product['id']),
            'arm' => $this->app->experiment->expose('pdp_delivery_promise', $this->app->session->visitor()),
            'event' => [
                'event' => 'view_item',
                'ecommerce' => [
                    'currency' => 'INR',
                    'value' => $variant['price'] / 100,
                    'items' => [$this->ga4Item($variant + ['name' => $product['name'], 'category' => $product['category']])],
                ],
            ],
        ]);
    }

    /** Old /product.php?slug=x links keep their ranking: one permanent hop to the clean URL. */
    public function legacy(): Response
    {
        $slug = (string) ($_GET['slug'] ?? '');

        return preg_match('/^[a-z0-9-]{1,80}$/', $slug) === 1
            ? Response::redirect("/p/$slug", 301)
            : $this->notFound();
    }

    public function notFound(): Response
    {
        $path = rtrim(rawurldecode((string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH)), '/');
        $to = $this->app->db->value('SELECT to_path FROM redirects WHERE from_path = ?', [$path]);
        if (is_string($to)) {
            $this->app->db->run('UPDATE redirects SET hits = hits + 1 WHERE from_path = ?', [$path]);

            return Response::redirect($to, 301);
        }

        return $this->page('message', [
            'title' => 'Page not found | Nomara',
            'heading' => 'This page has moved on',
            'body' => 'The link may be old. Every bag we make is on the shop page.',
            'noindex' => true,
        ], 404);
    }
}
