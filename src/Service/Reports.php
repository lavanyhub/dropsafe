<?php

declare(strict_types=1);

namespace DropSafe\Service;

use DropSafe\Core\Database;

/** Every number in the control room comes from here, and only from here. */
final class Reports
{
    private const SOLD = "confirmed_at IS NOT NULL AND status NOT IN ('refund_due', 'refunded', 'cancelled', 'rto', 'returned')";
    /** Google's limits for a good score, judged at the 75th percentile of visits. */
    public const VITALS = ['LCP' => 2500, 'INP' => 200, 'CLS' => 0.1];

    public function __construct(private readonly Database $db, private readonly int $leadTimeDays = 49)
    {
    }

    /** @return list<array{day:string,sales:int,orders:int}> */
    public function daily(int $days): array
    {
        $rows = array_column($this->db->all(
            'SELECT DATE(confirmed_at) day, SUM(total - refunded) sales, COUNT(*) orders FROM orders WHERE ' . self::SOLD
            . ' AND confirmed_at >= UTC_DATE() - INTERVAL ? DAY GROUP BY day',
            [$days - 1]
        ), null, 'day');
        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $day = gmdate('Y-m-d', time() - $i * 86400);
            $out[] = ['day' => $day, 'sales' => (int) ($rows[$day]['sales'] ?? 0), 'orders' => (int) ($rows[$day]['orders'] ?? 0)];
        }

        return $out;
    }

    /** @return array<string,mixed> this period next to the one before it */
    public function headline(int $days): array
    {
        $sum = fn (int $from, int $to): array => $this->db->one(
            "SELECT COALESCE(SUM(total - refunded), 0) sales, COUNT(*) orders, COALESCE(SUM(payment_method = 'cod'), 0) cod
             FROM orders WHERE " . self::SOLD . '
             AND confirmed_at >= UTC_TIMESTAMP() - INTERVAL ? DAY AND confirmed_at < UTC_TIMESTAMP() - INTERVAL ? DAY',
            [$from, $to]
        );
        $now = $this->db->one(
            "SELECT COALESCE(SUM(total - refunded), 0) sales, COUNT(*) orders, COALESCE(SUM(payment_method = 'cod'), 0) cod
             FROM orders WHERE " . self::SOLD . ' AND confirmed_at >= UTC_TIMESTAMP() - INTERVAL ? DAY',
            [$days]
        );
        $before = $sum(2 * $days, $days);

        return [
            'sales' => (int) $now['sales'], 'orders' => (int) $now['orders'], 'cod' => (int) $now['cod'],
            'average' => $now['orders'] > 0 ? intdiv((int) $now['sales'], (int) $now['orders']) : 0,
            'change' => $before['sales'] > 0 ? $now['sales'] / $before['sales'] - 1 : null,
        ];
    }

    /** @return list<array{label:string,hits:int}> */
    public function funnel(int $days): array
    {
        $rows = array_column($this->db->all(
            'SELECT step, SUM(hits) hits FROM funnel_daily WHERE day > UTC_DATE() - INTERVAL ? DAY GROUP BY step',
            [$days]
        ), 'hits', 'step');

        return array_map(
            static fn (string $step, string $label): array => ['label' => $label, 'hits' => (int) ($rows[$step] ?? 0)],
            ['view', 'add', 'checkout', 'order'],
            ['Viewed a bag', 'Added to bag', 'Opened checkout', 'Ordered']
        );
    }

    /** @return list<array<string,mixed>> */
    public function sources(int $days): array
    {
        return $this->db->all(
            "SELECT CASE WHEN channel <> 'site' THEN CONCAT(UPPER(LEFT(channel, 1)), SUBSTRING(channel, 2)) ELSE COALESCE(utm_source, 'direct') END source,
             COUNT(*) orders, SUM(total - refunded) sales FROM orders
             WHERE " . self::SOLD . ' AND confirmed_at >= UTC_TIMESTAMP() - INTERVAL ? DAY GROUP BY source ORDER BY sales DESC',
            [$days]
        );
    }

    /** Stock with its runway: how many days it lasts at the speed of the last 14 days.
     *  @return list<array<string,mixed>> */
    public function stock(): array
    {
        $rows = $this->db->all(
            "SELECT v.id, v.sku, v.colour, v.hex, v.image, p.name, p.slug, v.price, v.stock, v.reserved,
             COALESCE((SELECT SUM(i.qty) FROM order_items i JOIN orders o ON o.id = i.order_id WHERE i.variant_id = v.id
               AND o.confirmed_at >= UTC_TIMESTAMP() - INTERVAL 14 DAY
               AND o.status NOT IN ('refunded', 'refund_due', 'cancelled', 'rto', 'returned')), 0) sold14
             FROM variants v JOIN products p ON p.id = v.product_id WHERE p.active = 1 ORDER BY v.id"
        );
        foreach ($rows as &$row) {
            $free = (int) $row['stock'] - (int) $row['reserved'];
            $perDay = $row['sold14'] / 14;
            $row['free'] = $free;
            $row['days'] = $perDay > 0 ? (int) floor($free / $perDay) : null;
            // Enough to cover the wait for the next shipment plus two weeks of sales.
            $row['suggest'] = $perDay > 0 && ($row['days'] ?? 0) < $this->leadTimeDays
                ? (int) (ceil(($perDay * ($this->leadTimeDays + 14) - $free) / 10) * 10) : 0;
        }
        unset($row);
        usort($rows, static fn (array $a, array $b): int => [$a['free'] > 0, $a['days'] ?? 9999] <=> [$b['free'] > 0, $b['days'] ?? 9999]);

        return $rows;
    }

    /** Parcels between our door and the customer's, by city.
     *  @return list<array{city:string,count:int,parcels:list<array{id:string,state:string}>}> */
    public function road(): array
    {
        $rows = $this->db->all(
            "SELECT o.public_id id, o.city, IF(s.retry_on IS NOT NULL AND s.state = 'ndr', 'retry', s.state) state FROM shipments s
             JOIN orders o ON o.id = s.order_id WHERE o.city <> '' AND (s.state NOT IN ('delivered', 'rto')
             OR o.delivered_at > UTC_TIMESTAMP() - INTERVAL 2 DAY) ORDER BY o.id DESC LIMIT 120"
        );
        $cities = [];
        foreach ($rows as $row) {
            $cities[$row['city']][] = ['id' => $row['id'], 'state' => $row['state']];
        }
        uasort($cities, static fn (array $a, array $b): int => count($b) <=> count($a));

        return array_map(
            static fn (string $city, array $parcels): array => ['city' => $city, 'count' => count($parcels), 'parcels' => array_slice($parcels, 0, 14)],
            array_slice(array_keys($cities), 0, 8),
            array_slice(array_values($cities), 0, 8)
        );
    }

    /** @return array<string,array<string,array{value:float,visits:int,ok:bool}>> */
    public function vitals(): array
    {
        $out = [];
        foreach (array_keys(self::VITALS) as $metric) {
            foreach (['mobile', 'desktop'] as $device) {
                $values = array_map(floatval(...), array_column($this->db->all(
                    'SELECT value FROM web_vitals WHERE metric = ? AND device = ?
                     AND created_at > UTC_TIMESTAMP() - INTERVAL 28 DAY ORDER BY value LIMIT 20000',
                    [$metric, $device]
                ), 'value'));
                $n = count($values);
                $p75 = $n > 0 ? $values[(int) ceil($n * .75) - 1] : 0.0;
                $out[$metric][$device] = ['value' => $p75, 'visits' => $n, 'ok' => $p75 <= self::VITALS[$metric]];
            }
        }

        return $out;
    }

    /** What a person should look at first, in order.
     *  @return list<array{title:string,detail:string,href:string}> */
    public function attention(): array
    {
        $list = [];
        $count = fn (string $sql): int => (int) $this->db->value($sql);
        $add = static function (int $n, string $one, string $many, string $detail, string $href) use (&$list): void {
            if ($n > 0) {
                $list[] = ['title' => $n . ' ' . ($n === 1 ? $one : $many), 'detail' => $detail, 'href' => $href];
            }
        };
        $add(
            $count("SELECT COUNT(*) FROM orders WHERE status = 'confirmed' AND confirmed_at < UTC_TIMESTAMP() - INTERVAL 2 DAY"),
            'order is late to ship',
            'orders are late to ship',
            'Confirmed over 2 days ago',
            '/admin/orders?status=confirmed'
        );
        $add(
            $count("SELECT COUNT(*) FROM orders WHERE status = 'cod_verify'"),
            'COD order needs a yes',
            'COD orders need a yes',
            'Flagged as likely to be refused',
            '/admin/orders?status=cod_verify'
        );
        $add(
            $count("SELECT COUNT(*) FROM shipments WHERE state = 'ndr'"),
            'parcel could not be delivered',
            'parcels could not be delivered',
            'Call before the next attempt',
            '/admin/orders?status=shipped'
        );
        $add(
            $count("SELECT COUNT(*) FROM shipments WHERE state = 'lost'"),
            'parcel was lost or damaged',
            'parcels were lost or damaged',
            'Claim from the courier and make it right',
            '/admin/orders?status=shipped'
        );
        $add(
            $count("SELECT COUNT(*) FROM returns WHERE status IN ('requested', 'arrived')"),
            'return needs a decision',
            'returns need a decision',
            'Approve the pickup, or check the bag and refund',
            '/admin/returns'
        );
        $add(
            $count('SELECT COUNT(*) FROM variants WHERE stock - reserved <= 0'),
            'colour is sold out',
            'colours are sold out',
            'Ads for it stop through the product feed',
            '/admin/products'
        );
        $add(
            $count('SELECT COUNT(*) FROM outbox WHERE sent_at IS NULL AND attempts >= 6'),
            'message failed for good',
            'messages failed for good',
            'Check the email and WhatsApp settings',
            '/admin/settings'
        );
        $add(
            $count("SELECT COUNT(*) FROM reviews WHERE status = 'pending'"),
            'review is waiting',
            'reviews are waiting',
            'Read before it goes public',
            '/admin/reviews'
        );

        return $list;
    }
}
