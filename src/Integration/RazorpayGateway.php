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

    public function createLink(array $order, string $returnUrl): array
    {
        $link = Http::post(self::API . '/payment_links', [
            'amount' => (int) $order['total'],
            'currency' => 'INR',
            'accept_partial' => false,
            'expire_by' => time() + 86400,
            // Razorpay refuses a reused reference, so each attempt gets its own.
            'reference_id' => $order['public_id'] . '-' . bin2hex(random_bytes(3)),
            'description' => "Order {$order['public_id']}",
            'customer' => ['name' => $order['name'], 'email' => $order['email'], 'contact' => '+91' . $order['phone']],
            'notify' => ['sms' => false, 'email' => false], // we send it ourselves, once
            'callback_url' => $returnUrl,
            'callback_method' => 'get',
        ], [], "$this->keyId:$this->keySecret");

        return ['id' => (string) $link['id'], 'url' => (string) $link['short_url']];
    }

    public function refund(string $paymentId, int $paise, string $key): void
    {
        Http::post(
            self::API . '/payments/' . rawurlencode($paymentId) . '/refund',
            ['amount' => $paise],
            ["X-Refund-Idempotency: $key"], // a retry after a timeout can never refund twice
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
