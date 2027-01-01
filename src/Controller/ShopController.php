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
            'reviews' => $this->app->db->all("SELECT r.body, r.rating, r.name, p.name product, p.slug, MIN(v.image) image FROM reviews r
                JOIN products p ON p.id = r.product_id JOIN order_items i ON i.order_id = r.order_id
                JOIN variants v ON v.id = i.variant_id AND v.product_id = p.id WHERE r.status = 'approved'
                GROUP BY r.id ORDER BY r.rating DESC, r.id DESC LIMIT 12"),
        ]);
    }

    /** Every bag, or one kind. Filtered views are for people, so search engines are pointed at the plain page. */
    public function bags(string $category = ''): Response
    {
        $categories = $this->app->catalogue->categories();
        if ($category !== '' && !isset($categories[$category])) {
            return $this->notFound();
        }
        $colours = $this->app->catalogue->colours();
        $filter = [
            'q' => mb_substr($this->query('q'), 0, 60), 'category' => $category,
            'colour' => in_array($this->query('colour'), $colours, true) ? $this->query('colour') : '',
            'max' => max(0, min(100000, (int) $this->query('max'))), 'stock' => $this->query('stock') === '1',
            'sort' => in_array($this->query('sort'), ['low', 'high'], true) ? $this->query('sort') : '',
        ];
        $products = $this->app->catalogue->search($filter);
        $name = $categories[$category] ?? 'All bags';
        $items = array_map(fn (array $p, int $i): array => $this->ga4Item($p['shown'] + ['name' => $p['name'], 'category' => $p['category']])
            + ['index' => $i], $products, array_keys($products));
        $filtered = $filter['q'] . $filter['colour'] . $filter['sort'] !== '' || $filter['max'] > 0 || $filter['stock'];

        return $this->page('bags', [
            'title' => "$name with live stock | Nomara",
            'description' => "$name for work and travel. See what is in stock right now, in every colour. Free shipping on orders of ₹1,499 and above.",
            'canonical' => $category === '' ? '/bags' : "/bags/$category",
            'noindex' => $filtered,
            'heading' => $name, 'category' => $category, 'categories' => $categories, 'colours' => $colours,
            'filter' => $filter, 'filtered' => $filtered, 'products' => $products,
            'event' => $products === [] ? null : ['event' => 'view_item_list', 'search_term' => $filter['q'],
                'ecommerce' => ['item_list_id' => $category ?: 'all', 'item_list_name' => $name, 'items' => $items]],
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
