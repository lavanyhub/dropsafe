<?php

declare(strict_types=1);

namespace DropSafe\Integration;

interface PaymentGateway
{
    public function createOrder(int $paise, string $receipt): string;

    /** @param array<string,mixed> $order
     *  @return array{id:string,url:string} */
    public function createLink(array $order, string $returnUrl): array;

    public function refund(string $paymentId, int $paise): void;

    public function secret(): string;

    public function isSimulator(): bool;
}
