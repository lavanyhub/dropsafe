<?php

declare(strict_types=1);

namespace DropSafe\Tests\Integration;

use DropSafe\App;
use DropSafe\Core\Migrator;
use DropSafe\Service\CheckoutError;
use DropSafe\Service\OutOfStock;
use PHPUnit\Framework\TestCase;

final class OrderFlowTest extends TestCase
{
    private App $app;
    private int $variant;

    protected function setUp(): void
    {
        $this->app = new App(dirname(__DIR__, 2), (string) getenv('TEST_DSN'));
        $pdo = $this->app->db->pdo;
        $migrator = new Migrator($this->app->db, dirname(__DIR__, 2) . '/database/migrations');
        $migrator->dropEverything();
        $migrator->run();
        $pdo->exec("INSERT INTO products (slug,name,category,tagline,description,specs,weight_g)
            VALUES ('t','Test bag','Bags','-','-','{}',500)");
        $pdo->exec("INSERT INTO variants (product_id,sku,colour,hex,image,price,stock) VALUES (1,'T1','-','#000000','-',149900,2)");
        $pdo->exec("INSERT INTO coupons (code,kind,value,prepaid_only,usage_limit) VALUES ('ONCE','percent',5,1,1)");
        $this->variant = 1;
    }

    /** @return array<string,mixed> */
    private function place(string $method = 'prepaid', int $qty = 1, ?string $code = null, string $address = '14, Lake View Road, Hyderabad'): array
    {
        return $this->app->orders->place([$this->variant => $qty], [
            'name' => 'Asha Rao', 'email' => 'a@example.com', 'phone' => '9876543210', 'address' => $address, 'pincode' => '500081',
        ], $method, $code);
    }

    private function counters(): array
    {
        return array_map(intval(...), $this->app->db->one('SELECT stock, reserved FROM variants WHERE id = 1'));
    }

    private function status(array $order): string
    {
        return $this->app->orders->byId((int) $order['id'])['status'];
    }

    private function webhook(array $order, string $payment, ?int $amount = null, bool $tamper = false): array
    {
        $raw = json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => [
            'id' => $payment, 'order_id' => $order['gateway_order_id'], 'amount' => $amount ?? (int) $order['total'],
        ]]]]);
        $sign = hash_hmac('sha256', $raw, $this->app->config->get('RAZORPAY_WEBHOOK_SECRET', 'x'));

        return $this->app->webhooks->razorpay($tamper ? "$raw " : $raw, $sign, "evt_$payment");
    }

    public function testStockIsHeldAndNeverGoesNegative(): void
    {
        $this->place(qty: 2);
        self::assertSame(['stock' => 2, 'reserved' => 2], $this->counters());
        $this->expectException(OutOfStock::class);
        $this->place();
    }

    public function testFailedCheckoutLeavesNothingBehind(): void
    {
        try {
            $this->place(qty: 3);
            self::fail('Should have been out of stock');
        } catch (OutOfStock) {
            self::assertSame(0, (int) $this->app->db->value('SELECT COUNT(*) FROM orders'));
            self::assertSame(0, $this->counters()['reserved']);
        }
    }

    public function testRepeatedWebhookConfirmsOnceAndQueuesOneOfEachMessage(): void
    {
        $order = $this->place();
        self::assertSame('confirmed', $this->webhook($order, 'pay_1')['result']);
        self::assertSame('already_done', $this->webhook($order, 'pay_1')['result']);
        self::assertSame('already_done', $this->app->orders->markPaid($order['gateway_order_id'], 'pay_1', (int) $order['total']));
        self::assertSame(2, (int) $this->app->db->value('SELECT COUNT(*) FROM outbox'));
        self::assertSame(2, (int) $this->app->db->value('SELECT deliveries FROM webhook_events'));
    }

    public function testTamperedOrUnderpaidWebhookIsRefused(): void
    {
        $order = $this->place();
        self::assertSame(400, $this->webhook($order, 'pay_1', tamper: true)['status']);
        self::assertSame('amount_mismatch', $this->webhook($order, 'pay_1', 100)['result']);
        self::assertSame('awaiting_payment', $this->status($order));
    }

    public function testExpiredHoldReturnsStockAndCoupon(): void
    {
        $order = $this->place(code: 'once');
        $this->app->db->run('UPDATE orders SET reserved_until = UTC_TIMESTAMP() - INTERVAL 1 MINUTE');
        self::assertSame(1, $this->app->orders->expireHolds());
        self::assertSame('expired', $this->status($order));
        self::assertSame(0, $this->counters()['reserved']);
        self::assertSame(0, (int) $this->app->db->value('SELECT used FROM coupons'));
    }

    public function testLatePaymentWinsStockBackWhenItCan(): void
    {
        $order = $this->place();
        $this->app->db->run('UPDATE orders SET reserved_until = UTC_TIMESTAMP() - INTERVAL 1 MINUTE');
        $this->app->orders->expireHolds();
        self::assertSame('confirmed', $this->webhook($order, 'pay_late')['result']);
        self::assertSame(1, $this->counters()['reserved']);
    }

    public function testLatePaymentIsRefundedWhenStockIsGone(): void
    {
        $order = $this->place(qty: 2);
        $this->app->db->run('UPDATE orders SET reserved_until = UTC_TIMESTAMP() - INTERVAL 1 MINUTE');
        $this->app->orders->expireHolds();
        $this->place('cod', 2);
        self::assertSame('late_payment_refunded', $this->webhook($order, 'pay_late')['result']);
        $this->app->outbox->work($this->app->outboxHandlers());
        self::assertSame('refunded', $this->status($order));
        self::assertSame(['stock' => 2, 'reserved' => 2], $this->counters());
    }

    public function testCouponLimitHolds(): void
    {
        $this->place(code: 'ONCE');
        $this->expectException(CheckoutError::class);
        $this->place(code: 'ONCE');
    }

    public function testRiskyCodWaitsForConfirmation(): void
    {
        $order = $this->place('cod', address: 'near bus stand');
        self::assertSame('cod_verify', $order['status']);
        self::assertTrue($this->app->orders->confirmCod($order['public_id']));
        self::assertFalse($this->app->orders->confirmCod($order['public_id']));
        self::assertSame('confirmed', $this->status($order));
    }

    public function testStockComesBackOnlyWhenTheParcelDoes(): void
    {
        $order = $this->place('cod');
        $this->app->orders->ship((int) $order['id'], 'AWB1', 'Test');
        self::assertSame(['stock' => 1, 'reserved' => 0], $this->counters());
        self::assertSame('ndr', $this->app->orders->courierUpdate('AWB1', 'ndr', '21 10:00'));
        self::assertSame('repeat', $this->app->orders->courierUpdate('AWB1', 'ndr', '21 10:00'), 'The same news twice is one failed attempt');
        self::assertSame(1, (int) $this->app->db->value('SELECT ndr_attempts FROM shipments'));
        self::assertSame('returning', $this->app->orders->courierUpdate('AWB1', 'returning'));
        self::assertSame('ignored', $this->app->orders->courierUpdate('AWB1', 'in_transit'), 'Late news must not turn it around');
        self::assertSame(1, $this->counters()['stock'], 'Still on a truck, so not for sale');
        self::assertSame('rto', $this->app->orders->courierUpdate('AWB1', 'rto'));
        self::assertSame('ignored', $this->app->orders->courierUpdate('AWB1', 'delivered'));
        self::assertSame(['stock' => 2, 'reserved' => 0], $this->counters());
    }

    public function testFailedMessageIsRetriedLater(): void
    {
        $this->place('cod');
        $fail = static fn () => throw new \RuntimeException('Meta is down');
        $this->app->outbox->work(['capi_purchase' => $fail, 'whatsapp' => $fail]);
        self::assertSame(2, (int) $this->app->db->value('SELECT COUNT(*) FROM outbox WHERE sent_at IS NULL AND attempts = 1'));
        self::assertSame(0, $this->app->outbox->work(['capi_purchase' => $fail, 'whatsapp' => $fail]));
    }

    public function testFortyShoppersCannotBuyTwoBagsThreeTimes(): void
    {
        if (!function_exists('pcntl_fork')) {
            self::markTestSkipped('Needs ext-pcntl');
        }
        $pids = [];
        for ($i = 0; $i < 40; $i++) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                $code = 0;
                try {
                    (new App(dirname(__DIR__, 2), (string) getenv('TEST_DSN')))->orders->place([1 => 1], [
                        'name' => 'R', 'email' => 'r@example.com', 'phone' => '9' . sprintf('%09d', $i),
                        'address' => "12, Test Road, Block $i, Hyderabad", 'pincode' => '500081',
                    ], 'cod', null);
                    $code = 1;
                } catch (OutOfStock) {
                }
                posix_kill(posix_getpid(), $code === 1 ? SIGUSR1 : SIGKILL); // skip PHPUnit's shutdown in the child
            }
            $pids[] = $pid;
        }
        $sold = 0;
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
            $sold += (int) (pcntl_wtermsig($status) === SIGUSR1);
        }
        $fresh = new App(dirname(__DIR__, 2), (string) getenv('TEST_DSN'));
        self::assertSame(2, $sold);
        self::assertSame(2, (int) $fresh->db->value('SELECT COUNT(*) FROM orders'));
        $this->app = $fresh; // the inherited connection was closed by the children
    }
}
