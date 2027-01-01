<?php

declare(strict_types=1);

namespace DropSafe\Service;

use DropSafe\Core\Database;

/** Post ideas made only from things that are true today. Each one carries a tracked link and the facts to use. */
final class ContentIdeas
{
    public function __construct(private readonly Database $db, private readonly string $url)
    {
    }

    /** @return list<array{key:string,title:string,channel:string,format:string,facts:string,link:string,image:string}> */
    public function all(): array
    {
        $week = gmdate('o-\WW');
        $ideas = [];
        foreach (
            $this->db->all("SELECT p.name, p.slug, v.sku, v.colour, v.image, v.stock - v.reserved free FROM variants v
                JOIN products p ON p.id = v.product_id WHERE p.active = 1 AND v.stock - v.reserved BETWEEN 1 AND 8 ORDER BY free LIMIT 3") as $v
        ) {
            $ideas[] = $this->idea("last:$week:{$v['sku']}", "{$v['name']} in {$v['colour']}: {$v['free']} left", 'Instagram Stories', 'Still with a countdown', "Live stock is {$v['free']}. Check the number again before posting.", $v);
        }
        foreach (
            $this->db->all("SELECT p.name, p.slug, v.sku, v.colour, v.image, SUM(l.qty) qty, MAX(l.id) id FROM stock_ledger l
                JOIN variants v ON v.id = l.variant_id JOIN products p ON p.id = v.product_id
                WHERE l.action = 'adjust' AND l.qty >= 10 AND l.created_at > UTC_TIMESTAMP() - INTERVAL 3 DAY AND p.active = 1
                GROUP BY v.id LIMIT 3") as $v
        ) {
            $ideas[] = $this->idea("back:{$v['id']}", "{$v['name']} in {$v['colour']} is back", 'Instagram Reels', 'Unboxing, 12 seconds', "{$v['qty']} units came in.", $v);
        }
        foreach (
            $this->db->all("SELECT r.id, r.body, r.name buyer, r.rating, p.name, p.slug, v.sku, v.colour, v.image FROM reviews r
                JOIN products p ON p.id = r.product_id JOIN order_items i ON i.order_id = r.order_id
                JOIN variants v ON v.id = i.variant_id AND v.product_id = p.id
                WHERE r.status = 'approved' AND r.rating = 5 AND r.created_at > UTC_TIMESTAMP() - INTERVAL 14 DAY ORDER BY r.id DESC LIMIT 2") as $v
        ) {
            $ideas[] = $this->idea("review:{$v['id']}", "What {$v['buyer']} said about the {$v['name']}", 'Pinterest', 'Quote card', "Ask {$v['buyer']} before using the name. \"{$v['body']}\"", $v);
        }
        $best = $this->db->one("SELECT p.name, p.slug, v.sku, v.colour, v.image, SUM(i.qty) sold FROM order_items i
            JOIN orders o ON o.id = i.order_id JOIN variants v ON v.id = i.variant_id JOIN products p ON p.id = v.product_id
            WHERE o.confirmed_at > UTC_TIMESTAMP() - INTERVAL 7 DAY AND o.status NOT IN ('cancelled', 'refunded', 'refund_due', 'rto', 'returned')
            AND p.active = 1 GROUP BY v.id ORDER BY sold DESC, v.id LIMIT 1");
        if ($best !== null) {
            $ideas[] = $this->idea("best:$week", "This week's favourite: {$best['name']} in {$best['colour']}", 'YouTube Shorts', 'Pack with me, 20 seconds', "{$best['sold']} sold in 7 days.", $best);
        }

        return $ideas;
    }

    /** @param array<string,mixed> $v
     *  @return array{key:string,title:string,channel:string,format:string,facts:string,link:string,image:string} */
    private function idea(string $key, string $title, string $channel, string $format, string $facts, array $v): array
    {
        $tags = http_build_query([
            'v' => $v['sku'], 'utm_source' => strtolower(strtok($channel, ' ')), 'utm_medium' => 'social', 'utm_campaign' => strtok($key, ':'),
        ]);

        return compact('key', 'title', 'channel', 'format', 'facts')
            + ['link' => "$this->url/p/{$v['slug']}?$tags", 'image' => "$this->url/img/{$v['image']}-1200.webp"];
    }
}
