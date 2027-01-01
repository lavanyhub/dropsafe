<?php

declare(strict_types=1);

namespace DropSafe\Core;

final class Session
{
    public function start(bool $secure): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        session_name($secure ? '__Host-ds' : 'ds');
        session_set_cookie_params([
            'lifetime' => 0, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax',
        ]);
        session_start();
        $now = time();
        // An admin is signed out after 30 quiet minutes, or 12 hours in total.
        if (
            isset($_SESSION['admin'])
            && ($now - ($_SESSION['seen'] ?? 0) > 1800 || $now - ($_SESSION['admin_since'] ?? 0) > 43200)
        ) {
            unset($_SESSION['admin']);
            session_regenerate_id(true);
        }
        $_SESSION['seen'] = $now;
        $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
        $_SESSION['visitor'] ??= bin2hex(random_bytes(8));
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public function pull(string $key, mixed $default = null): mixed
    {
        $value = $_SESSION[$key] ?? $default;
        unset($_SESSION[$key]);

        return $value;
    }

    public function regenerate(): void
    {
        session_regenerate_id(true);
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    public function csrf(): string
    {
        return (string) ($_SESSION['csrf'] ?? '');
    }

    public function csrfValid(string $token): bool
    {
        return $token !== '' && hash_equals($this->csrf(), $token);
    }

    public function visitor(): string
    {
        return (string) ($_SESSION['visitor'] ?? '');
    }
}
