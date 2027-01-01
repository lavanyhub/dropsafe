<?php

declare(strict_types=1);

namespace DropSafe\Tests\Integration;

use DropSafe\App;
use DropSafe\Core\Migrator;
use PHPUnit\Framework\TestCase;

/** Payment links, Amazon, the agent, permission rules and customer self-service. */
final class GrowthTest extends TestCase
{
    private App $app;

    protected function setUp(): void
    {
        $this->app = new App(dirname(__DIR__, 2), (string) getenv('TEST_DSN'));
        $migrator = new Migrator($this->app->db, dirname(__DIR__, 2) . '/database/migrations');
        $migrator->dropEverything();
        self::assertCount(5, $migrator->run());
        self::assertSame([], $migrator->run(), 'Running twice must change nothing');
        $this->app->db->pdo->exec("INSERT INTO products (slug,name,category,tagline,description,specs,weight_g)
            VALUES ('t','Test bag','Bags','-','-','{}',500)");
        $this->app->db->pdo->exec("INSERT INTO variants (product_id,sku,colour,hex,image,price,stock)
            VALUES (1,'T1','-','#000000','-',149900,5)");
        $this->app->db->pdo->exec("INSERT INTO admins (email, password_hash) VALUES ('a@example.com', 'x')");
    }

    /** @param array<string,mixed> $context
     *  @return array<string,mixed> */
    private function place(string $method, array $context = []): array
    {
        return $this->app->orders->place([1 => 1], [
            'name' => 'Asha Rao', 'email' => 'a@example.com', 'phone' => '9876543210',
            'address' => '14, Lake View Road, Hyderabad', 'pincode' => '500081',
        ], $method, null, $context);
    }

    /** @return array<string,mixed> */
    private function order(array $order): array
    {
        return $this->app->orders->byId((int) $order['id']);
    }

    private function outbox(string $topic): int
    {
        return (int) $this->app->db->value('SELECT COUNT(*) FROM outbox WHERE topic = ?', [$topic]);
    }

    public function testTheSameClickTwiceMakesOneOrder(): void
    {
        $first = $this->place('prepaid', ['idempotency_key' => str_repeat('a', 32)]);
        $second = $this->place('prepaid', ['idempotency_key' => str_repeat('a', 32)]);
        self::assertSame($first['id'], $second['id']);
        self::assertSame(1, (int) $this->app->db->value('SELECT reserved FROM variants'));
    }

    public function testPaymentLinkTurnsCodIntoPrepaidOnce(): void
    {
        $cod = $this->place('cod');
        self::assertNotSame('', $this->app->orders->sendPaymentLink((int) $cod['id'], 'https://x.test'));
        $link = (string) $this->order($cod)['payment_link_id'];
        self::assertSame('amount_mismatch', $this->app->orders->markLinkPaid($link, 'pay_1', 5));
        self::assertSame('confirmed', $this->app->orders->markLinkPaid($link, 'pay_1', 149900));
        self::assertSame('already_done', $this->app->orders->markLinkPaid($link, 'pay_1', 149900));
        self::assertSame('duplicate_payment_refunded', $this->app->orders->markLinkPaid($link, 'pay_2', 149900));
        self::assertSame('prepaid', $this->order($cod)['payment_method']);
        self::assertSame('', $this->app->orders->sendPaymentLink((int) $cod['id'], 'https://x.test'));
    }

    public function testCancelGivesBackStockAndMoney(): void
    {
        $order = $this->place('prepaid');
        $this->app->orders->markPaid($order['gateway_order_id'], 'pay_1', 149900);
        self::assertTrue($this->app->orders->cancel((int) $order['id']));
        self::assertFalse($this->app->orders->cancel((int) $order['id']));
        $this->app->outbox->work($this->app->outboxHandlers());
        self::assertSame('refunded', $this->order($order)['status']);
        self::assertSame(0, (int) $this->app->db->value('SELECT reserved FROM variants'));
    }

    public function testAdPlatformsHearNothingWithoutConsent(): void
    {
        $this->place('cod');
        self::assertSame(0, $this->outbox('capi_purchase') + $this->outbox('ga4_purchase'));
        $this->place('cod', ['consent' => 1]);
        self::assertSame(2, $this->outbox('capi_purchase') + $this->outbox('ga4_purchase'));
    }

    public function testReminderEmailNeedsPermissionAndRespectsUnsubscribe(): void
    {
        $yes = $this->order($this->place('cod', ['marketing_ok' => 1]));
        $no = $this->order($this->place('cod'));
        self::assertSame('skipped: no permission', $this->app->emails->send('abandoned_cart', $no, []));
        self::assertSame('sent', $this->app->emails->send('abandoned_cart', $yes, []));
        $this->app->emails->unsubscribe('A@Example.com');
        self::assertSame('skipped: no permission', $this->app->emails->send('abandoned_cart', $yes, []));
        self::assertSame('sent', $this->app->emails->send('shipped', $yes, []), 'Order updates still go out');
    }

    public function testAmazonAndSiteShareOnePoolOfStock(): void
    {
        self::assertSame('imported', $this->app->orders->importMarketplace('403-1', ['T1' => 4], 599600));
        self::assertSame('known', $this->app->orders->importMarketplace('403-1', ['T1' => 4], 599600));
        self::assertSame('unknown_sku', $this->app->orders->importMarketplace('403-2', ['NOPE' => 1], 1));
        self::assertSame(4, (int) $this->app->db->value('SELECT reserved FROM variants'));
        $this->place('cod');
        $this->expectException(\DropSafe\Service\OutOfStock::class);
        $this->place('cod');
    }

    public function testStockCannotBeSetBelowWhatIsPromised(): void
    {
        $this->place('cod');
        self::assertFalse($this->app->stock->setOwned(1, 0));
        self::assertTrue($this->app->stock->setOwned(1, 1));
        self::assertSame(-4, (int) $this->app->db->value("SELECT qty FROM stock_ledger WHERE action = 'adjust'"));
    }

    public function testAgentOnlySuggestsUntilAPersonApproves(): void
    {
        $this->place('cod');
        $this->app->db->run("UPDATE orders SET confirmed_at = UTC_TIMESTAMP() - INTERVAL 3 DAY");
        $this->app->agent->run();
        $action = $this->app->db->one("SELECT * FROM agent_actions WHERE kind = 'ship_order'");
        self::assertSame('proposed', $action['status']);
        self::assertSame(0, (int) $this->app->db->value('SELECT COUNT(*) FROM shipments'), 'Nothing may happen on its own');
        self::assertSame('Courier booked.', $this->app->agent->decide((int) $action['id'], true, 1, '127.0.0.1'));
        self::assertSame('Already decided.', $this->app->agent->decide((int) $action['id'], true, 1, '127.0.0.1'));
        self::assertSame(1, (int) $this->app->db->value('SELECT COUNT(*) FROM shipments'));
        self::assertSame(1, (int) $this->app->db->value("SELECT COUNT(*) FROM audit_log WHERE action = 'agent.approve'"));
    }

    public function testAgentCannotInventTargetsOrSeePersonalData(): void
    {
        $order = $this->place('cod');
        $tools = new \DropSafe\Agent\Toolbox($this->app->db, $this->app->reports, $this->app->reconciler);
        $this->app->db->run("INSERT INTO agent_runs (brain, summary, steps) VALUES ('t', '', '[]')");
        foreach (
            [['kind' => 'delete_everything', 'target' => 'T1'], ['kind' => 'ship_order', 'target' => "' OR 1=1"],
                ['kind' => 'reorder_stock', 'target' => 'T1', 'qty' => 999999]] as $bad
        ) {
            self::assertArrayHasKey('error', $tools->call(1, 'propose', $bad + ['reason' => 'x']));
        }
        $seen = json_encode(array_map(
            static fn (string $t): array => $tools->call(1, $t, []),
            ['sales', 'stock', 'stuck_orders', 'tracking', 'speed', 'coupons']
        ));
        foreach (['Asha', '9876543210', 'a@example.com', 'Lake View'] as $private) {
            self::assertStringNotContainsString($private, $seen);
        }
        self::assertNotEmpty($order);
    }

    public function testExpiredOrderGoesOnThroughALateLink(): void
    {
        $order = $this->place('prepaid');
        $this->app->db->run('UPDATE orders SET reserved_until = UTC_TIMESTAMP() - INTERVAL 1 MINUTE');
        $this->app->orders->expireHolds();
        $this->app->orders->sendPaymentLink((int) $order['id'], 'https://x.test');
        self::assertSame('confirmed', $this->app->orders->markLinkPaid((string) $this->order($order)['payment_link_id'], 'pay_9', 149900));
        self::assertSame(1, (int) $this->app->db->value('SELECT reserved FROM variants'));
    }
}
