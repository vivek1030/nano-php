<?php

declare(strict_types=1);

namespace App\Core\Database\Jpa;

/**
 * Immutable metadata describing a single mapped entity property / database column.
 */
final class ColumnMetadata
{
    public function __construct(
        public readonly string $propertyName,
        public readonly string $columnName,
        public readonly string $phpType,
        public readonly string $dbType,
        public readonly bool $isId = false,
        public readonly GenerationType $generationType = GenerationType::NONE,
        public readonly bool $nullable = true,
        public readonly bool $unique = false,
        public readonly ?int $length = null,
        public readonly ?int $precision = null,
        public readonly ?int $scale = null,
        public readonly mixed $default = null,
        public readonly bool $hasDefault = false,
        public readonly bool $isCreatedAt = false,
        public readonly bool $isUpdatedAt = false,
        public readonly ?string $enumClass = null,
    ) {
    }
}
