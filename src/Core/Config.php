<?php

declare(strict_types=1);

namespace DropSafe\Core;

final class Config
{
    /** @var array<string,string> */
    private array $values = [];

    public function __construct(?string $envFile = null)
    {
        if ($envFile !== null && is_file($envFile)) {
            foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                if ($line[0] !== '#' && str_contains($line, '=')) {
                    [$key, $value] = explode('=', $line, 2);
                    $this->values[trim($key)] = trim($value);
                }
            }
        }
    }

    public function get(string $key, string $default = ''): string
    {
        $env = getenv($key);
        $value = $env !== false ? $env : ($this->values[$key] ?? '');

        return $value !== '' ? $value : $default;
    }

    public function int(string $key, int $default): int
    {
        return (int) $this->get($key, (string) $default);
    }

    public function has(string $key): bool
    {
        return $this->get($key) !== '';
    }
}
