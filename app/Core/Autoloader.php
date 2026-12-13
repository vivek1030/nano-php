<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Lightweight PSR-4 style autoloader mapping the App\ namespace to app/.
 */
final class Autoloader
{
    public static function register(string $baseDir): void
    {
        $prefix = 'App\\';
        $basePath = rtrim($baseDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR;

        spl_autoload_register(static function (string $class) use ($prefix, $basePath): void {
            if (!str_starts_with($class, $prefix)) {
                return;
            }

            $relativeClass = substr($class, strlen($prefix));
            $file = $basePath . str_replace('\\', DIRECTORY_SEPARATOR, $relativeClass) . '.php';

            if (is_file($file)) {
                require_once $file;
            }
        });
    }
}
