<?php

declare(strict_types=1);

namespace DropSafe\Service;

use DropSafe\Core\Database;

final class Experiment
{
    public function __construct(private readonly Database $db)
    {
    }

    /** Same visitor, same arm, every time, with no cookie needed beyond the visitor id. */
    public static function arm(string $name, string $visitor): string
    {
        return hexdec(substr(hash('sha256', "$name|$visitor"), 0, 8)) % 2 === 0 ? 'A' : 'B';
    }

    public function expose(string $name, string $visitor): string
    {
        $arm = self::arm($name, $visitor);
        $this->db->run(
            'INSERT IGNORE INTO exposures (experiment, visitor_id, arm) VALUES (?, ?, ?)',
            [$name, $visitor, $arm]
        );

        return $arm;
    }

    /** @return array<string,mixed> */
    public function result(string $name): array
    {
        $rows = $this->db->all(
            "SELECT e.arm, COUNT(*) n, COUNT(o.visitor_id) buyers FROM exposures e
             LEFT JOIN (SELECT DISTINCT visitor_id FROM orders WHERE confirmed_at IS NOT NULL) o
             ON o.visitor_id = e.visitor_id WHERE e.experiment = ? GROUP BY e.arm ORDER BY e.arm",
            [$name]
        );
        $by = array_column($rows, null, 'arm') + ['A' => ['n' => 0, 'buyers' => 0], 'B' => ['n' => 0, 'buyers' => 0]];

        return self::compare(
            (int) $by['A']['buyers'],
            (int) $by['A']['n'],
            (int) $by['B']['buyers'],
            (int) $by['B']['n']
        );
    }

    /** Two-proportion z-test, two-sided.
     *  @return array<string,mixed> */
    public static function compare(int $a, int $na, int $b, int $nb): array
    {
        $ra = $na > 0 ? $a / $na : 0.0;
        $rb = $nb > 0 ? $b / $nb : 0.0;
        $pool = $na + $nb > 0 ? ($a + $b) / ($na + $nb) : 0.0;
        $se = $na > 0 && $nb > 0 ? sqrt($pool * (1 - $pool) * (1 / $na + 1 / $nb)) : 0.0;
        $z = $se > 0 ? ($rb - $ra) / $se : 0.0;

        return [
            'a' => ['n' => $na, 'buyers' => $a, 'rate' => $ra],
            'b' => ['n' => $nb, 'buyers' => $b, 'rate' => $rb],
            'z' => $z,
            'p' => self::twoSidedP($z),
        ];
    }

    private static function twoSidedP(float $z): float
    {
        // Abramowitz and Stegun 26.2.17, accurate to about 1e-7.
        $x = abs($z);
        $t = 1 / (1 + 0.2316419 * $x);
        $poly = $t * (0.319381530 + $t * (-0.356563782 + $t * (1.781477937
            + $t * (-1.821255978 + $t * 1.330274429))));

        return min(1.0, 2 * exp(-$x * $x / 2) / sqrt(2 * M_PI) * $poly);
    }
}
