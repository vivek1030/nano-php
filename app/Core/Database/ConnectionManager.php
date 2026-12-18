<?php

declare(strict_types=1);

namespace App\Core\Database;

use App\Core\Database\Dialects\DialectInterface;
use App\Core\Database\Dialects\MySqlDialect;
use App\Core\Database\Dialects\OracleDialect;
use App\Core\Database\Dialects\PostgresDialect;
use App\Core\Database\Dialects\SqlServerDialect;
use App\Core\Database\Dialects\SqliteDialect;
use InvalidArgumentException;

/**
 * Manages multiple named database connections and resolves SQL dialects.
 */
final class ConnectionManager
{
    private static ?self $instance = null;

    private string $defaultConnection;
    private bool $autoCreateSqlite;

    /** @var array<string, array<string, mixed>> */
    private array $configs = [];

    /** @var array<string, Connection> */
    private array $connections = [];

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(array $config = [])
    {
        $this->defaultConnection = (string) ($config['default'] ?? 'sqlite');
        $this->autoCreateSqlite = (bool) ($config['auto_create_sqlite'] ?? true);

        if (isset($config['connections']) && is_array($config['connections'])) {
            foreach ($config['connections'] as $name => $connConfig) {
                if (is_array($connConfig)) {
                    $this->configs[(string) $name] = $connConfig;
                }
            }
        }
    }

    public static function setInstance(?self $manager): void
    {
        self::$instance = $manager;
    }

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self([
                'default' => 'sqlite',
                'connections' => [
                    'sqlite' => [
                        'driver' => 'sqlite',
                        'database' => ':memory:',
                    ],
                ],
            ]);
        }

        return self::$instance;
    }

    public function getDefaultConnectionName(): string
    {
        return $this->defaultConnection;
    }

    public function setDefaultConnectionName(string $name): void
    {
        $this->defaultConnection = $name;
    }

    /**
     * @param array<string, mixed> $config
     */
    public function addConnection(string $name, array $config): void
    {
        $this->configs[$name] = $config;
        unset($this->connections[$name]);
    }

    public function hasConnection(string $name): bool
    {
        return isset($this->configs[$name]);
    }

    /**
     * @return string[]
     */
    public function getConnectionNames(): array
    {
        return array_keys($this->configs);
    }

    public function connection(?string $name = null): Connection
    {
        $resolvedName = ($name === null || $name === '' || $name === 'default')
            ? $this->defaultConnection
            : $name;

        if (isset($this->connections[$resolvedName])) {
            return $this->connections[$resolvedName];
        }

        if (!isset($this->configs[$resolvedName])) {
            throw new InvalidArgumentException("Database connection [{$resolvedName}] is not configured.");
        }

        $config = $this->configs[$resolvedName];
        if (!array_key_exists('auto_create', $config)) {
            $config['auto_create'] = $this->autoCreateSqlite;
        }

        $driver = strtolower((string) ($config['driver'] ?? $resolvedName));
        $dialect = self::makeDialect($driver);

        $connection = new Connection($resolvedName, $config, $dialect);
        $this->connections[$resolvedName] = $connection;

        return $connection;
    }

    public function disconnect(?string $name = null): void
    {
        if ($name === null) {
            foreach ($this->connections as $conn) {
                $conn->disconnect();
            }
            $this->connections = [];
            return;
        }

        if (isset($this->connections[$name])) {
            $this->connections[$name]->disconnect();
            unset($this->connections[$name]);
        }
    }

    public static function makeDialect(string $driver): DialectInterface
    {
        return match (strtolower($driver)) {
            'sqlite' => new SqliteDialect(),
            'mysql', 'mariadb' => new MySqlDialect(),
            'pgsql', 'postgres', 'postgresql' => new PostgresDialect(),
            'sqlsrv', 'mssql', 'sqlserver' => new SqlServerDialect(),
            'oci', 'oracle' => new OracleDialect(),
            default => throw new InvalidArgumentException("Unsupported database driver [{$driver}]."),
        };
    }
}
