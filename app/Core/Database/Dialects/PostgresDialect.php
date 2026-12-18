<?php

declare(strict_types=1);

namespace App\Core\Database\Dialects;

use App\Core\Database\Jpa\ColumnMetadata;

final class PostgresDialect extends AbstractDialect
{
    public function driver(): string
    {
        return 'pgsql';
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
            'int', 'integer' => 'INTEGER',
            'bigint' => 'BIGINT',
            'bool', 'boolean' => 'BOOLEAN',
            'float', 'double' => 'DOUBLE PRECISION',
            'decimal' => sprintf('NUMERIC(%d,%d)', $column->precision ?? 10, $column->scale ?? 2),
            'text' => 'TEXT',
            'datetime', 'timestamp' => 'TIMESTAMP',
            'date' => 'DATE',
            'json' => 'JSONB',
            'uuid' => 'UUID',
            default => sprintf('VARCHAR(%d)', $column->length ?? 255),
        };
    }

    protected function autoIncrementClause(ColumnMetadata $column): string
    {
        $serial = $column->dbType === 'bigint' ? 'BIGSERIAL' : 'SERIAL';
        return $serial . ' PRIMARY KEY';
    }

    public function supportsReturning(): bool
    {
        return true;
    }

    public function compileInsertReturning(string $sql, ?string $idColumn): string
    {
        if ($idColumn === null || $idColumn === '') {
            return $sql;
        }

        return $sql . ' RETURNING ' . $this->quoteIdentifier($idColumn);
    }

    protected function formatDefault(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'TRUE' : 'FALSE';
        }

        return parent::formatDefault($value);
    }

    public function buildDsn(array $config): string
    {
        $dsn = sprintf(
            'pgsql:host=%s;port=%d;dbname=%s',
            (string) ($config['host'] ?? '127.0.0.1'),
            (int) ($config['port'] ?? 5432),
            (string) ($config['database'] ?? '')
        );

        if (!empty($config['sslmode'])) {
            $dsn .= ';sslmode=' . (string) $config['sslmode'];
        }

        return $dsn;
    }

    public function configurePdo(\PDO $pdo, array $config): void
    {
        parent::configurePdo($pdo, $config);

        if (!empty($config['schema'])) {
            $schema = $this->quoteIdentifier((string) $config['schema']);
            $pdo->exec("SET search_path TO {$schema}");
        }
    }
}
