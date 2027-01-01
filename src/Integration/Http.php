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
        return self::send('POST', $url, json_encode($json, JSON_THROW_ON_ERROR), $headers, $basicAuth);
    }

    /** @param array<string,mixed> $json
     *  @param list<string> $headers
     *  @return array<string,mixed> */
    public static function patch(string $url, array $json, array $headers = []): array
    {
        return self::send('PATCH', $url, json_encode($json, JSON_THROW_ON_ERROR), $headers);
    }

    /** @param array<string,scalar> $query
     *  @param list<string> $headers
     *  @return array<string,mixed> */
    public static function get(string $url, array $query = [], array $headers = []): array
    {
        return self::send('GET', $query === [] ? $url : $url . '?' . http_build_query($query), null, $headers);
    }

    /** @param list<string> $headers
     *  @return array<string,mixed> */
    private static function send(string $verb, string $url, ?string $json, array $headers, ?string $auth = null): array
    {
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $verb,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', ...$headers],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => str_contains($url, '/v1/messages') ? 60 : 12,
            CURLOPT_PROTOCOLS_STR => 'http,https',
        ]);
        if ($json !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $json);
        }
        if ($auth !== null) {
            curl_setopt($curl, CURLOPT_USERPWD, $auth);
        }
        $body = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        if (!is_string($body) || $status < 200 || $status >= 300) {
            // Never put the body in the message: it can echo customer details into the logs.
            throw new \RuntimeException("HTTP $status from " . parse_url($url, PHP_URL_HOST) . " $error");
        }

        return $body === '' ? [] : (json_decode($body, true) ?? []);
    }
}
