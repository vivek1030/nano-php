<?php

declare(strict_types=1);

namespace App\Core\Database;

use App\Core\Database\Attributes\Query as QueryAttribute;
use App\Core\Database\Jpa\EntityManager;
use App\Core\Database\Jpa\EntityMetadata;
use BadMethodCallException;
use Closure;
use InvalidArgumentException;
use ReflectionMethod;
use RuntimeException;

/**
 * Spring Data + Laravel style repository supporting:
 * - Standard CRUD (findById, findAll, save, delete, count, existsById)
 * - Laravel-style fluent QueryBuilder (where, orWhere, whereIn, orderBy, paginate, etc.)
 * - Derived function queries (findByPriorityAndCompleted, countBy..., existsBy..., deleteBy...)
 * - Custom SQL queries via #[Query] attributes or rawQuery()/rawSelect()/rawExecute()
 * - Multi-database switching via #[Table(connection: ...)] or onConnection('secondary')
 *
 * @template TEntity of object
 * @template TId of int|string
 */
class Repository
{
    /** @var class-string<TEntity> */
    protected static string $entity = '';

    /** @var class-string<TEntity> */
    protected readonly string $entityClass;

    protected readonly ?string $connectionName;

    /**
     * @param class-string<TEntity>|null $entityClass
     */
    public function __construct(
        protected readonly EntityManager $em,
        ?string $entityClass = null,
        ?string $connectionName = null,
    ) {
        $resolved = $entityClass ?? static::$entity;
        if ($resolved === '') {
            throw new InvalidArgumentException(
                static::class . ' must define protected static string $entity or pass $entityClass to constructor.'
            );
        }

        $this->entityClass = $resolved;
        $this->connectionName = $connectionName;
    }

    /**
     * Returns a copy of this repository bound to a different configured database connection.
     *
     * @return static
     */
    public function onConnection(string $connectionName): static
    {
        return new static($this->em, $this->entityClass, $connectionName);
    }

    public function connection(): Connection
    {
        return $this->em->connectionForEntity($this->entityClass, $this->connectionName);
    }

    public function entityManager(): EntityManager
    {
        return $this->em;
    }

    public function metadata(): EntityMetadata
    {
        return $this->em->metadata($this->entityClass);
    }

    public function createTable(): void
    {
        $meta = $this->metadata();
        $conn = $this->connection();
        $conn->statement($conn->dialect()->compileCreateTable($meta, true));
    }

    public function dropTable(): void
    {
        $meta = $this->metadata();
        $conn = $this->connection();
        $conn->statement($conn->dialect()->compileDropTable($meta->qualifiedTableName(), true));
    }

    // -------------------------------------------------------------------------
    // Spring Data JPA CRUD
    // -------------------------------------------------------------------------

    /**
     * @param TId $id
     * @return TEntity|null
     */
    public function findById(int|string $id): ?object
    {
        return $this->em->find($this->entityClass, $id, $this->connectionName);
    }

    /**
     * @param TId $id
     * @return TEntity
     */
    public function findByIdOrFail(int|string $id): object
    {
        $entity = $this->findById($id);
        if ($entity === null) {
            throw new RuntimeException("{$this->entityClass} with ID [{$id}] was not found.");
        }

        return $entity;
    }

    /**
     * @return list<TEntity>
     */
    public function findAll(): array
    {
        return $this->em->findAll($this->entityClass, $this->connectionName);
    }

    /**
     * @param array<int, TId> $ids
     * @return list<TEntity>
     */
    public function findAllById(array $ids): array
    {
        $idCol = $this->metadata()->requireIdColumn()->columnName;
        /** @var list<TEntity> */
        return $this->query()->whereIn($idCol, $ids)->get();
    }

    /**
     * @param TEntity $entity
     * @return TEntity
     */
    public function save(object $entity): object
    {
        return $this->em->save($entity, $this->connectionName);
    }

    /**
     * @param iterable<TEntity> $entities
     * @return list<TEntity>
     */
    public function saveAll(iterable $entities): array
    {
        return $this->em->saveAll($entities, $this->connectionName);
    }

    /**
     * @param TEntity $entity
     */
    public function delete(object $entity): int
    {
        return $this->em->delete($entity, $this->connectionName);
    }

    /**
     * @param TId $id
     */
    public function deleteById(int|string $id): int
    {
        return $this->em->deleteById($this->entityClass, $id, $this->connectionName);
    }

    public function deleteAll(): int
    {
        return $this->query()->delete();
    }

    public function count(): int
    {
        return $this->query()->count();
    }

    /**
     * @param TId $id
     */
    public function existsById(int|string $id): bool
    {
        $idCol = $this->metadata()->requireIdColumn()->columnName;
        return $this->query()->where($idCol, '=', $id)->exists();
    }

    // -------------------------------------------------------------------------
    // Laravel-style Fluent Query Methods
    // -------------------------------------------------------------------------

    public function query(): QueryBuilder
    {
        return $this->em->query($this->entityClass, $this->connectionName);
    }

    /**
     * @param string|RawExpression|array<int, string|RawExpression> ...$columns
     */
    public function select(string|RawExpression|array ...$columns): QueryBuilder
    {
        return $this->query()->select(...$columns);
    }

    /**
     * @param string|Closure(QueryBuilder): void|array<string, mixed> $column
     */
    public function where(string|Closure|array $column, mixed $operator = null, mixed $value = null): QueryBuilder
    {
        $qb = $this->query();
        return func_num_args() === 2
            ? $qb->where($column, $operator)
            : $qb->where($column, $operator, $value);
    }

    /**
     * @param string|Closure(QueryBuilder): void|array<string, mixed> $column
     */
    public function orWhere(string|Closure|array $column, mixed $operator = null, mixed $value = null): QueryBuilder
    {
        $qb = $this->query();
        return func_num_args() === 2
            ? $qb->orWhere($column, $operator)
            : $qb->orWhere($column, $operator, $value);
    }

    /**
     * @param array<int, mixed> $values
     */
    public function whereIn(string $column, array $values): QueryBuilder
    {
        return $this->query()->whereIn($column, $values);
    }

    /**
     * @param array<int, mixed> $values
     */
    public function whereNotIn(string $column, array $values): QueryBuilder
    {
        return $this->query()->whereNotIn($column, $values);
    }

    public function whereNull(string $column): QueryBuilder
    {
        return $this->query()->whereNull($column);
    }

    public function whereNotNull(string $column): QueryBuilder
    {
        return $this->query()->whereNotNull($column);
    }

    /**
     * @param array{0: mixed, 1: mixed} $values
     */
    public function whereBetween(string $column, array $values): QueryBuilder
    {
        return $this->query()->whereBetween($column, $values);
    }

    public function whereLike(string $column, string $pattern): QueryBuilder
    {
        return $this->query()->whereLike($column, $pattern);
    }

    /**
     * @param array<int|string, mixed> $bindings
     */
    public function whereRaw(string $sql, array $bindings = []): QueryBuilder
    {
        return $this->query()->whereRaw($sql, $bindings);
    }

    public function orderBy(string $column, string $direction = 'asc'): QueryBuilder
    {
        return $this->query()->orderBy($column, $direction);
    }

    public function orderByDesc(string $column): QueryBuilder
    {
        return $this->query()->orderByDesc($column);
    }

    public function latest(string $column = 'created_at'): QueryBuilder
    {
        return $this->query()->latest($column);
    }

    public function oldest(string $column = 'created_at'): QueryBuilder
    {
        return $this->query()->oldest($column);
    }

    public function limit(int $limit): QueryBuilder
    {
        return $this->query()->limit($limit);
    }

    public function offset(int $offset): QueryBuilder
    {
        return $this->query()->offset($offset);
    }

    /**
     * @return Paginator<TEntity>
     */
    public function paginate(int $perPage = 15, int $page = 1): Paginator
    {
        /** @var Paginator<TEntity> */
        return $this->query()->paginate($perPage, $page);
    }

    /**
     * @return TEntity|null
     */
    public function first(): ?object
    {
        /** @var TEntity|null */
        return $this->query()->first();
    }

    /**
     * @return array<int|string, mixed>
     */
    public function pluck(string $column, ?string $key = null): array
    {
        return $this->query()->pluck($column, $key);
    }

    // -------------------------------------------------------------------------
    // Custom Queries (Raw SQL & #[Query] Attributes)
    // -------------------------------------------------------------------------

    /**
     * Executes a custom SQL SELECT and returns hydrated entity instances.
     *
     * @param array<int|string, mixed> $bindings
     * @return list<TEntity>
     */
    public function rawQuery(string $sql, array $bindings = []): array
    {
        return $this->em->rawQuery($this->entityClass, $sql, $bindings, $this->connectionName);
    }

    /**
     * Executes a custom SQL SELECT and returns raw associative arrays (e.g. aggregates/joins).
     *
     * @param array<int|string, mixed> $bindings
     * @return list<array<string, mixed>>
     */
    public function rawSelect(string $sql, array $bindings = []): array
    {
        return $this->connection()->select($sql, $bindings);
    }

    /**
     * Executes a custom SQL statement (UPDATE/DELETE/INSERT) and returns affected rows.
     *
     * @param array<int|string, mixed> $bindings
     */
    public function rawExecute(string $sql, array $bindings = []): int
    {
        return $this->connection()->affectingStatement($sql, $bindings);
    }

    /**
     * @template T
     * @param Closure(Connection): T $callback
     * @return T
     */
    public function transaction(Closure $callback): mixed
    {
        return $this->connection()->transaction($callback);
    }

    /**
     * Executes the SQL defined in a method's #[Query(...)] attribute.
     *
     * @param array<int|string, mixed> $bindings
     */
    protected function executeAttributeQuery(string $methodName, array $bindings = []): mixed
    {
        $refMethod = new ReflectionMethod($this, $methodName);
        $attrs = $refMethod->getAttributes(QueryAttribute::class);

        if ($attrs === []) {
            throw new RuntimeException(static::class . "::{$methodName}() does not have a #[Query] attribute.");
        }

        /** @var QueryAttribute $queryAttr */
        $queryAttr = $attrs[0]->newInstance();
        $sql = trim($queryAttr->sql);
        $connName = $this->connectionName ?? $queryAttr->connection;

        $isSelect = preg_match('/^(?:SELECT|WITH|PRAGMA)\b/i', $sql) === 1;
        if (!$isSelect) {
            return $this->em->connection($connName)->affectingStatement($sql, $bindings);
        }

        if ($queryAttr->hydrate) {
            return $this->em->rawQuery($this->entityClass, $sql, $bindings, $connName);
        }

        return $this->em->connection($connName)->select($sql, $bindings);
    }

    // -------------------------------------------------------------------------
    // Spring Data Derived Query Methods (findBy..., countBy..., existsBy..., deleteBy...)
    // -------------------------------------------------------------------------

    /**
     * Supports dynamic Spring Data derived query methods such as:
     * - findByCategory($category)
     * - findByCategoryAndPriorityLessThanEqual($category, $priority)
     * - findByNameContainingOrderByPriorityAsc($keyword)
     * - findOneByEmail($email)
     * - countByCategory($category)
     * - existsByName($name)
     * - deleteByCategory($category)
     *
     * @param array<int, mixed> $arguments
     */
    public function __call(string $method, array $arguments): mixed
    {
        if (method_exists($this, $method)) {
            $refMethod = new ReflectionMethod($this, $method);
            if ($refMethod->getAttributes(QueryAttribute::class) !== []) {
                $bindings = [];
                foreach ($refMethod->getParameters() as $idx => $param) {
                    $name = $param->getName();
                    if (array_key_exists($name, $arguments)) {
                        $bindings[$name] = $arguments[$name];
                    } elseif (array_key_exists($idx, $arguments)) {
                        $bindings[$name] = $arguments[$idx];
                    } elseif ($param->isDefaultValueAvailable()) {
                        $bindings[$name] = $param->getDefaultValue();
                    }
                }

                return $this->executeAttributeQuery($method, $bindings);
            }
        }

        if (preg_match('/^(find|findAll|findOne|count|exists|delete)By(.+)$/', $method, $matches) !== 1) {
            throw new BadMethodCallException('Call to undefined repository method ' . static::class . "::{$method}()");
        }

        $action = $matches[1];
        $expression = $matches[2];

        $orderClause = null;
        if (preg_match('/^(.+?)OrderBy([A-Z][a-zA-Z0-9_]*)(Asc|Desc)?$/', $expression, $orderMatch) === 1) {
            $expression = $orderMatch[1];
            $orderClause = [
                'field' => lcfirst($orderMatch[2]),
                'dir' => strtolower($orderMatch[3] ?? 'asc'),
            ];
        }

        $qb = $this->applyDerivedCriteria($this->query(), $expression, $arguments);

        if ($orderClause !== null) {
            $qb->orderBy($orderClause['field'], $orderClause['dir']);
        }

        return match ($action) {
            'findOne' => $qb->first(),
            'count' => $qb->count(),
            'exists' => $qb->exists(),
            'delete' => $qb->delete(),
            default => $qb->get(),
        };
    }

    /**
     * @param array<int, mixed> $arguments
     */
    private function applyDerivedCriteria(QueryBuilder $qb, string $expression, array $arguments): QueryBuilder
    {
        $tokens = preg_split('/(And|Or)(?=[A-Z])/', $expression, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($tokens === false) {
            throw new BadMethodCallException("Invalid derived query expression [{$expression}].");
        }

        $argIndex = 0;
        $boolean = 'AND';

        foreach ($tokens as $token) {
            if ($token === 'And') {
                $boolean = 'AND';
                continue;
            }
            if ($token === 'Or') {
                $boolean = 'OR';
                continue;
            }

            [$field, $op] = $this->parseCriterion($token);
            $col = $this->metadata()->resolveColumnName($field);

            if ($op === 'IsNull' || $op === 'Null') {
                $qb->whereNull($col, $boolean);
                continue;
            }
            if ($op === 'IsNotNull' || $op === 'NotNull') {
                $qb->whereNotNull($col, $boolean);
                continue;
            }

            if (!array_key_exists($argIndex, $arguments)) {
                throw new InvalidArgumentException("Missing argument #{$argIndex} for derived query [{$expression}].");
            }
            $value = $arguments[$argIndex++];

            match ($op) {
                'Not' => $qb->where($col, '!=', $value, $boolean),
                'GreaterThan' => $qb->where($col, '>', $value, $boolean),
                'GreaterThanEqual' => $qb->where($col, '>=', $value, $boolean),
                'LessThan' => $qb->where($col, '<', $value, $boolean),
                'LessThanEqual' => $qb->where($col, '<=', $value, $boolean),
                'Like' => $qb->where($col, 'LIKE', (string) $value, $boolean),
                'Containing' => $qb->where($col, 'LIKE', '%' . $value . '%', $boolean),
                'StartingWith' => $qb->where($col, 'LIKE', $value . '%', $boolean),
                'EndingWith' => $qb->where($col, 'LIKE', '%' . $value, $boolean),
                'In' => $qb->whereIn($col, (array) $value, $boolean),
                'NotIn' => $qb->whereNotIn($col, (array) $value, $boolean),
                'Between' => $qb->whereBetween($col, (array) $value, $boolean),
                default => $qb->where($col, '=', $value, $boolean),
            };
        }

        return $qb;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function parseCriterion(string $token): array
    {
        $suffixes = [
            'GreaterThanEqual',
            'LessThanEqual',
            'GreaterThan',
            'LessThan',
            'IsNotNull',
            'IsNull',
            'NotNull',
            'Null',
            'StartingWith',
            'EndingWith',
            'Containing',
            'Between',
            'NotIn',
            'Like',
            'Equals',
            'Not',
            'In',
        ];

        foreach ($suffixes as $suffix) {
            if (str_ends_with($token, $suffix) && strlen($token) > strlen($suffix)) {
                $field = substr($token, 0, -strlen($suffix));
                return [lcfirst($field), $suffix];
            }
        }

        return [lcfirst($token), 'Equals'];
    }
}
