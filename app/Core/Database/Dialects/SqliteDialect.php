<?php

declare(strict_types=1);

namespace App\Core\Database\Dialects;

use App\Core\Database\Jpa\ColumnMetadata;
use PDO;

final class SqliteDialect extends AbstractDialect
{
    public function driver(): string
    {
        return 'sqlite';
    }

    protected function openQuote(): string
    {
        return '"';
    }

    protected function closeQuote(): string
    {
        return '"';
    }

    protected function mapColumnType(ColumnMetadata $column): string
    {
        return match ($column->dbType) {
            'int', 'integer', 'bigint', 'bool', 'boolean' => 'INTEGER',
            'float', 'double', 'decimal' => 'REAL',
            default => 'TEXT',
        };
    }

    protected function autoIncrementClause(ColumnMetadata $column): string
    {
        return 'INTEGER PRIMARY KEY AUTOINCREMENT';
    }

    public function compileLimitOffset(?int $limit, ?int $offset, bool $hasOrderBy = false): string
    {
        if ($limit === null && $offset !== null) {
            return 'LIMIT -1 OFFSET ' . max(0, $offset);
        }

        return parent::compileLimitOffset($limit, $offset, $hasOrderBy);
    }

    public function buildDsn(array $config): string
    {
        $database = (string) ($config['database'] ?? ':memory:');
        if ($database !== ':memory:' && !str_starts_with($database, 'file:') && ($config['auto_create'] ?? true)) {
            $dir = dirname($database);
            if ($dir !== '' && !is_dir($dir)) {
                mkdir($dir, 0777, true);
            }
        }

        return 'sqlite:' . $database;
    }

    public function configurePdo(PDO $pdo, array $config): void
    {
        parent::configurePdo($pdo, $config);

        if (($config['foreign_keys'] ?? true) === true) {
            $pdo->exec('PRAGMA foreign_keys = ON');
        }
    }
}
