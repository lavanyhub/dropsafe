<?php

declare(strict_types=1);

namespace DropSafe\Controller;

use DropSafe\Core\Response;
use DropSafe\Service\CheckoutError;
use DropSafe\Service\ImageStore;

/** Products, prices, stock, discount codes, reviews and redirects. */
final class AdminShopController extends AdminController
{
    public function products(): Response
    {
        return $this->guard(fn (): Response => $this->admin('products', 'Products', [
            'products' => $this->app->db->all('SELECT * FROM products ORDER BY sort, id'),
            'variants' => $this->app->db->all('SELECT * FROM variants ORDER BY id'),
        ]));
    }

    public function product(string $slug): Response
    {
        return $this->guard(function (int $admin) use ($slug): Response {
            $new = $slug === 'new';
            $row = $new ? null : $this->app->db->one('SELECT * FROM products WHERE slug = ?', [$slug]);
            if (!$new && $row === null) {
                return Response::redirect('/admin/products');
            }
            $error = '';
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                try {
                    $saved = $this->saveProduct($row, $admin);
                    $this->app->cache->forget('catalogue');
                    $this->app->cache->forget('home_stock');
                    $this->flash('Saved. The shop shows it now.');

                    return Response::redirect("/admin/products/$saved");
                } catch (CheckoutError $e) {
                    $error = $e->getMessage();
                }
            }

            return $this->admin('product', $new ? 'New product' : (string) $row['name'], [
                'row' => $row, 'error' => $error, 'old' => $_POST,
                'variants' => $row === null ? [] : $this->app->db->all('SELECT * FROM variants WHERE product_id = ?', [$row['id']]),
                'ledger' => $row === null ? [] : $this->app->db->all(
                    'SELECT l.*, v.colour FROM stock_ledger l JOIN variants v ON v.id = l.variant_id
                     WHERE v.product_id = ? ORDER BY l.id DESC LIMIT 12',
                    [$row['id']]
                ),
            ], 'products');
        });
    }

    public function coupons(): Response
    {
        return $this->guard(function (int $admin): Response {
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                if (!$this->isOwner($admin)) {
                    return $this->refuse();
                }
                $code = strtoupper($this->post('code'));
                if ($this->post('toggle') !== '') {
                    $code = strtoupper($this->post('toggle'));
                    $this->app->db->run('UPDATE coupons SET active = 1 - active WHERE code = ?', [$code]);
                    $this->flash("$code updated.");
                } else {
                    $kind = $this->post('kind') === 'flat' ? 'flat' : 'percent';
                    $value = (int) $this->post('value');
                    if (preg_match('/^[A-Z0-9]{4,24}$/', $code) !== 1 || $value < 1 || ($kind === 'percent' && $value > 60)) {
                        $this->flash('Use 4 to 24 letters or numbers, and a discount of at most 60%.');

                        return Response::redirect('/admin/coupons');
                    }
                    $limit = (int) $this->post('limit');
                    $this->app->db->run(
                        'INSERT IGNORE INTO coupons (code, kind, value, min_subtotal, prepaid_only, usage_limit) VALUES (?,?,?,?,?,?)',
                        [$code, $kind, $kind === 'flat' ? $value * 100 : $value, max(0, (int) $this->post('min')) * 100,
                            (int) ($this->post('prepaid') === '1'), $limit > 0 ? $limit : null]
                    );
                    $this->flash("$code is live.");
                }
                $this->app->audit->log($admin, 'coupon.change', $code, '', $this->ip());

                return Response::redirect('/admin/coupons');
            }

            return $this->admin('coupons', 'Discount codes', [
                'rows' => $this->app->db->all(
                    "SELECT c.*, COALESCE(SUM(o.total - o.refunded), 0) sales, COALESCE(SUM(o.discount), 0) given FROM coupons c
                     LEFT JOIN orders o ON o.coupon_code = c.code AND o.confirmed_at IS NOT NULL GROUP BY c.code ORDER BY c.code"
                ),
            ]);
        });
    }

    public function reviews(): Response
    {
        return $this->guard(function (int $admin): Response {
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $status = $this->post('do') === 'approve' ? 'approved' : 'rejected';
                $this->app->db->run('UPDATE reviews SET status = ? WHERE id = ?', [$status, (int) $this->post('id')]);
                $this->app->audit->log($admin, "review.$status", $this->post('id'), '', $this->ip());

                return Response::redirect('/admin/reviews');
            }

            return $this->admin('reviews', 'Reviews', ['rows' => $this->app->db->all(
                "SELECT r.*, p.name product FROM reviews r JOIN products p ON p.id = r.product_id
                 ORDER BY r.status = 'pending' DESC, r.id DESC LIMIT 60"
            )]);
        });
    }

    public function redirects(): Response
    {
        return $this->guard(function (int $admin): Response {
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                if (!$this->isOwner($admin)) {
                    return $this->refuse();
                }
                $from = rtrim($this->post('from'), '/');
                $to = $this->post('to');
                // Only paths on this site. Allowing full URLs would let a mistake send buyers to a stranger's page.
                $shape = '#^/(?!/)[A-Za-z0-9._~/%-]{0,180}$#';
                if ($this->post('remove') !== '') {
                    $this->app->db->run('DELETE FROM redirects WHERE from_path = ?', [$this->post('remove')]);
                } elseif (preg_match($shape, $from) === 1 && preg_match($shape, $to) === 1 && $from !== rtrim($to, '/')) {
                    $loop = $this->app->db->value('SELECT 1 FROM redirects WHERE from_path = ?', [rtrim($to, '/')]);
                    if ($loop) {
                        $this->flash('That target is itself redirected. Point straight to the final page.');
                    } else {
                        $this->app->db->run('REPLACE INTO redirects (from_path, to_path) VALUES (?, ?)', [$from, $to]);
                    }
                } else {
                    $this->flash('Both must be paths on this site, such as /old-page and /p/ridge-24.');
                }
                $this->app->audit->log($admin, 'redirect.change', $from, $to, $this->ip());

                return Response::redirect('/admin/redirects');
            }

            return $this->admin('redirects', 'Redirects', [
                'rows' => $this->app->db->all('SELECT * FROM redirects ORDER BY hits DESC, from_path'),
            ]);
        });
    }

    /** @param array<string,mixed>|null $row */
    private function saveProduct(?array $row, int $admin): string
    {
        $name = $this->post('name');
        $slug = $row['slug'] ?? trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
        $specs = [];
        foreach (array_slice(explode("\n", $this->post('specs')), 0, 12) as $line) {
            if (str_contains($line, ':')) {
                [$key, $value] = array_map(trim(...), explode(':', $line, 2));
                $specs[mb_substr($key, 0, 40)] = mb_substr($value, 0, 80);
            }
        }
        $weight = (int) $this->post('weight');
        if (mb_strlen($name) < 3 || strlen($slug) < 3 || mb_strlen($this->post('description')) < 20 || $weight < 1 || $weight > 30000) {
            throw new CheckoutError('Add a name, a description of at least 20 letters, and a weight in grams.');
        }
        $fields = [
            mb_substr($name, 0, 120), mb_substr($this->post('category'), 0, 40), mb_substr($this->post('tagline'), 0, 160),
            $this->post('description'), json_encode((object) $specs, JSON_UNESCAPED_UNICODE), $weight,
            (int) ($this->post('active') === '1'),
        ];
        $upload = $_FILES['image'] ?? null;
        $colour = mb_substr($this->post('new_colour'), 0, 40);
        $sku = strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '-', "$slug-$colour"));
        $image = strtolower($sku);
        if ($colour !== '') {
            if (!is_array($upload) || ($upload['error'] ?? 4) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
                throw new CheckoutError('A new colour needs a picture.');
            }
            if ((int) $this->post('new_price') < 1 || preg_match('/^#[0-9a-f]{6}$/i', $this->post('new_hex')) !== 1) {
                throw new CheckoutError('A new colour needs a price and a colour value such as #2340D9.');
            }
            (new ImageStore($this->app->root . '/public/img'))->save($upload['tmp_name'], $image);
        } elseif ($row === null) {
            throw new CheckoutError('A new product needs its first colour, with a picture.');
        }

        return $this->app->db->transaction(function () use ($row, $slug, $fields, $admin, $colour, $sku, $image): string {
            $db = $this->app->db;
            if ($row === null) {
                if ($db->value('SELECT 1 FROM products WHERE slug = ?', [$slug])) {
                    throw new CheckoutError('A product with this name already exists.');
                }
                $db->run('INSERT INTO products (name, category, tagline, description, specs, weight_g, active, slug, sort)
                    VALUES (?,?,?,?,?,?,?,?,50)', [...$fields, $slug]);
                $productId = (int) $db->pdo->lastInsertId();
            } else {
                $productId = (int) $row['id'];
                $db->run('UPDATE products SET name=?, category=?, tagline=?, description=?, specs=?, weight_g=?, active=?
                    WHERE id=?', [...$fields, $productId]);
            }
            foreach ($db->all('SELECT * FROM variants WHERE product_id = ?', [$productId]) as $v) {
                $id = (int) $v['id'];
                $price = (int) $this->post("price_$id") * 100;
                $stock = (int) $this->post("stock_$id");
                if ($price < 100 || $stock < 0 || $stock > 100000) {
                    throw new CheckoutError("Check the price and stock of {$v['colour']}.");
                }
                $fsn = strtoupper($this->post("fsn_$id"));
                if ($fsn !== '' && preg_match('/^[A-Z0-9]{13,16}$/', $fsn) !== 1) {
                    throw new CheckoutError('A Flipkart product id has 13 to 16 letters and numbers.');
                }
                $db->run('UPDATE variants SET price = ?, flipkart_fsn = ? WHERE id = ?', [$price, $fsn ?: null, $id]);
                if (!$this->app->stock->setOwned($id, $stock)) {
                    throw new CheckoutError("{$v['colour']} has {$v['reserved']} units promised to customers, so stock cannot go below that.");
                }
                if ($price !== (int) $v['price'] || $stock !== (int) $v['stock']) {
                    $this->app->audit->log($admin, 'variant.change', (string) $v['sku'], sprintf(
                        'price %d to %d, stock %d to %d',
                        $v['price'] / 100,
                        $price / 100,
                        $v['stock'],
                        $stock
                    ), $this->ip());
                }
            }
            if ($colour !== '') {
                if ($db->value('SELECT 1 FROM variants WHERE sku = ?', [$sku])) {
                    throw new CheckoutError('That colour already exists.');
                }
                $db->run('INSERT INTO variants (product_id, sku, colour, hex, image, price, stock) VALUES (?,?,?,?,?,?,?)', [
                    $productId, $sku, $colour, $this->post('new_hex'), $image, (int) $this->post('new_price') * 100,
                    max(0, (int) $this->post('new_stock')),
                ]);
                $db->run("INSERT INTO stock_ledger (variant_id, action, qty) VALUES (?, 'opening', ?)", [
                    $db->pdo->lastInsertId(), max(0, (int) $this->post('new_stock')),
                ]);
            }
            $this->app->audit->log($admin, 'product.save', $slug, '', $this->ip());

            return $slug;
        });
    }
}
