<?php

declare(strict_types=1);

namespace DropSafe\Controller;

use DropSafe\Core\Response;
use DropSafe\Core\View;

final class SeoController extends Controller
{
    public function sitemap(): Response
    {
        $urls = ['/', ...array_map(static fn (array $p): string => "/p/{$p['slug']}", $this->app->catalogue->all())];
        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($urls as $path) {
            $xml .= '<url><loc>' . View::e($this->app->url . $path) . '</loc></url>';
        }

        return Response::text("$xml</urlset>", 'application/xml');
    }

    public function robots(): Response
    {
        return Response::text(implode("\n", [
            'User-agent: *', 'Disallow: /checkout', 'Disallow: /pay/', 'Disallow: /thank-you/', 'Disallow: /admin',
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

    public function health(): Response
    {
        return Response::json(['ok' => (int) $this->app->db->value('SELECT 1') === 1]);
    }
}
