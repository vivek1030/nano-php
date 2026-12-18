<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Core\Request;

/**
 * Session-backed (with CLI/test fallback) synchronizer-token CSRF protection.
 */
final class Csrf
{
    private const SESSION_KEY = '_nano_csrf_token';
    private static ?string $fallbackToken = null;

    public static function token(): string
    {
        self::ensureSessionStarted();

        if (session_status() === PHP_SESSION_ACTIVE) {
            $existing = $_SESSION[self::SESSION_KEY] ?? null;
            if (is_string($existing) && $existing !== '') {
                return $existing;
            }

            $token = bin2hex(random_bytes(32));
            $_SESSION[self::SESSION_KEY] = $token;
            return $token;
        }

        if (self::$fallbackToken === null) {
            self::$fallbackToken = bin2hex(random_bytes(32));
        }

        return self::$fallbackToken;
    }

    public static function verify(Request $request): void
    {
        $submitted = $request->input('_token');
        if (!is_string($submitted) || $submitted === '') {
            $headerToken = $request->header('x-csrf-token');
            $submitted = is_string($headerToken) ? $headerToken : '';
        }

        $expected = self::token();
        if ($submitted === '' || !hash_equals($expected, $submitted)) {
            throw new CsrfException();
        }
    }

    public static function reset(): void
    {
        self::$fallbackToken = null;
        if (session_status() === PHP_SESSION_ACTIVE) {
            unset($_SESSION[self::SESSION_KEY]);
        }
    }

    private static function ensureSessionStarted(): void
    {
        if (PHP_SAPI === 'cli' || session_status() !== PHP_SESSION_NONE || headers_sent()) {
            return;
        }

        session_start();
    }
}
