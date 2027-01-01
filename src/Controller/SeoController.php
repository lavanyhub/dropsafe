<?php

declare(strict_types=1);

namespace DropSafe\Controller;

use DropSafe\Core\Response;
use DropSafe\Core\View;

final class SeoController extends Controller
{
    public function sitemap(): Response
    {
        $urls = ['/', '/bags', ...array_map(static fn (string $c): string => "/bags/$c", array_keys($this->app->catalogue->categories())), ...array_map(static fn (array $p): string => "/p/{$p['slug']}", $this->app->catalogue->all())];
        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($urls as $path) {
            $xml .= '<url><loc>' . View::e($this->app->url . $path) . '</loc></url>';
        }

        return Response::text("$xml</urlset>", 'application/xml');
    }

    public function robots(): Response
    {
        if ($this->app->config->get('APP_ENV') === 'staging') {
            return Response::text("User-agent: *\nDisallow: /\n");
        }

        return Response::text(implode("\n", [
            'User-agent: *', 'Disallow: /checkout', 'Disallow: /pay/', 'Disallow: /thank-you/', 'Disallow: /admin',
            'Disallow: /track', 'Disallow: /return', 'Disallow: /join', 'Disallow: /review', 'Disallow: /link/',
            "Sitemap: {$this->app->url}/sitemap.xml", '',
        ]));
    }

    /** Google Merchant Center feed. Availability is read live, so ads stop for sold-out colours. */
    public function feed(): Response
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0" xmlns:g="http://base.google.com/ns/1.0">'
            . '<channel><title>Nomara</title><link>' . View::e($this->app->url) . '</link>'
            . '<description>Travel bags</description>';
        foreach ($this->app->catalogue->all() as $p) {
            $free = $this->app->catalogue->available((int) $p['id']);
            foreach ($p['variants'] as $v) {
                $fields = [
                    'g:id' => $v['sku'],
                    'g:item_group_id' => $p['slug'],
                    'g:title' => "{$p['name']}, {$v['colour']}",
                    'g:description' => $p['description'],
                    'g:link' => "{$this->app->url}/p/{$p['slug']}?v={$v['sku']}",
                    'g:image_link' => "{$this->app->url}/img/{$v['image']}-1200.webp",
                    'g:availability' => $free[(int) $v['id']] > 0 ? 'in_stock' : 'out_of_stock',
                    'g:price' => number_format($v['price'] / 100, 2, '.', '') . ' INR',
                    'g:brand' => 'Nomara',
                    'g:condition' => 'new',
                    'g:color' => $v['colour'],
                    'g:identifier_exists' => 'no',
                ];
                $xml .= '<item>';
                foreach ($fields as $tag => $value) {
                    $xml .= "<$tag>" . View::e($value) . "</$tag>";
                }
                $xml .= '</item>';
            }
        }

        return Response::text("$xml</channel></rss>", 'application/xml');
    }

    /** For the uptime monitor: not just "is PHP alive" but "can we take an order". */
    public function health(): Response
    {
        $db = $this->app->db;
        $checks = [
            'database' => (int) $db->value('SELECT 1') === 1,
            'worker' => !$db->value('SELECT 1 FROM outbox WHERE sent_at IS NULL AND attempts < 6
                AND available_at < UTC_TIMESTAMP() - INTERVAL 15 MINUTE LIMIT 1'),
            'disk' => disk_free_space($this->app->root) > 200_000_000,
        ];
        $ok = !in_array(false, $checks, true);

        return Response::json(['ok' => $ok, 'checks' => $checks], $ok ? 200 : 503);
    }
}
