<?php

declare(strict_types=1);

namespace DropSafe\Integration;

final class Http
{
    /**
     * @param array<string,mixed> $json
     * @param list<string> $headers
     * @return array<string,mixed>
     */
    public static function post(string $url, array $json, array $headers = [], ?string $basicAuth = null): array
    {
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($json, JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', ...$headers],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 12,
        ]);
        if ($basicAuth !== null) {
            curl_setopt($curl, CURLOPT_USERPWD, $basicAuth);
        }
        $body = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        if (!is_string($body) || $status < 200 || $status >= 300) {
            throw new \RuntimeException("HTTP $status from " . parse_url($url, PHP_URL_HOST) . " $error");
        }

        return json_decode($body, true) ?? [];
    }
}
