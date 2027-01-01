<?php

declare(strict_types=1);

namespace DropSafe\Tests\Unit;

use DropSafe\Core\View;
use DropSafe\Integration\MetaCapi;
use DropSafe\Integration\Signature;
use DropSafe\Service\Experiment;
use DropSafe\Service\Pricing;
use DropSafe\Service\RtoRisk;
use PHPUnit\Framework\TestCase;

final class RulesTest extends TestCase
{
    private const PREPAID5 = ['kind' => 'percent', 'value' => 5, 'min_subtotal' => 0, 'prepaid_only' => 1];

    /** @return array<string,mixed> */
    private function quote(int $rupees, ?array $coupon = null, string $method = 'prepaid'): array
    {
        return (new Pricing(149900, 7900))->quote([['price' => $rupees * 100, 'qty' => 1]], $coupon, $method);
    }

    public function testShippingIsFreeExactlyAtTheThreshold(): void
    {
        self::assertSame(0, $this->quote(1499)['shipping']);
        self::assertSame(7900, $this->quote(1498)['shipping']);
        self::assertSame(100, $this->quote(1498)['to_free_shipping']);
    }

    public function testCouponDoesNotTakeFreeShippingAway(): void
    {
        $quote = $this->quote(1499, self::PREPAID5);
        self::assertSame(7495, $quote['discount']);
        self::assertSame(0, $quote['shipping']);
        self::assertSame(142405, $quote['total']);
    }

    public function testPrepaidCouponIsRefusedOnCod(): void
    {
        $quote = $this->quote(2199, self::PREPAID5, 'cod');
        self::assertSame(0, $quote['discount']);
        self::assertNotNull($quote['coupon_error']);
    }

    public function testFlatCouponNeverMakesATotalNegative(): void
    {
        $coupon = ['kind' => 'flat', 'value' => 500000, 'min_subtotal' => 0, 'prepaid_only' => 0];
        self::assertSame(0, $this->quote(1999, $coupon)['total']);
    }

    public function testSignaturesRejectAnyChange(): void
    {
        $good = Signature::checkout('order_1', 'pay_1', 'secret');
        self::assertTrue(Signature::validCheckout('order_1', 'pay_1', $good, 'secret'));
        self::assertFalse(Signature::validCheckout('order_2', 'pay_1', $good, 'secret'));
        self::assertFalse(Signature::validCheckout('order_1', 'pay_1', $good, ''));
        self::assertFalse(Signature::validWebhook('{"a":1}', hash_hmac('sha256', '{"a":2}', 's'), 's'));
    }

    public function testRiskFlagsWeakCodOrdersOnly(): void
    {
        $order = ['method' => 'cod', 'total' => 219900, 'address' => 'near bus stand', 'name' => 'A B',
            'past_rto' => 0, 'past_delivered' => 0];
        $risk = new RtoRisk();
        self::assertGreaterThanOrEqual(RtoRisk::VERIFY_FROM, $risk->score($order)['score']);
        self::assertSame(0, $risk->score(['method' => 'prepaid'] + $order)['score']);
        $good = ['address' => '14, Lake View Road, Madhapur, Hyderabad'] + $order;
        self::assertLessThan(RtoRisk::VERIFY_FROM, $risk->score($good)['score']);
    }

    public function testExperimentMathMatchesAKnownExample(): void
    {
        // 120/2400 vs 156/2400: z = 2.2325, two-sided p = 0.0256
        $r = Experiment::compare(120, 2400, 156, 2400);
        self::assertEqualsWithDelta(2.2325, $r['z'], 0.001);
        self::assertEqualsWithDelta(0.0256, $r['p'], 0.0005);
        self::assertEqualsWithDelta(1.0, Experiment::compare(0, 0, 0, 0)['p'], 1e-6);
    }

    public function testExperimentSplitIsStableAndEven(): void
    {
        $arms = array_map(static fn (int $i): string => Experiment::arm('x', "visitor$i"), range(1, 4000));
        self::assertSame($arms[0], Experiment::arm('x', 'visitor1'));
        self::assertEqualsWithDelta(2000, count(array_keys($arms, 'A', true)), 130);
    }

    public function testServerEventHidesPersonalDataAndSharesTheBrowserEventId(): void
    {
        $order = ['public_id' => 'abc', 'email' => ' Me@Example.com', 'phone' => '9876543210', 'pincode' => '500081',
            'total' => 142405, 'confirmed_at' => '2027-01-01 10:00:00'];
        $event = MetaCapi::event($order, [['sku' => 'S', 'qty' => 1]], 'https://x.test');
        self::assertSame('abc', $event['event_id']);
        self::assertSame(hash('sha256', 'me@example.com'), $event['user_data']['em'][0]);
        self::assertStringNotContainsStringIgnoringCase('example.com', json_encode($event['user_data']));
        self::assertSame(1424.05, $event['custom_data']['value']);
    }

    public function testIndianNumberFormatAndScriptEscaping(): void
    {
        self::assertSame('₹12,34,567', View::inr(123456700));
        self::assertSame('₹999', View::inr(99900));
        self::assertSame('₹1,424.05', View::inr(142405));
        self::assertStringNotContainsString('</script>', View::js('</script>'));
    }
}
