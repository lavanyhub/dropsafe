<?php

declare(strict_types=1);

namespace DropSafe\Integration;

final class WhatsApp
{
    public function __construct(
        private readonly string $phoneId,
        private readonly string $token,
        private readonly string $version,
        private readonly string $logDir,
    ) {
    }

    /** @param array<string,mixed> $order */
    public function send(array $order, string $template): void
    {
        $message = [
            'messaging_product' => 'whatsapp',
            'to' => '91' . $order['phone'],
            'type' => 'template',
            'template' => [
                'name' => $template,
                'language' => ['code' => 'en'],
                'components' => [[
                    'type' => 'body',
                    'parameters' => [
                        ['type' => 'text', 'text' => $order['name']],
                        ['type' => 'text', 'text' => $order['public_id']],
                    ],
                ]],
            ],
        ];
        if ($this->phoneId === '' || $this->token === '' || $this->version === '') {
            file_put_contents("$this->logDir/whatsapp.log", json_encode($message) . "\n", FILE_APPEND | LOCK_EX);

            return;
        }
        Http::post(
            "https://graph.facebook.com/$this->version/$this->phoneId/messages",
            $message,
            ["Authorization: Bearer $this->token"]
        );
    }
}
