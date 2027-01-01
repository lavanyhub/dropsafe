<?php

declare(strict_types=1);

namespace DropSafe\Integration;

interface PaymentGateway
{
    public function createOrder(int $paise, string $receipt): string;

    /** @param array<string,mixed> $order
     *  @return array{id:string,url:string} */
    public function createLink(array $order, string $returnUrl): array;

    /** @param string $key the same key must always mean the same refund */
    public function refund(string $paymentId, int $paise, string $key): void;

    public function secret(): string;

    public function isSimulator(): bool;
}
