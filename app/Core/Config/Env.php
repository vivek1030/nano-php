<?php

declare(strict_types=1);

namespace App\Core\Config;

/**
 * Lightweight zero-dependency .env file loader and typed environment accessor.
 */
final class Env
{
    /** @var array<string, string> */
    private static array $loaded = [];

    private static bool $initialized = false;

    public static function load(string $filePath, bool $overwrite = false): void
    {
        self::$initialized = true;

        if (!is_file($filePath)) {
            return;
        }

        $lines = @file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (str_starts_with($line, 'export ')) {
                $line = trim(substr($line, 7));
            }

            $eqPos = strpos($line, '=');
            if ($eqPos === false) {
                continue;
            }

            $key = trim(substr($line, 0, $eqPos));
            if ($key === '') {
                continue;
            }

            $rawValue = trim(substr($line, $eqPos + 1));
            $value = self::parseValue($rawValue);

            if (!$overwrite && self::hasSystemEnv($key)) {
                continue;
            }

            self::$loaded[$key] = $value;
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }

    public static function reset(): void
    {
        foreach (array_keys(self::$loaded) as $key) {
            unset($_ENV[$key], $_SERVER[$key]);
        }
        self::$loaded = [];
        self::$initialized = false;
    }

    public static function isInitialized(): bool
    {
        return self::$initialized;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, self::$loaded)) {
            return self::$loaded[$key];
        }

        if (array_key_exists($key, $_ENV)) {
            return $_ENV[$key];
        }

        if (array_key_exists($key, $_SERVER)) {
            return $_SERVER[$key];
        }

        $env = getenv($key);
        if ($env !== false) {
            return $env;
        }

        return $default;
    }

    public static function int(string $key, int $default = 0): int
    {
        $val = self::get($key);
        if ($val === null || $val === '') {
            return $default;
        }

        return (int) $val;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $val = self::get($key);
        if ($val === null || $val === '') {
            return $default;
        }

        if (is_bool($val)) {
            return $val;
        }

        $parsed = filter_var((string) $val, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        return $parsed ?? $default;
    }

    private static function hasSystemEnv(string $key): bool
    {
        return array_key_exists($key, $_ENV)
            || array_key_exists($key, $_SERVER)
            || getenv($key) !== false;
    }

    private static function parseValue(string $value): string
    {
        if ($value === '') {
            return '';
        }

        $first = $value[0];
        $last = $value[strlen($value) - 1];

        if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
            $inner = substr($value, 1, -1);
            if ($first === '"') {
                $inner = str_replace(
                    ['\\n', '\\r', '\\t', '\\"', '\\\\'],
                    ["\n", "\r", "\t", '"', '\\'],
                    $inner
                );
                return self::interpolate($inner);
            }

            return $inner;
        }

        // Strip inline comments on unquoted values (e.g. VALUE=foo # comment)
        $commentPos = strpos($value, ' #');
        if ($commentPos !== false) {
            $value = rtrim(substr($value, 0, $commentPos));
        }

        return self::interpolate($value);
    }

    private static function interpolate(string $value): string
    {
        return (string) preg_replace_callback(
            '/\$\{([A-Z0-9_]+)\}/i',
            static fn (array $matches): string => (string) (self::get($matches[1], '') ?? ''),
            $value
        );
    }
}
