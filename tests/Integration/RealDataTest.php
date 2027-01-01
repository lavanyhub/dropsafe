<?php

declare(strict_types=1);

namespace DropSafe\Tests\Integration;

use DropSafe\App;
use DropSafe\Core\Migrator;
use DropSafe\Service\LateRisk;
use PHPUnit\Framework\TestCase;

/** The real orders load whole and untouched, and PHP gives the same scores as the Python that trained the model. */
final class RealDataTest extends TestCase
{
    public function testRealOrdersLoadAndScoreLikePython(): void
    {
        $root = dirname(__DIR__, 2);
        $app = new App($root, (string) getenv('TEST_DSN'));
        $migrator = new Migrator($app->db, "$root/database/migrations");
        $migrator->dropEverything();
        $migrator->run();
        $app->cache->forget('real-report');
        self::assertFalse($app->real->ready());
        self::assertSame(99441, $app->real->load());

        $expected = json_decode((string) file_get_contents("$root/tests/fakes/late_risk.json"), true);
        self::assertCount(40, $expected);
        foreach ($expected as $e) {
            self::assertEqualsWithDelta($e['score'], (float) $app->db->value('SELECT risk FROM real_orders WHERE id = ?', [$e['id']]), 1e-4);
        }

        $report = $app->real->report();
        self::assertSame('0', (string) $report['all']['backwards']);
        self::assertGreaterThan(0.99, $report['all']['matched'] / $report['all']['priced']);
        self::assertSame(99441, array_sum(array_column($report['daily'], 'orders')));

        // The page says 42%. Work it out again from what the database holds.
        $unseen = (int) $app->db->value('SELECT COUNT(*) FROM real_orders WHERE unseen = 1');
        $tenth = intdiv($unseen, 10);
        $caught = (int) $app->db->value("SELECT SUM(late) FROM (SELECT DATE(delivered) > promised late FROM real_orders WHERE unseen = 1 ORDER BY risk DESC LIMIT $tenth) t");
        $all = (int) $app->db->value('SELECT COUNT(*) FROM real_orders WHERE unseen = 1 AND DATE(delivered) > promised');
        self::assertEqualsWithDelta($app->real->risk->model['final']['This model']['caught'], $caught / $all, 0.005);
        $app->cache->forget('real-report');
    }

    public function testLessTimeAndMoreDistanceMeanMoreRisk(): void
    {
        $risk = new LateRisk(dirname(__DIR__, 2) . '/resources/model.json');
        $parcel = ['placed' => '2018-06-01 10:00:00', 'handed' => '2018-06-04 10:00:00', 'promised' => '2018-06-20', 'km' => 400, 'grams' => 900, 'litres' => 9, 'route_late' => 0.06, 'recent_late' => 0.05];
        $calm = $risk->score(LateRisk::inputs($parcel));
        $rushed = $risk->score(LateRisk::inputs(['promised' => '2018-06-06', 'km' => 2200] + $parcel));
        self::assertGreaterThan($calm, $rushed);
        self::assertGreaterThan($risk->rank($calm), $risk->rank($rushed));
        self::assertLessThan(100, $risk->rank($rushed));
    }
}
