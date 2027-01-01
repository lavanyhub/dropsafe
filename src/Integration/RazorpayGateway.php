<?php

declare(strict_types=1);

namespace DropSafe\Integration;

final class RazorpayGateway implements PaymentGateway
{
    private const API = 'https://api.razorpay.com/v1';

    public function __construct(public readonly string $keyId, private readonly string $keySecret)
    {
    }

    public function createOrder(int $paise, string $receipt): string
    {
        $order = Http::post(
            self::API . '/orders',
            ['amount' => $paise, 'currency' => 'INR', 'receipt' => $receipt],
            [],
            "$this->keyId:$this->keySecret"
        );

        return (string) $order['id'];
    }

    public function refund(string $paymentId, int $paise): void
    {
        Http::post(
            self::API . '/payments/' . rawurlencode($paymentId) . '/refund',
            ['amount' => $paise],
            [],
            "$this->keyId:$this->keySecret"
        );
    }

    public function secret(): string
    {
        return $this->keySecret;
    }

    public function isSimulator(): bool
    {
        return false;
    }
}
