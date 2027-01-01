<?php

declare(strict_types=1);

namespace DropSafe\Service;

use DropSafe\Core\Cache;
use DropSafe\Core\Database;

final class Catalogue
{
    public function __construct(private readonly Database $db, private readonly Cache $cache)
    {
    }

    /** Names, prices and images are cached for a minute. Stock never is.
     *  @return list<array<string,mixed>> */
    public function all(): array
    {
        return $this->cache->remember('catalogue', 60, function (): array {
            $products = $this->db->all('SELECT * FROM products WHERE active = 1 ORDER BY sort, id');
            $variants = $this->db->all('SELECT id, product_id, sku, colour, hex, image, price FROM variants ORDER BY id');

            return array_values(array_filter(array_map(static function (array $p) use ($variants): array {
                $p['specs'] = json_decode((string) $p['specs'], true);
                $p['variants'] = array_values(array_filter(
                    $variants,
                    static fn (array $v): bool => $v['product_id'] === $p['id']
                ));

                return $p;
            }, $products), static fn (array $p): bool => $p['variants'] !== []));
        });
    }

    /** @return array<string,string> slug => name */
    public function categories(): array
    {
        $names = array_unique(array_column($this->all(), 'category'));

        return array_combine(array_map(self::slug(...), $names), $names);
    }

    /** @return list<string> */
    public function colours(): array
    {
        $names = array_unique(array_merge(...array_map(static fn (array $p): array => array_column($p['variants'], 'colour'), $this->all())));
        sort($names);

        return $names;
    }

    /**
     * Search and filters. MySQL's full-text index finds the words, and every word must match.
     *
     * @param array{q:string,category:string,colour:string,max:int,stock:bool,sort:string} $filter
     * @return list<array<string,mixed>> products, each with the colour to show first and the units left
     */
    public function search(array $filter): array
    {
        $where = ['p.active = 1'];
        $args = [];
        // Letters and digits only, so the operators of full-text search cannot be typed in.
        $words = array_slice(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($filter['q']), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 6);
        foreach ($words as $word) {
            $stem = mb_strlen($word) > 4 && str_ends_with($word, 's') ? mb_substr($word, 0, -1) : $word; // "backpacks" finds "backpack"
            $where[] = '(MATCH (p.name, p.category, p.tagline, p.description) AGAINST (? IN BOOLEAN MODE) OR v.colour LIKE ? OR p.name LIKE ?)';
            array_push($args, "+$stem*", "$stem%", "%$stem%");
        }
        $categories = $this->categories();
        foreach (
            [['p.category = ?', $categories[$filter['category']] ?? ''], ['v.colour = ?', $filter['colour']],
                ['v.price <= ?', $filter['max'] > 0 ? $filter['max'] * 100 : '']] as [$rule, $value]
        ) {
            if ($value !== '') {
                $where[] = $rule;
                $args[] = $value;
            }
        }
        if ($filter['stock']) {
            $where[] = 'v.stock - v.reserved > 0';
        }
        $rows = $this->db->all('SELECT v.id, v.product_id, v.stock - v.reserved AS free FROM variants v JOIN products p ON p.id = v.product_id
            WHERE ' . implode(' AND ', $where) . ' ORDER BY v.id', $args);
        $hits = [];
        foreach ($rows as $row) {
            $hits[(int) $row['product_id']][(int) $row['id']] = (int) $row['free'];
        }
        $found = [];
        foreach ($this->all() as $p) {
            $free = $hits[(int) $p['id']] ?? [];
            if ($free === []) {
                continue;
            }
            $colours = array_values(array_filter($p['variants'], static fn (array $v): bool => isset($free[(int) $v['id']])));
            usort($colours, static fn (array $a, array $b): int => ($free[(int) $b['id']] > 0) <=> ($free[(int) $a['id']] > 0));
            $found[] = $p + ['shown' => $colours[0], 'left' => array_sum($free)];
        }
        $way = ['low' => 1, 'high' => -1][$filter['sort']] ?? 0;
        if ($way !== 0) {
            usort($found, static fn (array $a, array $b): int => $way * ($a['shown']['price'] <=> $b['shown']['price']));
        }

        return $found;
    }

    public static function slug(string $name): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
    }

    /** @return array<string,mixed>|null */
    public function find(string $slug): ?array
    {
        foreach ($this->all() as $product) {
            if ($product['slug'] === $slug) {
                return $product;
            }
        }

        return null;
    }

    /** @return array<int,int> variant id => units that can be sold right now */
    public function available(int $productId): array
    {
        $rows = $this->db->all('SELECT id, stock - reserved AS free FROM variants WHERE product_id = ?', [$productId]);

        return array_map(intval(...), array_column($rows, 'free', 'id'));
    }

    /** @return array{count:int,average:float} */
    public function rating(int $productId): array
    {
        $row = $this->db->one('SELECT COUNT(*) c, COALESCE(AVG(rating), 0) a FROM reviews
             WHERE product_id = ? AND status = \'approved\'', [$productId]);

        return ['count' => (int) $row['c'], 'average' => round((float) $row['a'], 1)];
    }

    /** @return list<array<string,mixed>> */
    public function reviews(int $productId): array
    {
        return $this->db->all(
            "SELECT name, rating, body, created_at FROM reviews WHERE product_id = ? AND status = 'approved'
             ORDER BY id DESC LIMIT 12",
            [$productId]
        );
    }

    /** @param array<int,int> $cart
     *  @return list<array<string,mixed>> */
    public function cartLines(array $cart): array
    {
        if ($cart === []) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($cart), '?'));
        $rows = $this->db->all(
            "SELECT v.id, v.sku, v.colour, v.image, v.price, v.stock - v.reserved AS free, p.weight_g, p.name, p.slug, p.category
             FROM variants v JOIN products p ON p.id = v.product_id WHERE p.active = 1 AND v.id IN ($marks) ORDER BY v.id",
            array_keys($cart)
        );

        return array_map(static fn (array $r): array => $r + ['qty' => $cart[(int) $r['id']]], $rows);
    }
}
