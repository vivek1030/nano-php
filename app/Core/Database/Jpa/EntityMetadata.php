<?php

declare(strict_types=1);

namespace App\Core\Database\Jpa;

use RuntimeException;

/**
 * Immutable metadata describing a JPA-annotated entity class.
 */
final class EntityMetadata
{
    /** @var array<string, ColumnMetadata> Keyed by PHP property name */
    public readonly array $columnsByProperty;

    /** @var array<string, ColumnMetadata> Keyed by database column name */
    public readonly array $columnsByColumn;

    /**
     * @param class-string $entityClass
     * @param ColumnMetadata[] $columns
     */
    public function __construct(
        public readonly string $entityClass,
        public readonly string $tableName,
        public readonly ?string $schema = null,
        public readonly ?string $connection = null,
        public readonly array $columns = [],
        public readonly ?ColumnMetadata $idColumn = null,
    ) {
        $byProp = [];
        $byCol = [];
        foreach ($columns as $col) {
            $byProp[$col->propertyName] = $col;
            $byCol[$col->columnName] = $col;
        }
        $this->columnsByProperty = $byProp;
        $this->columnsByColumn = $byCol;
    }

    public function qualifiedTableName(): string
    {
        if ($this->schema !== null && $this->schema !== '') {
            return $this->schema . '.' . $this->tableName;
        }

        return $this->tableName;
    }

    public function requireIdColumn(): ColumnMetadata
    {
        if ($this->idColumn === null) {
            throw new RuntimeException("Entity {$this->entityClass} does not define an #[Id] property.");
        }

        return $this->idColumn;
    }

    /**
     * Resolves either a PHP property name or a database column name to its DB column name.
     */
    public function resolveColumnName(string $propertyOrColumn): string
    {
        if (isset($this->columnsByProperty[$propertyOrColumn])) {
            return $this->columnsByProperty[$propertyOrColumn]->columnName;
        }

        if (isset($this->columnsByColumn[$propertyOrColumn])) {
            return $this->columnsByColumn[$propertyOrColumn]->columnName;
        }

        return $propertyOrColumn;
    }
}
