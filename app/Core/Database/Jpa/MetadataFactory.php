<?php

declare(strict_types=1);

namespace App\Core\Database\Jpa;

use App\Core\Database\Attributes\Column;
use App\Core\Database\Attributes\CreatedAt;
use App\Core\Database\Attributes\Entity;
use App\Core\Database\Attributes\GeneratedValue;
use App\Core\Database\Attributes\Id;
use App\Core\Database\Attributes\Table;
use App\Core\Database\Attributes\Transient;
use App\Core\Database\Attributes\UpdatedAt;
use BackedEnum;
use DateTimeInterface;
use InvalidArgumentException;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionProperty;

/**
 * Parses and caches JPA attribute metadata for entity classes.
 */
final class MetadataFactory
{
    /** @var array<class-string, EntityMetadata> */
    private array $cache = [];

    /**
     * @param class-string $entityClass
     */
    public function getMetadata(string $entityClass): EntityMetadata
    {
        if (isset($this->cache[$entityClass])) {
            return $this->cache[$entityClass];
        }

        if (!class_exists($entityClass)) {
            throw new InvalidArgumentException("Entity class [{$entityClass}] does not exist.");
        }

        $refClass = new ReflectionClass($entityClass);
        $entityAttrs = $refClass->getAttributes(Entity::class);
        if ($entityAttrs === []) {
            throw new InvalidArgumentException("Class [{$entityClass}] is not marked with #[Entity].");
        }

        /** @var Entity $entityAttr */
        $entityAttr = $entityAttrs[0]->newInstance();
        $tableAttrs = $refClass->getAttributes(Table::class);
        /** @var Table|null $tableAttr */
        $tableAttr = $tableAttrs !== [] ? $tableAttrs[0]->newInstance() : null;

        $tableName = $tableAttr?->name
            ?? $entityAttr->table
            ?? self::toSnakeCase($refClass->getShortName());
        $schema = $tableAttr?->schema;
        $connection = $tableAttr?->connection ?? $entityAttr->connection;

        $columns = [];
        $idColumn = null;

        foreach ($refClass->getProperties() as $prop) {
            if ($prop->isStatic() || $prop->getAttributes(Transient::class) !== []) {
                continue;
            }

            $columnMeta = $this->buildColumnMetadata($prop);
            $columns[] = $columnMeta;

            if ($columnMeta->isId) {
                $idColumn = $columnMeta;
            }
        }

        $metadata = new EntityMetadata(
            entityClass: $entityClass,
            tableName: $tableName,
            schema: $schema,
            connection: $connection,
            columns: $columns,
            idColumn: $idColumn,
        );

        $this->cache[$entityClass] = $metadata;

        return $metadata;
    }

    private function buildColumnMetadata(ReflectionProperty $prop): ColumnMetadata
    {
        $colAttrs = $prop->getAttributes(Column::class);
        /** @var Column|null $colAttr */
        $colAttr = $colAttrs !== [] ? $colAttrs[0]->newInstance() : null;

        $isId = $prop->getAttributes(Id::class) !== [];
        $genAttrs = $prop->getAttributes(GeneratedValue::class);
        $generationType = $genAttrs !== []
            ? $genAttrs[0]->newInstance()->strategy
            : GenerationType::NONE;

        $createdAtAttrs = $prop->getAttributes(CreatedAt::class);
        $isCreatedAt = $createdAtAttrs !== [];
        /** @var CreatedAt|null $createdAtAttr */
        $createdAtAttr = $isCreatedAt ? $createdAtAttrs[0]->newInstance() : null;

        $updatedAtAttrs = $prop->getAttributes(UpdatedAt::class);
        $isUpdatedAt = $updatedAtAttrs !== [];
        /** @var UpdatedAt|null $updatedAtAttr */
        $updatedAtAttr = $isUpdatedAt ? $updatedAtAttrs[0]->newInstance() : null;

        $typeInfo = $this->resolvePhpType($prop);
        $columnName = $colAttr?->name
            ?? $createdAtAttr?->column
            ?? $updatedAtAttr?->column
            ?? self::toSnakeCase($prop->getName());

        $dbType = $colAttr?->type !== null
            ? strtolower($colAttr->type)
            : $this->inferDbType($typeInfo['phpType'], $typeInfo['enumClass'], $generationType);

        $nullable = $colAttr?->nullable ?? $typeInfo['allowsNull'];
        if ($isId) {
            $nullable = false;
        }

        $hasDefault = $colAttr !== null && $colAttr->default !== Column::NO_DEFAULT;
        $default = $hasDefault ? $colAttr->default : null;

        return new ColumnMetadata(
            propertyName: $prop->getName(),
            columnName: $columnName,
            phpType: $typeInfo['phpType'],
            dbType: $dbType,
            isId: $isId,
            generationType: $generationType,
            nullable: $nullable,
            unique: $colAttr?->unique ?? false,
            length: $colAttr?->length,
            precision: $colAttr?->precision,
            scale: $colAttr?->scale,
            default: $default,
            hasDefault: $hasDefault,
            isCreatedAt: $isCreatedAt,
            isUpdatedAt: $isUpdatedAt,
            enumClass: $typeInfo['enumClass'],
        );
    }

    /**
     * @return array{phpType: string, allowsNull: bool, enumClass: ?string}
     */
    private function resolvePhpType(ReflectionProperty $prop): array
    {
        $type = $prop->getType();
        if (!$type instanceof ReflectionNamedType) {
            return ['phpType' => 'mixed', 'allowsNull' => true, 'enumClass' => null];
        }

        $name = $type->getName();
        $allowsNull = $type->allowsNull();

        if (!$type->isBuiltin() && enum_exists($name) && is_subclass_of($name, BackedEnum::class)) {
            return ['phpType' => 'enum', 'allowsNull' => $allowsNull, 'enumClass' => $name];
        }

        return ['phpType' => $name, 'allowsNull' => $allowsNull, 'enumClass' => null];
    }

    private function inferDbType(string $phpType, ?string $enumClass, GenerationType $generationType): string
    {
        if ($generationType === GenerationType::UUID) {
            return 'uuid';
        }

        if ($enumClass !== null) {
            return 'string';
        }

        if (is_a($phpType, DateTimeInterface::class, true)) {
            return 'datetime';
        }

        return match ($phpType) {
            'int' => 'integer',
            'float' => 'float',
            'bool' => 'boolean',
            'array' => 'json',
            default => 'string',
        };
    }

    public static function toSnakeCase(string $value): string
    {
        $snake = (string) preg_replace('/(?<!^)[A-Z]/', '_$0', $value);
        return strtolower($snake);
    }
}
