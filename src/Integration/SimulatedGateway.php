<?php

declare(strict_types=1);

namespace DropSafe\Integration;

/** Signs messages exactly like the real gateway, so the verification code path is the same one. */
final class SimulatedGateway implements PaymentGateway
{
    public function __construct(private readonly string $logDir, private readonly string $baseUrl)
    {
    }

    public function createOrder(int $paise, string $receipt): string
    {
        return 'order_sim' . bin2hex(random_bytes(6));
    }

    public function createLink(array $order, string $returnUrl): array
    {
        $id = 'plink_sim' . bin2hex(random_bytes(8));

        return ['id' => $id, 'url' => "$this->baseUrl/link/" . substr($id, 6)];
    }

    public function refund(string $paymentId, int $paise, string $key): void
    {
        file_put_contents("$this->logDir/refunds.log", "$paymentId $paise $key\n", FILE_APPEND | LOCK_EX);
    }

    public function secret(): string
    {
        return 'simulator_secret';
    }

    public function isSimulator(): bool
    {
        return true;
    }
}
