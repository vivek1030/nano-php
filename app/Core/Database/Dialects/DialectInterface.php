<?php

declare(strict_types=1);

namespace App\Core\Database\Dialects;

use App\Core\Database\Jpa\ColumnMetadata;
use App\Core\Database\Jpa\EntityMetadata;
use PDO;

/**
 * Abstracts SQL syntax, DSN construction, and DDL generation across database engines.
 */
interface DialectInterface
{
    public function driver(): string;

    public function quoteIdentifier(string $identifier): string;

    public function compileLimitOffset(?int $limit, ?int $offset, bool $hasOrderBy = false): string;

    public function compileColumnDefinition(ColumnMetadata $column): string;

    public function compileCreateTable(EntityMetadata $metadata, bool $ifNotExists = true): string;

    public function compileDropTable(string $tableName, bool $ifExists = true): string;

    public function supportsReturning(): bool;

    public function compileInsertReturning(string $sql, ?string $idColumn): string;

    /**
     * @param array<string, mixed> $config
     */
    public function buildDsn(array $config): string;

    /**
     * @param array<string, mixed> $config
     */
    public function configurePdo(PDO $pdo, array $config): void;
}
