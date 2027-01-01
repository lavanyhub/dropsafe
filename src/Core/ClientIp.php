<?php

declare(strict_types=1);

namespace DropSafe\Core;

/** Cloudflare's visitor header is believed only when the request really came from Cloudflare. */
final class ClientIp
{
    // Published at cloudflare.com/ips. Review when Cloudflare announces a change.
    private const CLOUDFLARE = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
        '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22', '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32',
        '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    /** @param array<string,mixed> $server */
    public static function from(array $server, bool $trustCloudflare): string
    {
        $direct = (string) ($server['REMOTE_ADDR'] ?? '');
        $claimed = (string) ($server['HTTP_CF_CONNECTING_IP'] ?? '');
        if ($trustCloudflare && filter_var($claimed, FILTER_VALIDATE_IP) !== false) {
            foreach (self::CLOUDFLARE as $range) {
                if (self::inRange($direct, $range)) {
                    return $claimed;
                }
            }
        }

        return $direct;
    }

    public static function inRange(string $ip, string $range): bool
    {
        [$net, $size] = explode('/', $range);
        $a = @inet_pton($ip);
        $b = inet_pton($net);
        if ($a === false || $b === false || strlen($a) !== strlen($b)) {
            return false;
        }
        $bytes = intdiv((int) $size, 8);
        $rest = (int) $size % 8;
        if (substr($a, 0, $bytes) !== substr($b, 0, $bytes)) {
            return false;
        }
        $mask = 0xff << (8 - $rest) & 0xff;

        return $rest === 0 || (ord($a[$bytes]) & $mask) === (ord($b[$bytes]) & $mask);
    }
}
