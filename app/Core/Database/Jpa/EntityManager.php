<?php

declare(strict_types=1);

namespace App\Core\Database\Jpa;

use App\Core\Database\Connection;
use App\Core\Database\ConnectionManager;
use App\Core\Database\QueryBuilder;
use App\Core\Database\Repository;
use Closure;
use InvalidArgumentException;

/**
 * Coordinates entity persistence, schema synchronization, custom queries, and multi-DB routing.
 */
final class EntityManager
{
    private readonly MetadataFactory $metadataFactory;
    private readonly EntityMapper $mapper;

    /** @var array<string, Repository<object, mixed>> */
    private array $repositories = [];

    public function __construct(
        private readonly ConnectionManager $connections,
        ?MetadataFactory $metadataFactory = null,
        ?EntityMapper $mapper = null,
        private readonly ?string $connectionOverride = null,
    ) {
        $this->metadataFactory = $metadataFactory ?? new MetadataFactory();
        $this->mapper = $mapper ?? new EntityMapper();
    }

    public function connection(?string $name = null): Connection
    {
        return $this->connections->connection($name ?? $this->connectionOverride);
    }

    public function forConnection(string $connectionName): self
    {
        return new self(
            $this->connections,
            $this->metadataFactory,
            $this->mapper,
            $connectionName
        );
    }

    /**
     * @param class-string $entityClass
     */
    public function metadata(string $entityClass): EntityMetadata
    {
        return $this->metadataFactory->getMetadata($entityClass);
    }

    public function mapper(): EntityMapper
    {
        return $this->mapper;
    }

    /**
     * Resolves the Connection used by an entity unless explicitly overridden.
     *
     * @param class-string $entityClass
     */
    public function connectionForEntity(string $entityClass, ?string $connection = null): Connection
    {
        $meta = $this->metadata($entityClass);
        $target = $connection ?? $this->connectionOverride ?? $meta->connection;
        return $this->connections->connection($target);
    }

    /**
     * Creates tables for the given entity classes if they do not exist yet.
     *
     * @param class-string ...$entityClasses
     */
    public function syncSchema(string ...$entityClasses): void
    {
        foreach ($entityClasses as $entityClass) {
            $meta = $this->metadata($entityClass);
            $conn = $this->connectionForEntity($entityClass);
            $ddl = $conn->dialect()->compileCreateTable($meta, true);
            $conn->statement($ddl);
        }
    }

    /**
     * Drops tables for the given entity classes if they exist.
     *
     * @param class-string ...$entityClasses
     */
    public function dropSchema(string ...$entityClasses): void
    {
        foreach ($entityClasses as $entityClass) {
            $meta = $this->metadata($entityClass);
            $conn = $this->connectionForEntity($entityClass);
            $ddl = $conn->dialect()->compileDropTable($meta->qualifiedTableName(), true);
            $conn->statement($ddl);
        }
    }

    /**
     * Returns a Laravel-style QueryBuilder hydrated into instances of $entityClass.
     *
     * @param class-string $entityClass
     */
    public function query(string $entityClass, ?string $connection = null): QueryBuilder
    {
        $meta = $this->metadata($entityClass);
        $conn = $this->connectionForEntity($entityClass, $connection);

        return new QueryBuilder(
            $conn,
            $meta,
            fn (array $row): object => $this->mapper->hydrate($meta, $row)
        );
    }

    /**
     * @template T of object
     * @param class-string<T> $entityClass
     * @return T|null
     */
    public function find(string $entityClass, int|string $id, ?string $connection = null): ?object
    {
        /** @var T|null */
        return $this->query($entityClass, $connection)->find($id);
    }

    /**
     * @template T of object
     * @param class-string<T> $entityClass
     * @return list<T>
     */
    public function findAll(string $entityClass, ?string $connection = null): array
    {
        /** @var list<T> */
        return $this->query($entityClass, $connection)->get();
    }

    /**
     * Persists a new entity (INSERT) or updates an existing one (UPDATE).
     *
     * @template T of object
     * @param T $entity
     * @return T
     */
    public function save(object $entity, ?string $connection = null): object
    {
        $entityClass = $entity::class;
        $meta = $this->metadata($entityClass);
        $idCol = $meta->requireIdColumn();
        $idVal = $this->mapper->getIdValue($meta, $entity);

        $isInsert = $idVal === null || $idVal === '';

        // For manually assigned IDs (GenerationType::NONE or pre-set UUID), check existence first.
        if (!$isInsert && in_array($idCol->generationType, [GenerationType::NONE, GenerationType::UUID], true)) {
            $exists = $this->query($entityClass, $connection)
                ->where($idCol->columnName, '=', $idVal)
                ->exists();
            $isInsert = !$exists;
        }

        $qb = $this->query($entityClass, $connection);

        if ($isInsert) {
            $values = $this->mapper->extractForSave($meta, $entity, true);
            $isAutoInc = $idCol->generationType === GenerationType::IDENTITY
                || ($idCol->generationType === GenerationType::AUTO && in_array($idCol->dbType, ['int', 'integer', 'bigint'], true));

            if ($isAutoInc && !array_key_exists($idCol->columnName, $values)) {
                $newId = $qb->insertGetId($values, $idCol->columnName);
                $this->mapper->setIdValue($meta, $entity, $newId);
            } else {
                $qb->insert($values);
            }

            return $entity;
        }

        $values = $this->mapper->extractForSave($meta, $entity, false);
        if ($values !== []) {
            $qb->where($idCol->columnName, '=', $idVal)->update($values);
        }

        return $entity;
    }

    /**
     * @template T of object
     * @param iterable<T> $entities
     * @return list<T>
     */
    public function saveAll(iterable $entities, ?string $connection = null): array
    {
        $list = [];
        foreach ($entities as $entity) {
            $list[] = $entity;
        }

        if ($list === []) {
            return [];
        }

        $firstClass = $list[0]::class;
        return $this->connectionForEntity($firstClass, $connection)->transaction(function () use ($list, $connection): array {
            $saved = [];
            foreach ($list as $entity) {
                $saved[] = $this->save($entity, $connection);
            }
            return $saved;
        });
    }

    public function delete(object $entity, ?string $connection = null): int
    {
        $meta = $this->metadata($entity::class);
        $idCol = $meta->requireIdColumn();
        $idVal = $this->mapper->getIdValue($meta, $entity);

        if ($idVal === null) {
            return 0;
        }

        return $this->query($entity::class, $connection)
            ->where($idCol->columnName, '=', $idVal)
            ->delete();
    }

    /**
     * @param class-string $entityClass
     */
    public function deleteById(string $entityClass, int|string $id, ?string $connection = null): int
    {
        $meta = $this->metadata($entityClass);
        $idCol = $meta->requireIdColumn();

        return $this->query($entityClass, $connection)
            ->where($idCol->columnName, '=', $id)
            ->delete();
    }

    /**
     * Executes a custom SQL SELECT and hydrates results as entity objects.
     *
     * @template T of object
     * @param class-string<T> $entityClass
     * @param array<int|string, mixed> $bindings
     * @return list<T>
     */
    public function rawQuery(string $entityClass, string $sql, array $bindings = [], ?string $connection = null): array
    {
        $meta = $this->metadata($entityClass);
        $rows = $this->connectionForEntity($entityClass, $connection)->select($sql, $bindings);

        /** @var list<T> */
        return array_map(
            fn (array $row): object => $this->mapper->hydrate($meta, $row),
            $rows
        );
    }

    /**
     * Executes a custom SQL SELECT and returns raw associative rows.
     *
     * @param array<int|string, mixed> $bindings
     * @return list<array<string, mixed>>
     */
    public function rawSelect(string $sql, array $bindings = [], ?string $connection = null): array
    {
        return $this->connection($connection)->select($sql, $bindings);
    }

    /**
     * Executes a custom SQL INSERT/UPDATE/DELETE statement and returns affected row count.
     *
     * @param array<int|string, mixed> $bindings
     */
    public function rawExecute(string $sql, array $bindings = [], ?string $connection = null): int
    {
        return $this->connection($connection)->affectingStatement($sql, $bindings);
    }

    /**
     * @template T
     * @param Closure(\App\Core\Database\Connection): T $callback
     * @return T
     */
    public function transaction(Closure $callback, ?string $connection = null): mixed
    {
        return $this->connection($connection)->transaction($callback);
    }

    /**
     * @template TRepo of Repository
     * @param class-string<TRepo> $repositoryClass
     * @return TRepo
     */
    public function getRepository(string $repositoryClass, ?string $connection = null): Repository
    {
        if (!is_subclass_of($repositoryClass, Repository::class)) {
            throw new InvalidArgumentException("Class [{$repositoryClass}] must extend Repository.");
        }

        $cacheKey = $repositoryClass . '@' . ($connection ?? $this->connectionOverride ?? '__default__');
        if (isset($this->repositories[$cacheKey])) {
            /** @var TRepo */
            return $this->repositories[$cacheKey];
        }

        /** @var TRepo $repo */
        $repo = new $repositoryClass($this, null, $connection ?? $this->connectionOverride);
        $this->repositories[$cacheKey] = $repo;

        return $repo;
    }
}
