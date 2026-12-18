<?php

declare(strict_types=1);

namespace App\Core\Database\Dialects;

use App\Core\Database\Jpa\ColumnMetadata;
use PDO;

final class MySqlDialect extends AbstractDialect
{
    public function driver(): string
    {
        return 'mysql';
    }

    protected function openQuote(): string
    {
        return '`';
    }

    protected function closeQuote(): string
    {
        return '`';
    }

    protected function mapColumnType(ColumnMetadata $column): string
    {
        return match ($column->dbType) {
            'int', 'integer' => 'INT',
            'bigint' => 'BIGINT',
            'bool', 'boolean' => 'TINYINT(1)',
            'float', 'double' => 'DOUBLE',
            'decimal' => sprintf('DECIMAL(%d,%d)', $column->precision ?? 10, $column->scale ?? 2),
            'text' => 'TEXT',
            'datetime', 'timestamp' => 'DATETIME',
            'date' => 'DATE',
            'json' => 'JSON',
            'uuid' => 'CHAR(36)',
            default => sprintf('VARCHAR(%d)', $column->length ?? 255),
        };
    }

    protected function autoIncrementClause(ColumnMetadata $column): string
    {
        $type = $column->dbType === 'bigint' ? 'BIGINT UNSIGNED' : 'INT UNSIGNED';
        return $type . ' NOT NULL AUTO_INCREMENT PRIMARY KEY';
    }

    public function compileLimitOffset(?int $limit, ?int $offset, bool $hasOrderBy = false): string
    {
        if ($limit === null && $offset !== null) {
            return 'LIMIT 18446744073709551615 OFFSET ' . max(0, $offset);
        }

        return parent::compileLimitOffset($limit, $offset, $hasOrderBy);
    }

    public function buildDsn(array $config): string
    {
        $charset = (string) ($config['charset'] ?? 'utf8mb4');
        $database = (string) ($config['database'] ?? '');

        if (!empty($config['unix_socket'])) {
            return sprintf(
                'mysql:unix_socket=%s;dbname=%s;charset=%s',
                (string) $config['unix_socket'],
                $database,
                $charset
            );
        }

        return sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            (string) ($config['host'] ?? '127.0.0.1'),
            (int) ($config['port'] ?? 3306),
            $database,
            $charset
        );
    }

    public function configurePdo(PDO $pdo, array $config): void
    {
        parent::configurePdo($pdo, $config);
        $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    }
}
