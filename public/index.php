<?php

declare(strict_types=1);

use App\Core\Application;
use App\Core\Autoloader;

// Serve static assets directly when using PHP's built-in development server.
if (PHP_SAPI === 'cli-server') {
    $requestedFile = __DIR__ . parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (is_file($requestedFile)) {
        return false;
    }
}

$baseDir = dirname(__DIR__);

require_once $baseDir . '/app/Core/Autoloader.php';
Autoloader::register($baseDir);

$app = new Application($baseDir);
$app->run();
