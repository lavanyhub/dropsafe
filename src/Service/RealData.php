<?php

declare(strict_types=1);

namespace DropSafe\Service;

use DropSafe\Core\Cache;
use DropSafe\Core\Database;

/** Real orders published by Olist (Brazil, 2016 to 2018). They never mix with the shop's own orders. */
final class RealData
{
    public const STATES = ['AC' => 'Acre', 'AL' => 'Alagoas', 'AM' => 'Amazonas', 'AP' => 'Amapá', 'BA' => 'Bahia', 'CE' => 'Ceará', 'DF' => 'Distrito Federal',
        'ES' => 'Espírito Santo', 'GO' => 'Goiás', 'MA' => 'Maranhão', 'MG' => 'Minas Gerais', 'MS' => 'Mato Grosso do Sul', 'MT' => 'Mato Grosso', 'PA' => 'Pará',
        'PB' => 'Paraíba', 'PE' => 'Pernambuco', 'PI' => 'Piauí', 'PR' => 'Paraná', 'RJ' => 'Rio de Janeiro', 'RN' => 'Rio Grande do Norte', 'RO' => 'Rondônia',
        'RR' => 'Roraima', 'RS' => 'Rio Grande do Sul', 'SC' => 'Santa Catarina', 'SE' => 'Sergipe', 'SP' => 'São Paulo', 'TO' => 'Tocantins'];

    private const DONE = "status = 'delivered' AND delivered IS NOT NULL";

    public function __construct(
        private readonly Database $db,
        private readonly Cache $cache,
        public readonly LateRisk $risk,
        private readonly string $root
    ) {
    }

    /** @return array<string,mixed> where the files came from, and the fingerprint of each one */
    public function source(): array
    {
        return json_decode((string) file_get_contents("$this->root/resources/real_data.json"), true, 16, JSON_THROW_ON_ERROR);
    }

    /** @return array<string,mixed> */
    public function speed(): array
    {
        return json_decode((string) file_get_contents("$this->root/resources/speed.json"), true, 16, JSON_THROW_ON_ERROR);
    }

    /** Loads the packed orders, and refuses a file whose fingerprint is not the one on record. */
    public function load(): int
    {
        $file = "$this->root/database/real/orders.csv.gz";
        if (!hash_equals((string) $this->source()['packed'], (string) hash_file('sha256', $file))) {
            throw new \RuntimeException('The real orders file is not the one on record, so nothing was loaded.');
        }
        $in = fopen("compress.zlib://$file", 'r');
        $names = fgetcsv($in, null, ',', '"', '');
        $names[] = 'risk';
        $batch = [];
        $count = 0;
        $this->db->run('DELETE FROM real_orders');
        $save = function (array $rows) use ($names): void {
            $marks = implode(',', array_fill(0, count($rows), '(' . rtrim(str_repeat('?,', count($names)), ',') . ')'));
            $this->db->run('INSERT INTO real_orders (' . implode(',', $names) . ") VALUES $marks", array_merge(...$rows));
        };
        while (($row = fgetcsv($in, null, ',', '"', '')) !== false) {
            $row = array_map(static fn (string $v): ?string => $v === '' ? null : $v, $row);
            $row[] = null;
            $order = array_combine($names, $row);
            if ((int) $order['unseen'] === 1) {
                $row[count($row) - 1] = $this->risk->score(LateRisk::inputs($order));
            }
            $batch[] = $row;
            $count++;
            if (count($batch) === 500) {
                $save($batch);
                $batch = [];
            }
        }
        if ($batch !== []) {
            $save($batch);
        }
        $this->cache->forget('real-report');

        return $count;
    }

    public function ready(): bool
    {
        return $this->db->value('SELECT 1 FROM real_orders LIMIT 1') !== false;
    }

    /** @return array<string,mixed> everything the page draws. The orders never change, so it is worked out once a day. */
    public function report(): array
    {
        return $this->cache->remember('real-report', 86400, function (): array {
            $late = self::DONE . ' AND DATE(delivered) > promised';
            $one = $this->db->one('SELECT COUNT(*) orders, SUM(paid) paid, COUNT(DISTINCT state) states, MIN(placed) first, MAX(placed) last,
                SUM(price IS NOT NULL AND paid IS NOT NULL) priced, SUM(ABS(CAST(paid AS SIGNED) - CAST(price AS SIGNED) - CAST(freight AS SIGNED)) <= 1) matched,
                SUM(' . self::DONE . ") done, SUM($late) late, SUM(" . self::DONE . ' AND delivered < placed) backwards FROM real_orders');

            return [
                'all' => $one,
                'daily' => $this->db->all('SELECT DATE(placed) day, COUNT(*) orders, SUM(paid) sales FROM real_orders GROUP BY day ORDER BY day'),
                'stars' => $this->db->all("SELECT stars, SUM($late) late, SUM(" . self::DONE . " AND NOT (DATE(delivered) > promised)) good
                    FROM real_orders WHERE stars IS NOT NULL AND " . self::DONE . ' GROUP BY stars ORDER BY stars DESC'),
                'states' => $this->db->all('SELECT state, COUNT(*) parcels, SUM(DATE(delivered) > promised) late FROM real_orders WHERE ' . self::DONE
                    . ' GROUP BY state HAVING COUNT(*) >= 500 ORDER BY SUM(DATE(delivered) > promised) / COUNT(*) DESC LIMIT 8'),
                'kinds' => $this->db->all('SELECT category, COUNT(*) orders, SUM(price) sales FROM real_orders WHERE category IS NOT NULL GROUP BY category ORDER BY sales DESC LIMIT 6'),
            ];
        });
    }

    /** @return list<array<string,mixed>> the parcels the model worried about most, in months it never saw, with what really happened */
    public function riskiest(int $limit = 12): array
    {
        return $this->db->all("SELECT id, state, seller_state, category, km, handed, promised, delivered, risk, stars, DATE(delivered) > promised late,
            DATEDIFF(delivered, promised) days FROM real_orders WHERE unseen = 1 ORDER BY risk DESC, id LIMIT $limit");
    }
}
