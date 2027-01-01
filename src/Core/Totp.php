<?php

declare(strict_types=1);

namespace DropSafe\Core;

/** Six-digit codes from an authenticator app (RFC 6238, SHA-1, 30 seconds). */
final class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function newSecret(): string
    {
        $secret = '';
        foreach (str_split(random_bytes(32)) as $byte) {
            $secret .= self::ALPHABET[ord($byte) & 31];
        }

        return $secret;
    }

    public static function code(string $secret, int $step): string
    {
        $bits = '';
        foreach (str_split($secret) as $char) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }
        $key = implode('', array_map(
            static fn (string $b): string => chr((int) bindec($b)),
            array_filter(str_split($bits, 8), static fn (string $b): bool => strlen($b) === 8)
        ));
        $hash = hash_hmac('sha1', pack('J', $step), $key, true);
        $offset = ord($hash[19]) & 15;
        $number = unpack('N', substr($hash, $offset, 4))[1] & 0x7fffffff;

        return str_pad((string) ($number % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** Returns the time step that matched, or null. A step at or before $lastUsed is refused, so a code works once. */
    public static function verify(string $secret, string $given, int $lastUsed = 0, ?int $now = null): ?int
    {
        $current = intdiv($now ?? time(), 30);
        foreach ([$current - 1, $current, $current + 1] as $step) {
            if ($step > $lastUsed && hash_equals(self::code($secret, $step), $given)) {
                return $step;
            }
        }

        return null;
    }
}
