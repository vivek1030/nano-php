<?php

declare(strict_types=1);

namespace App\Core\Database\Dialects;

use App\Core\Database\Jpa\ColumnMetadata;

final class SqlServerDialect extends AbstractDialect
{
    public function driver(): string
    {
        return 'sqlsrv';
    }

    protected function openQuote(): string
    {
        return '[';
    }

    protected function closeQuote(): string
    {
        return ']';
    }

    protected function mapColumnType(ColumnMetadata $column): string
    {
        return match ($column->dbType) {
            'int', 'integer' => 'INT',
            'bigint' => 'BIGINT',
            'bool', 'boolean' => 'BIT',
            'float', 'double' => 'FLOAT',
            'decimal' => sprintf('DECIMAL(%d,%d)', $column->precision ?? 10, $column->scale ?? 2),
            'text', 'json' => 'NVARCHAR(MAX)',
            'datetime', 'timestamp' => 'DATETIME2',
            'date' => 'DATE',
            'uuid' => 'UNIQUEIDENTIFIER',
            default => sprintf('NVARCHAR(%d)', $column->length ?? 255),
        };
    }

    protected function autoIncrementClause(ColumnMetadata $column): string
    {
        $type = $column->dbType === 'bigint' ? 'BIGINT' : 'INT';
        return $type . ' IDENTITY(1,1) PRIMARY KEY';
    }

    public function compileLimitOffset(?int $limit, ?int $offset, bool $hasOrderBy = false): string
    {
        if ($limit === null && $offset === null) {
            return '';
        }

        $prefix = $hasOrderBy ? '' : 'ORDER BY (SELECT NULL) ';
        $resolvedOffset = max(0, $offset ?? 0);

        if ($limit === null) {
            return "{$prefix}OFFSET {$resolvedOffset} ROWS";
        }

        return sprintf('%sOFFSET %d ROWS FETCH NEXT %d ROWS ONLY', $prefix, $resolvedOffset, max(0, $limit));
    }

    public function buildDsn(array $config): string
    {
        $host = (string) ($config['host'] ?? '127.0.0.1');
        $port = (int) ($config['port'] ?? 1433);
        $database = (string) ($config['database'] ?? '');
        $trust = ($config['trust_server_certificate'] ?? true) ? 'yes' : 'no';

        return "sqlsrv:Server={$host},{$port};Database={$database};TrustServerCertificate={$trust}";
    }
}
