<?php

declare(strict_types=1);

use App\Core\Config\Env;

$baseDir = dirname(__DIR__);
$defaultSqlitePath = $baseDir . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'database.sqlite';

$resolvePath = static function (string $path) use ($baseDir): string {
    if ($path === ':memory:' || str_starts_with($path, 'file:')) {
        return $path;
    }

    // Check absolute Windows (C:\ or C:/) or POSIX (/) path
    if (preg_match('/^(?:[A-Za-z]:[\\\\\\/]|\\/)/', $path) === 1) {
        return $path;
    }

    return $baseDir . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
};

$defaultDriver = strtolower((string) Env::get('DB_CONNECTION', Env::get('DB_DRIVER', 'sqlite')));
$host = (string) Env::get('DB_HOST', '127.0.0.1');
$rawPort = Env::get('DB_PORT');
$database = (string) Env::get('DB_DATABASE', $defaultDriver === 'sqlite' ? $defaultSqlitePath : 'nano_php');
$username = (string) Env::get('DB_USERNAME', '');
$password = (string) Env::get('DB_PASSWORD', '');
$charset = Env::get('DB_CHARSET');
$schema = Env::get('DB_SCHEMA');
$socket = Env::get('DB_SOCKET');

$portFor = static fn (int $fallback): int => ($rawPort !== null && $rawPort !== '') ? (int) $rawPort : $fallback;

$connections = [
    'sqlite' => [
        'driver' => 'sqlite',
        'database' => $resolvePath((string) Env::get('DB_DATABASE', $defaultSqlitePath)),
        'foreign_keys' => Env::bool('DB_FOREIGN_KEYS', true),
    ],

    'mysql' => [
        'driver' => 'mysql',
        'host' => $host,
        'port' => $portFor(3306),
        'database' => $database,
        'username' => $username !== '' ? $username : 'root',
        'password' => $password,
        'charset' => is_string($charset) && $charset !== '' ? $charset : 'utf8mb4',
        'unix_socket' => $socket,
    ],

    'pgsql' => [
        'driver' => 'pgsql',
        'host' => $host,
        'port' => $portFor(5432),
        'database' => $database,
        'username' => $username !== '' ? $username : 'postgres',
        'password' => $password,
        'charset' => is_string($charset) && $charset !== '' ? $charset : 'utf8',
        'schema' => is_string($schema) && $schema !== '' ? $schema : 'public',
        'sslmode' => (string) Env::get('DB_SSLMODE', 'prefer'),
    ],

    'sqlsrv' => [
        'driver' => 'sqlsrv',
        'host' => $host,
        'port' => $portFor(1433),
        'database' => $database,
        'username' => $username !== '' ? $username : 'sa',
        'password' => $password,
        'trust_server_certificate' => Env::bool('DB_TRUST_CERT', true),
    ],

    'oci' => [
        'driver' => 'oci',
        'host' => $host,
        'port' => $portFor(1521),
        'database' => $database,
        'username' => $username,
        'password' => $password,
        'charset' => is_string($charset) && $charset !== '' ? $charset : 'AL32UTF8',
        'schema' => is_string($schema) && $schema !== '' ? $schema : null,
        'tns' => Env::get('DB_TNS'),
    ],
];

// Optional secondary connection configured via unified DB_SECONDARY_* variables
$secondaryDriver = Env::get('DB_SECONDARY_CONNECTION', Env::get('DB_SECONDARY_DRIVER'));
if (is_string($secondaryDriver) && $secondaryDriver !== '') {
    $secDriver = strtolower($secondaryDriver);
    $secDb = (string) Env::get('DB_SECONDARY_DATABASE', 'database/secondary.sqlite');
    $connections['secondary'] = [
        'driver' => $secDriver,
        'host' => (string) Env::get('DB_SECONDARY_HOST', '127.0.0.1'),
        'port' => Env::int('DB_SECONDARY_PORT', match ($secDriver) {
            'mysql', 'mariadb' => 3306,
            'pgsql', 'postgres', 'postgresql' => 5432,
            'sqlsrv', 'mssql', 'sqlserver' => 1433,
            'oci', 'oracle' => 1521,
            default => 0,
        }),
        'database' => $secDriver === 'sqlite' ? $resolvePath($secDb) : $secDb,
        'username' => (string) Env::get('DB_SECONDARY_USERNAME', ''),
        'password' => (string) Env::get('DB_SECONDARY_PASSWORD', ''),
        'charset' => (string) Env::get('DB_SECONDARY_CHARSET', ''),
        'schema' => Env::get('DB_SECONDARY_SCHEMA'),
    ];
}

return [
    'default' => $defaultDriver,
    'auto_create_sqlite' => Env::bool('DB_AUTO_CREATE_SQLITE', true),
    'connections' => $connections,
];
