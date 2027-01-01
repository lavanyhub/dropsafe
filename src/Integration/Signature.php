<?php

declare(strict_types=1);

namespace DropSafe\Integration;

final class Signature
{
    public static function checkout(string $orderId, string $paymentId, string $secret): string
    {
        return hash_hmac('sha256', "$orderId|$paymentId", $secret);
    }

    public static function validCheckout(string $orderId, string $paymentId, string $given, string $secret): bool
    {
        return $secret !== '' && hash_equals(self::checkout($orderId, $paymentId, $secret), $given);
    }

    public static function validWebhook(string $rawBody, string $given, string $secret): bool
    {
        return $secret !== '' && hash_equals(hash_hmac('sha256', $rawBody, $secret), $given);
    }
}
