<?php

declare(strict_types=1);

namespace DropSafe\Service;

/** Pure price rules: no database, no session, so every edge case is unit tested. */
final class Pricing
{
    public function __construct(private readonly int $freeFrom, private readonly int $fee)
    {
    }

    /**
     * @param list<array{price:int,qty:int}> $lines
     * @param array{kind:string,value:int,min_subtotal:int,prepaid_only:int}|null $coupon
     * @return array{subtotal:int,discount:int,shipping:int,total:int,coupon_error:?string,to_free_shipping:int}
     */
    public function quote(array $lines, ?array $coupon, string $method): array
    {
        $subtotal = array_sum(array_map(static fn (array $l): int => $l['price'] * $l['qty'], $lines));
        $discount = 0;
        $error = null;
        if ($coupon !== null) {
            if ($coupon['prepaid_only'] && $method === 'cod') {
                $error = 'This code works only when you pay online.';
            } elseif ($subtotal < $coupon['min_subtotal']) {
                $error = 'Your cart is below the minimum for this code.';
            } else {
                $discount = $coupon['kind'] === 'percent'
                    ? intdiv($subtotal * $coupon['value'], 100)
                    : min($subtotal, $coupon['value']);
            }
        }
        // "At or above", judged before the discount: a shopper who was promised free
        // shipping must not lose it because they used a coupon we offered them.
        $shipping = $subtotal === 0 || $subtotal >= $this->freeFrom ? 0 : $this->fee;

        return [
            'subtotal' => $subtotal,
            'discount' => $discount,
            'shipping' => $shipping,
            'total' => $subtotal - $discount + $shipping,
            'coupon_error' => $error,
            'to_free_shipping' => max(0, $this->freeFrom - $subtotal),
        ];
    }
}
