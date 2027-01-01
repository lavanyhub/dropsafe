<?php

declare(strict_types=1);

namespace DropSafe\Tests\Integration;

use DropSafe\App;
use DropSafe\Core\Migrator;
use DropSafe\Integration\FlipkartSeller;
use DropSafe\Integration\Marketplace;
use DropSafe\Integration\ShiprocketStatus;
use DropSafe\Service\CheckoutError;
use DropSafe\Service\India;
use PHPUnit\Framework\TestCase;

/** What happens after dispatch: returns, refunds, new attempts, marketplaces, search and marketing. */
final class AfterSaleTest extends TestCase
{
    private App $app;

    protected function setUp(): void
    {
        $this->app = new App(dirname(__DIR__, 2), (string) getenv('TEST_DSN'));
        $this->app->cache->forget('catalogue');
        $migrator = new Migrator($this->app->db, dirname(__DIR__, 2) . '/database/migrations');
        $migrator->dropEverything();
        $migrator->run();
        $pdo = $this->app->db->pdo;
        $pdo->exec("INSERT INTO products (slug,name,category,tagline,description,specs,weight_g) VALUES
            ('a','Ridge Backpack','Backpacks','for the overnight bus','Holds a laptop','{}',500), ('b','Loop Sling','Slings','phone and passport','Sits flat','{}',300)");
        $pdo->exec("INSERT INTO variants (product_id,sku,colour,hex,image,price,stock,flipkart_fsn) VALUES
            (1,'A1','Cobalt','#000000','-',100100,10,'FSNAAAAAAAAAA'), (2,'B1','Moss','#000000','-',50000,10,NULL)");
        $pdo->exec("INSERT INTO coupons (code,kind,value) VALUES ('TEN','percent',10)");
    }

    protected function tearDown(): void
    {
        $this->app->cache->forget('catalogue'); // the demo shop shares this cache
    }

    /** @param array<int,int> $items
     *  @return array<string,mixed> a delivered order */
    private function delivered(array $items, string $method = 'prepaid', ?string $code = null): array
    {
        $order = $this->app->orders->place($items, [
            'name' => 'Asha Rao', 'email' => 'a@example.com', 'phone' => '9876543210', 'city' => 'Hyderabad', 'state' => 'Telangana',
            'address' => '14, Lake View Road, Ward 3', 'pincode' => '500081',
        ], $method, $code, ['marketing_ok' => 1]);
        $id = (int) $order['id'];
        if ($method === 'prepaid') {
            $this->app->orders->markPaid($order['gateway_order_id'], "pay_$id", (int) $order['total']);
        }
        $this->app->orders->ship($id, "AWB$id", 'Test');
        $this->app->orders->courierUpdate("AWB$id", 'delivered');

        return $this->app->orders->byId($id);
    }

    private function back(int $id): int
    {
        return (int) $this->app->orders->byId($id)['refunded'];
    }

    private function stock(int $variant = 1): int
    {
        return (int) $this->app->db->value('SELECT stock FROM variants WHERE id = ?', [$variant]);
    }

    public function testTheRoadShowsOnlyParcelsThatAreOut(): void
    {
        $old = $this->delivered([1 => 1]);
        $this->app->db->run('UPDATE orders SET delivered_at = UTC_TIMESTAMP() - INTERVAL 3 DAY WHERE id = ?', [$old['id']]);
        $new = $this->delivered([2 => 1]);
        $this->app->orders->courierUpdate('AWB' . $this->delivered([1 => 1])['id'], 'rto');
        $road = $this->app->reports->road();
        self::assertCount(1, $road);
        self::assertSame('Hyderabad', $road[0]['city']);
        self::assertSame('delivered', array_column($road[0]['parcels'], 'state', 'id')[$new['public_id']]);
        self::assertNotContains($old['public_id'], array_column($road[0]['parcels'], 'id'));
        self::assertSame(count($road[0]['parcels']), $road[0]['count']);
    }

    public function testReturnFromRequestToRefund(): void
    {
        $order = $this->delivered([1 => 1]);
        $id = (int) $order['id'];
        $return = $this->app->returns->request($id, [1 => 1], 'changed_mind', '', '');
        self::assertFalse($this->app->returns->settle($return, [1 => 1]), 'No refund before the pickup is approved');
        self::assertSame(0, $this->back($id));
        self::assertTrue($this->app->returns->approve($return, $this->app->courier));
        self::assertFalse($this->app->returns->approve($return, $this->app->courier), 'One pickup, not two');
        $awb = (string) $this->app->returns->byId($return)['awb'];
        self::assertSame('arrived', $this->app->returns->courierUpdate($awb, 'delivered'));
        self::assertSame('ignored', $this->app->returns->courierUpdate($awb, 'in_transit'));
        self::assertSame(0, $this->back($id), 'Arriving is not the same as being checked');
        self::assertTrue($this->app->returns->settle($return, [1 => 1]));
        self::assertFalse($this->app->returns->settle($return, [1 => 1]), 'Money goes back once');
        self::assertSame((int) $order['total'] - (int) $order['shipping'], $this->back($id));
        self::assertSame(10, $this->stock());
        self::assertSame('returned', $this->app->orders->byId($id)['status']);
        self::assertSame(1, (int) $this->app->db->value("SELECT COUNT(*) FROM outbox WHERE topic = 'refund'"));
    }

    public function testDamagedUnitsStayOffTheShelf(): void
    {
        $order = $this->delivered([1 => 2]);
        $return = $this->app->returns->request((int) $order['id'], [1 => 2], 'damaged', '', '');
        $this->app->returns->approve($return, $this->app->courier);
        $this->app->returns->settle($return, [1 => 1]);
        self::assertSame(9, $this->stock());
    }

    public function testPartsOfADiscountedOrderAddUpToTheWhole(): void
    {
        $order = $this->delivered([1 => 3], 'prepaid', 'TEN');
        $id = (int) $order['id'];
        foreach ([1, 2, 3] as $n) {
            $return = $this->app->returns->request($id, [1 => 1], 'size', '', '');
            $this->app->returns->approve($return, $this->app->courier);
            $this->app->returns->settle($return, [1 => 1]);
            self::assertSame($n === 3 ? 'returned' : 'delivered', $this->app->orders->byId($id)['status']);
        }
        self::assertSame((int) $order['total'] - (int) $order['shipping'], $this->back($id));
        $this->expectException(CheckoutError::class);
        $this->app->returns->request($id, [1 => 1], 'size', '', '');
    }

    public function testShippingFeeComesBackOnlyWhenItWasOurMistake(): void
    {
        $fee = $this->delivered([2 => 1]);
        self::assertSame(7900, (int) $fee['shipping']);
        self::assertSame(50000, $this->app->returns->worth($fee, [2 => 1], 'changed_mind'));
        self::assertSame(57900, $this->app->returns->worth($fee, [2 => 1], 'wrong_item'));
    }

    public function testCashOrderNeedsAUpiIdThatIsErasedAfterwards(): void
    {
        $id = (int) $this->delivered([1 => 1], 'cod')['id'];
        try {
            $this->app->returns->request($id, [1 => 1], 'size', '', 'not a upi');
            self::fail('Should have asked for a UPI ID');
        } catch (CheckoutError) {
        }
        $return = $this->app->returns->request($id, [1 => 1], 'size', '', 'asha@bank');
        $this->app->returns->approve($return, $this->app->courier);
        try {
            $this->app->returns->settle($return, [1 => 1]);
            self::fail('Should have asked for the reference');
        } catch (CheckoutError) {
            self::assertSame('pickup_booked', $this->app->returns->byId($return)['status']);
        }
        self::assertTrue($this->app->returns->settle($return, [1 => 1], 'UTR123'));
        self::assertNull($this->app->returns->byId($return)['upi']);
        self::assertSame(0, (int) $this->app->db->value("SELECT COUNT(*) FROM outbox WHERE topic = 'refund'"));
    }

    public function testReturnsCloseAfterSevenDays(): void
    {
        $id = (int) $this->delivered([1 => 1])['id'];
        self::assertSame([1 => 1], $this->app->returns->returnable($id));
        $this->app->db->run('UPDATE orders SET delivered_at = UTC_TIMESTAMP() - INTERVAL 8 DAY');
        self::assertSame([], $this->app->returns->returnable($id));
    }

    public function testPartRefundsNeverPassWhatWasPaid(): void
    {
        $order = $this->delivered([1 => 1]);
        $id = (int) $order['id'];
        self::assertTrue($this->app->orders->refundPart($id, 20000, 'scratch'));
        self::assertTrue($this->app->orders->refundPart($id, 20000, 'scratch'), 'A second part is a separate refund');
        self::assertFalse($this->app->orders->refundPart($id, (int) $order['total'], 'too much'));
        $return = $this->app->returns->request($id, [1 => 1], 'size', '', '');
        $this->app->returns->approve($return, $this->app->courier);
        $this->app->returns->settle($return, [1 => 1]);
        self::assertSame((int) $order['total'] - (int) $order['shipping'], $this->back($id));
        $keys = array_column($this->app->db->all("SELECT JSON_VALUE(payload, '$.key') k FROM outbox WHERE topic = 'refund'"), 'k');
        self::assertCount(3, array_unique($keys));
        $this->app->outbox->work($this->app->outboxHandlers());
        self::assertSame(0, (int) $this->app->db->value('SELECT COUNT(*) FROM outbox WHERE sent_at IS NULL AND attempts > 0'));
    }

    public function testPaidParcelThatCameBackIsRefunded(): void
    {
        $order = $this->app->orders->place([1 => 1], ['name' => 'Asha Rao', 'email' => 'a@example.com', 'phone' => '9876543210',
            'address' => '14, Lake View Road', 'pincode' => '500081'], 'prepaid', null);
        $this->app->orders->markPaid($order['gateway_order_id'], 'pay_x', (int) $order['total']);
        $this->app->orders->ship((int) $order['id'], 'AWBX', 'Test');
        $this->app->orders->courierUpdate('AWBX', 'rto');
        self::assertSame((int) $order['total'], $this->back((int) $order['id']));
        $this->app->outbox->work($this->app->outboxHandlers());
        self::assertSame('rto', $this->app->orders->byId((int) $order['id'])['status']);
    }

    public function testCustomerPicksANewDeliveryDayOnce(): void
    {
        $id = (int) $this->app->orders->place([1 => 1], ['name' => 'Asha Rao', 'email' => 'a@example.com', 'phone' => '9876543210',
            'address' => '14, Lake View Road, Ward 3', 'pincode' => '500081'], 'cod', null)['id'];
        $this->app->orders->ship($id, 'AWBN', 'Test');
        $day = new \DateTimeImmutable('tomorrow', new \DateTimeZone('Asia/Kolkata'));
        $day = $day->format('N') === '7' ? $day->modify('+1 day') : $day;
        $ask = fn (string $date, string $phone = ''): string => $this->app->orders->retryDelivery($id, $date, $phone, '', $this->app->courier);
        self::assertNotSame('', $ask($day->format('Y-m-d')), 'Nothing failed yet');
        $this->app->orders->courierUpdate('AWBN', 'ndr');
        foreach (['2020-01-01', $day->modify('next sunday')->format('Y-m-d'), $day->modify('+9 days')->format('Y-m-d'), 'x'] as $bad) {
            self::assertNotSame('', $ask($bad));
        }
        self::assertNotSame('', $ask($day->format('Y-m-d'), '12345'));
        self::assertSame('', $ask($day->format('Y-m-d')));
        self::assertNotSame('', $ask($day->format('Y-m-d')), 'Two clicks make one request');
    }

    public function testCourierStatusNumbers(): void
    {
        $want = [7 => 'delivered', 21 => 'ndr', 9 => 'returning', 10 => 'rto', 17 => 'out_for_delivery', 42 => 'in_transit', 12 => 'lost', 3 => null, 0 => null];
        foreach ($want as $id => $state) {
            self::assertSame($state, ShiprocketStatus::state($id));
        }
    }

    public function testStateGuessIsAlwaysOnTheList(): void
    {
        foreach (['500081' => 'Telangana', '403001' => 'Goa', '110016' => 'Delhi', '834001' => 'Jharkhand', '737101' => 'Sikkim'] as $pin => $state) {
            self::assertSame($state, India::stateFor((string) $pin));
        }
        for ($zone = 110; $zone < 900; $zone++) {
            $state = India::stateFor("{$zone}001");
            self::assertTrue($state === '' || in_array($state, India::STATES, true), "$zone gives $state");
        }
    }

    public function testFlipkartShipmentsBecomeOrders(): void
    {
        $item = static fn (string $order, string $line, string $status, string $sku = 'A1'): array => ['orderId' => $order, 'orderItemId' => $line,
            'sku' => $sku, 'quantity' => 1, 'status' => $status, 'priceComponents' => ['totalPrice' => 1001.0]];
        $orders = array_column(FlipkartSeller::byOrder([
            ['orderItems' => [$item('OD1', '1', 'APPROVED')]], ['orderItems' => [$item('OD1', '2', 'PACKED', 'B1')]],
            ['orderItems' => [$item('OD1', '1', 'APPROVED')]], ['orderItems' => [$item('OD2', '1', 'CANCELLED')]],
            ['orderItems' => [$item('OD3', '1', 'SHIPPED')]],
        ]), null, 'id');
        self::assertSame(['A1' => 1, 'B1' => 1], $orders['OD1']['items'], 'A line seen twice counts once');
        self::assertSame(200200, $orders['OD1']['total']);
        self::assertSame(['open', 'cancelled', 'shipped'], array_column($orders, 'state'));
    }

    public function testMarketplaceOrderMovesFromHeldToShipped(): void
    {
        $market = new class implements Marketplace {
            public string $state = 'open';
            /** @var array<string,int> */
            public array $stock = [];
            public function name(): string
            {
                return 'flipkart';
            }
            public function isLive(): bool
            {
                return true;
            }
            public function orders(string $since, array $open): array
            {
                return [['id' => 'OD9', 'state' => $this->state, 'items' => ['A1' => 2], 'total' => 200200]];
            }
            public function setStock(array $units): array
            {
                $this->stock = $units;

                return ['A1']; // B1 is not listed there
            }
        };
        self::assertSame(1, $this->app->marketSync->run($market)['imported']);
        self::assertSame(6, $market->stock['A1'], 'Ten owned, two promised, two kept back');
        self::assertSame(1, $this->app->marketSync->run($market)['known']);
        self::assertSame(['B1' => 8], $market->stock, 'Only what was not accepted is sent again');
        $market->state = 'shipped';
        self::assertSame(1, $this->app->marketSync->run($market)['shipped']);
        self::assertSame(8, $this->stock());
        self::assertSame(0, (int) $this->app->db->value('SELECT reserved FROM variants WHERE id = 1'));
    }

    public function testSearchNeedsEveryWordAndSurvivesOddInput(): void
    {
        $find = fn (array $f): array => array_column($this->app->catalogue->search($f + [
            'q' => '', 'category' => '', 'colour' => '', 'max' => 0, 'stock' => false, 'sort' => '',
        ]), 'slug');
        self::assertSame(['a'], $find(['q' => 'backpacks']));
        self::assertSame(['a'], $find(['q' => 'cobalt laptop']));
        self::assertSame([], $find(['q' => 'moss laptop']));
        self::assertSame(['b'], $find(['category' => 'slings']));
        self::assertSame(['b'], $find(['max' => 600]));
        self::assertSame(['b', 'a'], $find(['sort' => 'low']));
        self::assertSame(['a', 'b'], $find(['q' => '+-*"()<>~@']));
        self::assertSame([], $find(['q' => "' OR 1=1 --"]));
        $this->app->db->run('UPDATE variants SET reserved = stock WHERE id = 1');
        self::assertSame(['b'], $find(['stock' => true]));
    }

    public function testNobodyIsOnTheListUntilTheyConfirm(): void
    {
        $queued = fn (string $t): int => (int) $this->app->db->value("SELECT COUNT(*) FROM outbox WHERE topic = 'campaign' AND JSON_VALUE(payload, '$.template') = ?", [$t]);
        $this->app->campaigns->ask('New@Example.com');
        $this->app->campaigns->ask('new@example.com');
        self::assertSame(1, $queued('confirm_signup'), 'Asking again does not fill the inbox');
        self::assertSame(0, $queued('welcome'));
        $this->app->emails->unsubscribe('new@example.com');
        self::assertTrue($this->app->campaigns->confirm('new@example.com'));
        self::assertFalse($this->app->campaigns->confirm('new@example.com'));
        self::assertSame(1, $queued('welcome'));
        self::assertSame('sent', $this->app->emails->campaign(['template' => 'welcome', 'email' => 'new@example.com']));
        $this->app->emails->unsubscribe('new@example.com');
        self::assertSame('skipped: no permission', $this->app->emails->campaign(['template' => 'welcome', 'email' => 'new@example.com']));
    }

    public function testWinBackGoesOnceToQuietBuyersWhoSaidYes(): void
    {
        $this->delivered([1 => 1]);
        self::assertSame(0, $this->app->campaigns->winBack(), 'Bought today');
        $this->app->db->run('UPDATE orders SET confirmed_at = UTC_TIMESTAMP() - INTERVAL 80 DAY');
        $this->app->db->run('UPDATE orders SET marketing_ok = 0');
        self::assertSame(0, $this->app->campaigns->winBack(), 'Never said yes');
        $this->app->db->run('UPDATE orders SET marketing_ok = 1');
        self::assertSame(1, $this->app->campaigns->winBack());
        self::assertSame(0, $this->app->campaigns->winBack());
    }
}
