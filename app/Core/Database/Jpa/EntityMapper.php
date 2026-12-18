<?php

declare(strict_types=1);

namespace App\Core\Database\Jpa;

use BackedEnum;
use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use ReflectionClass;
use ReflectionProperty;

/**
 * Hydrates database rows into JPA entity objects and extracts entity properties for persistence.
 */
final class EntityMapper
{
    /** @var array<string, ReflectionProperty> */
    private array $propertyCache = [];

    /**
     * @param array<string, mixed> $row
     */
    public function hydrate(EntityMetadata $metadata, array $row): object
    {
        $refClass = new ReflectionClass($metadata->entityClass);
        $entity = $refClass->newInstanceWithoutConstructor();

        foreach ($metadata->columns as $col) {
            if (!array_key_exists($col->columnName, $row)) {
                continue;
            }

            $value = $this->castToPhp($row[$col->columnName], $col);
            $prop = $this->getProperty($metadata->entityClass, $col->propertyName);
            $prop->setValue($entity, $value);
        }

        return $entity;
    }

    /**
     * @return array<string, mixed>
     */
    public function extractForSave(EntityMetadata $metadata, object $entity, bool $isInsert): array
    {
        $now = new DateTimeImmutable();
        $values = [];

        foreach ($metadata->columns as $col) {
            $prop = $this->getProperty($metadata->entityClass, $col->propertyName);
            $isInitialized = $prop->isInitialized($entity);
            $val = $isInitialized ? $prop->getValue($entity) : null;

            if ($col->isId) {
                if ($isInsert) {
                    if ($col->generationType === GenerationType::UUID && ($val === null || $val === '')) {
                        $val = self::generateUuidV4();
                        $prop->setValue($entity, $val);
                    } elseif ($this->isAutoIncrementColumn($col) && $val === null) {
                        continue;
                    }
                } else {
                    continue;
                }
            }

            if ($col->isCreatedAt && $isInsert && $val === null) {
                $val = $this->makeTimestampForColumn($col, $now);
                $prop->setValue($entity, $val);
            }

            if ($col->isUpdatedAt) {
                $val = $this->makeTimestampForColumn($col, $now);
                $prop->setValue($entity, $val);
            }

            if (!$isInitialized && !$col->isCreatedAt && !$col->isUpdatedAt) {
                if ($col->hasDefault) {
                    $val = $col->default;
                } elseif ($col->nullable) {
                    $val = null;
                } else {
                    continue;
                }
            }

            $values[$col->columnName] = $this->castToDb($val, $col);
        }

        return $values;
    }

    public function getIdValue(EntityMetadata $metadata, object $entity): mixed
    {
        $idCol = $metadata->requireIdColumn();
        $prop = $this->getProperty($metadata->entityClass, $idCol->propertyName);

        return $prop->isInitialized($entity) ? $prop->getValue($entity) : null;
    }

    public function setIdValue(EntityMetadata $metadata, object $entity, int|string $id): void
    {
        $idCol = $metadata->requireIdColumn();
        $prop = $this->getProperty($metadata->entityClass, $idCol->propertyName);
        $prop->setValue($entity, $this->castToPhp($id, $idCol));
    }

    private function isAutoIncrementColumn(ColumnMetadata $col): bool
    {
        if ($col->generationType === GenerationType::IDENTITY) {
            return true;
        }

        return $col->generationType === GenerationType::AUTO
            && in_array($col->dbType, ['int', 'integer', 'bigint'], true);
    }

    private function makeTimestampForColumn(ColumnMetadata $col, DateTimeImmutable $now): mixed
    {
        if ($col->phpType === DateTime::class) {
            return DateTime::createFromImmutable($now);
        }
        if ($col->phpType === 'string') {
            return $now->format('Y-m-d H:i:s');
        }
        if ($col->phpType === 'int') {
            return $now->getTimestamp();
        }

        return $now;
    }

    private function castToPhp(mixed $value, ColumnMetadata $col): mixed
    {
        if ($value === null) {
            return null;
        }

        if ($col->enumClass !== null) {
            /** @var class-string<BackedEnum> $enumClass */
            $enumClass = $col->enumClass;
            return is_int($value) || is_string($value)
                ? $enumClass::from(is_numeric($value) && $this->enumUsesIntBacking($enumClass) ? (int) $value : $value)
                : $value;
        }

        if ($col->phpType === DateTimeImmutable::class) {
            return $value instanceof DateTimeImmutable ? $value : new DateTimeImmutable((string) $value);
        }

        if ($col->phpType === DateTime::class) {
            return $value instanceof DateTime ? $value : new DateTime((string) $value);
        }

        return match ($col->phpType) {
            'int' => (int) $value,
            'float' => (float) $value,
            'bool' => $this->toBool($value),
            'array' => is_array($value) ? $value : (json_decode((string) $value, true) ?? []),
            'string' => (string) $value,
            default => $value,
        };
    }

    private function castToDb(mixed $value, ColumnMetadata $col): mixed
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof BackedEnum) {
            return $value->value;
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        if (is_array($value) || $col->dbType === 'json') {
            return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        }

        if (is_bool($value)) {
            return $value;
        }

        return $value;
    }

    private function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (int) $value !== 0;
        }

        return in_array(strtolower((string) $value), ['1', 'true', 't', 'yes', 'on'], true);
    }

    /**
     * @param class-string<BackedEnum> $enumClass
     */
    private function enumUsesIntBacking(string $enumClass): bool
    {
        $cases = $enumClass::cases();
        return $cases !== [] && is_int($cases[0]->value);
    }

    /**
     * @param class-string $className
     */
    private function getProperty(string $className, string $propertyName): ReflectionProperty
    {
        $key = $className . '::' . $propertyName;
        if (!isset($this->propertyCache[$key])) {
            $this->propertyCache[$key] = new ReflectionProperty($className, $propertyName);
        }

        return $this->propertyCache[$key];
    }

    private static function generateUuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
