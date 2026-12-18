<?php

declare(strict_types=1);

namespace App\Core\Database\Dialects;

use App\Core\Database\Jpa\ColumnMetadata;
use App\Core\Database\Jpa\EntityMetadata;
use App\Core\Database\Jpa\GenerationType;
use PDO;

/**
 * Shared SQL compilation logic across database dialects.
 */
abstract class AbstractDialect implements DialectInterface
{
    abstract protected function openQuote(): string;

    abstract protected function closeQuote(): string;

    abstract protected function mapColumnType(ColumnMetadata $column): string;

    abstract protected function autoIncrementClause(ColumnMetadata $column): string;

    public function quoteIdentifier(string $identifier): string
    {
        $trimmed = trim($identifier);
        if ($trimmed === '*') {
            return '*';
        }

        if (preg_match('/^(.+?)\s+as\s+([a-zA-Z_][a-zA-Z0-9_]*)$/i', $trimmed, $matches) === 1) {
            return $this->quoteIdentifier($matches[1]) . ' AS ' . $this->quoteSegment($matches[2]);
        }

        $parts = explode('.', $trimmed);
        $quoted = array_map(fn (string $part): string => $this->quoteSegment($part), $parts);

        return implode('.', $quoted);
    }

    public function compileLimitOffset(?int $limit, ?int $offset, bool $hasOrderBy = false): string
    {
        if ($limit === null && $offset === null) {
            return '';
        }

        $parts = [];
        if ($limit !== null) {
            $parts[] = 'LIMIT ' . max(0, $limit);
        }
        if ($offset !== null) {
            $parts[] = 'OFFSET ' . max(0, $offset);
        }

        return implode(' ', $parts);
    }

    public function compileCreateTable(EntityMetadata $metadata, bool $ifNotExists = true): string
    {
        $table = $this->quoteIdentifier($metadata->qualifiedTableName());
        $prefix = $ifNotExists ? 'CREATE TABLE IF NOT EXISTS ' : 'CREATE TABLE ';

        $definitions = [];
        $hasInlinePrimaryKey = false;

        foreach ($metadata->columns as $column) {
            $def = $this->compileColumnDefinition($column);
            $definitions[] = $def;
            if (str_contains(strtoupper($def), 'PRIMARY KEY')) {
                $hasInlinePrimaryKey = true;
            }
        }

        if (!$hasInlinePrimaryKey && $metadata->idColumn !== null) {
            $definitions[] = 'PRIMARY KEY (' . $this->quoteIdentifier($metadata->idColumn->columnName) . ')';
        }

        return $prefix . $table . " (\n    " . implode(",\n    ", $definitions) . "\n)";
    }

    public function compileDropTable(string $tableName, bool $ifExists = true): string
    {
        $prefix = $ifExists ? 'DROP TABLE IF EXISTS ' : 'DROP TABLE ';
        return $prefix . $this->quoteIdentifier($tableName);
    }

    public function compileColumnDefinition(ColumnMetadata $column): string
    {
        $name = $this->quoteIdentifier($column->columnName);

        if ($column->isId && $this->isAutoIncrement($column)) {
            return $name . ' ' . $this->autoIncrementClause($column);
        }

        $parts = [$name, $this->mapColumnType($column)];

        if ($column->isId) {
            $parts[] = 'PRIMARY KEY';
        } elseif (!$column->nullable) {
            $parts[] = 'NOT NULL';
        }

        if ($column->unique && !$column->isId) {
            $parts[] = 'UNIQUE';
        }

        if ($column->hasDefault) {
            $parts[] = 'DEFAULT ' . $this->formatDefault($column->default);
        }

        return implode(' ', $parts);
    }

    public function supportsReturning(): bool
    {
        return false;
    }

    public function compileInsertReturning(string $sql, ?string $idColumn): string
    {
        return $sql;
    }

    public function configurePdo(PDO $pdo, array $config): void
    {
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    }

    protected function isAutoIncrement(ColumnMetadata $column): bool
    {
        if (!$column->isId) {
            return false;
        }

        if ($column->generationType === GenerationType::IDENTITY) {
            return true;
        }

        return $column->generationType === GenerationType::AUTO
            && in_array($column->dbType, ['int', 'integer', 'bigint'], true);
    }

    protected function formatDefault(mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return "'" . str_replace("'", "''", (string) $value) . "'";
    }

    private function quoteSegment(string $segment): string
    {
        $trimmed = trim($segment);
        if ($trimmed === '*') {
            return '*';
        }

        $open = $this->openQuote();
        $close = $this->closeQuote();
        $escaped = str_replace($close, $close . $close, trim($trimmed, $open . $close));

        return $open . $escaped . $close;
    }
}
