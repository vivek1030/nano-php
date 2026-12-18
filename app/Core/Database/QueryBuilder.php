<?php

declare(strict_types=1);

namespace App\Core\Database;

use App\Core\Database\Jpa\EntityMetadata;
use Closure;
use InvalidArgumentException;

/**
 * Laravel-style fluent SQL query builder supporting raw tables and JPA-hydrated entities.
 */
final class QueryBuilder
{
    private string $table = '';
    private ?string $tableAlias = null;
    private bool $distinct = false;

    /** @var array<int, string|RawExpression> */
    private array $columns = ['*'];

    /** @var array<int, array{type: string, table: string, first: string, operator: string, second: string}> */
    private array $joins = [];

    /** @var array<int, array<string, mixed>> */
    private array $wheres = [];

    /** @var list<mixed> */
    private array $whereBindings = [];

    /** @var string[] */
    private array $groups = [];

    /** @var array<int, array{column: string, operator: string, value: mixed, boolean: string}> */
    private array $havings = [];

    /** @var list<mixed> */
    private array $havingBindings = [];

    /** @var array<int, array{column: string, direction: string}> */
    private array $orders = [];

    private ?int $limit = null;
    private ?int $offset = null;
    private bool $hydrateEntities = true;

    /** @var (Closure(array<string, mixed>): object)|null */
    private ?Closure $hydrator = null;

    public function __construct(
        private readonly Connection $connection,
        private readonly ?EntityMetadata $entityMetadata = null,
        ?Closure $hydrator = null,
    ) {
        $this->hydrator = $hydrator;
        if ($entityMetadata !== null) {
            $this->table = $entityMetadata->qualifiedTableName();
        }
    }

    public function asArrays(): self
    {
        $clone = clone $this;
        $clone->hydrateEntities = false;
        return $clone;
    }

    public function from(string $table, ?string $alias = null): self
    {
        $this->table = $table;
        $this->tableAlias = $alias;
        return $this;
    }

    /**
     * @param string|RawExpression|array<int, string|RawExpression> ...$columns
     */
    public function select(string|RawExpression|array ...$columns): self
    {
        $flat = [];
        foreach ($columns as $col) {
            if (is_array($col)) {
                foreach ($col as $nested) {
                    $flat[] = $nested;
                }
            } else {
                $flat[] = $col;
            }
        }

        $this->columns = $flat === [] ? ['*'] : $flat;
        return $this;
    }

    /**
     * @param string|RawExpression|array<int, string|RawExpression> ...$columns
     */
    public function addSelect(string|RawExpression|array ...$columns): self
    {
        if ($this->columns === ['*']) {
            $this->columns = [];
        }

        foreach ($columns as $col) {
            if (is_array($col)) {
                foreach ($col as $nested) {
                    $this->columns[] = $nested;
                }
            } else {
                $this->columns[] = $col;
            }
        }

        return $this;
    }

    public function distinct(bool $distinct = true): self
    {
        $this->distinct = $distinct;
        return $this;
    }

    public function join(string $table, string $first, string $operator, string $second, string $type = 'INNER'): self
    {
        $this->joins[] = [
            'type' => strtoupper($type),
            'table' => $table,
            'first' => $first,
            'operator' => $operator,
            'second' => $second,
        ];

        return $this;
    }

    public function leftJoin(string $table, string $first, string $operator, string $second): self
    {
        return $this->join($table, $first, $operator, $second, 'LEFT');
    }

    public function rightJoin(string $table, string $first, string $operator, string $second): self
    {
        return $this->join($table, $first, $operator, $second, 'RIGHT');
    }

    /**
     * Laravel-style where:
     * - where('name', 'Alice')
     * - where('age', '>=', 18)
     * - where(['status' => 'active', 'role' => 'admin'])
     * - where(fn(QueryBuilder $q) => $q->where(...)->orWhere(...))
     *
     * @param string|Closure(QueryBuilder): void|array<string, mixed> $column
     */
    public function where(
        string|Closure|array $column,
        mixed $operator = null,
        mixed $value = null,
        string $boolean = 'AND'
    ): self {
        if ($column instanceof Closure) {
            $nested = new self($this->connection, $this->entityMetadata, $this->hydrator);
            $column($nested);

            if ($nested->wheres !== []) {
                $this->wheres[] = [
                    'type' => 'nested',
                    'query' => $nested,
                    'boolean' => strtoupper($boolean),
                ];
                array_push($this->whereBindings, ...$nested->whereBindings);
            }

            return $this;
        }

        if (is_array($column)) {
            foreach ($column as $col => $val) {
                $this->where((string) $col, '=', $val, $boolean);
            }
            return $this;
        }

        if (func_num_args() === 2) {
            $value = $operator;
            $operator = '=';
        }

        if ($value === null && in_array($operator, ['=', '!=', '<>'], true)) {
            return $operator === '='
                ? $this->whereNull($column, $boolean)
                : $this->whereNotNull($column, $boolean);
        }

        $this->wheres[] = [
            'type' => 'basic',
            'column' => $this->resolveColumn($column),
            'operator' => strtoupper((string) ($operator ?? '=')),
            'boolean' => strtoupper($boolean),
        ];
        $this->whereBindings[] = $this->normalizeValue($value);

        return $this;
    }

    /**
     * @param string|Closure(QueryBuilder): void|array<string, mixed> $column
     */
    public function orWhere(string|Closure|array $column, mixed $operator = null, mixed $value = null): self
    {
        if (func_num_args() === 2) {
            return $this->where($column, '=', $operator, 'OR');
        }

        return $this->where($column, $operator, $value, 'OR');
    }

    /**
     * @param array<int, mixed> $values
     */
    public function whereIn(string $column, array $values, string $boolean = 'AND', bool $not = false): self
    {
        $resolved = $this->resolveColumn($column);
        $list = array_values($values);

        if ($list === []) {
            $this->wheres[] = [
                'type' => 'raw',
                'sql' => $not ? '1 = 1' : '1 = 0',
                'boolean' => strtoupper($boolean),
            ];
            return $this;
        }

        $this->wheres[] = [
            'type' => 'in',
            'column' => $resolved,
            'count' => count($list),
            'not' => $not,
            'boolean' => strtoupper($boolean),
        ];

        foreach ($list as $val) {
            $this->whereBindings[] = $this->normalizeValue($val);
        }

        return $this;
    }

    /**
     * @param array<int, mixed> $values
     */
    public function orWhereIn(string $column, array $values): self
    {
        return $this->whereIn($column, $values, 'OR', false);
    }

    /**
     * @param array<int, mixed> $values
     */
    public function whereNotIn(string $column, array $values, string $boolean = 'AND'): self
    {
        return $this->whereIn($column, $values, $boolean, true);
    }

    /**
     * @param array<int, mixed> $values
     */
    public function orWhereNotIn(string $column, array $values): self
    {
        return $this->whereIn($column, $values, 'OR', true);
    }

    public function whereNull(string $column, string $boolean = 'AND', bool $not = false): self
    {
        $this->wheres[] = [
            'type' => 'null',
            'column' => $this->resolveColumn($column),
            'not' => $not,
            'boolean' => strtoupper($boolean),
        ];

        return $this;
    }

    public function orWhereNull(string $column): self
    {
        return $this->whereNull($column, 'OR', false);
    }

    public function whereNotNull(string $column, string $boolean = 'AND'): self
    {
        return $this->whereNull($column, $boolean, true);
    }

    public function orWhereNotNull(string $column): self
    {
        return $this->whereNull($column, 'OR', true);
    }

    /**
     * @param array{0: mixed, 1: mixed} $values
     */
    public function whereBetween(string $column, array $values, string $boolean = 'AND', bool $not = false): self
    {
        $pair = array_values($values);
        if (count($pair) !== 2) {
            throw new InvalidArgumentException('whereBetween expects an array with exactly 2 values.');
        }

        $this->wheres[] = [
            'type' => 'between',
            'column' => $this->resolveColumn($column),
            'not' => $not,
            'boolean' => strtoupper($boolean),
        ];
        $this->whereBindings[] = $this->normalizeValue($pair[0]);
        $this->whereBindings[] = $this->normalizeValue($pair[1]);

        return $this;
    }

    /**
     * @param array{0: mixed, 1: mixed} $values
     */
    public function whereNotBetween(string $column, array $values, string $boolean = 'AND'): self
    {
        return $this->whereBetween($column, $values, $boolean, true);
    }

    public function whereLike(string $column, string $pattern, string $boolean = 'AND'): self
    {
        return $this->where($column, 'LIKE', $pattern, $boolean);
    }

    public function orWhereLike(string $column, string $pattern): self
    {
        return $this->where($column, 'LIKE', $pattern, 'OR');
    }

    /**
     * @param array<int|string, mixed> $bindings
     */
    public function whereRaw(string $sql, array $bindings = [], string $boolean = 'AND'): self
    {
        [$positionalSql, $positionalBindings] = $this->normalizeRawBindings($sql, $bindings);

        $this->wheres[] = [
            'type' => 'raw',
            'sql' => $positionalSql,
            'boolean' => strtoupper($boolean),
        ];
        array_push($this->whereBindings, ...$positionalBindings);

        return $this;
    }

    /**
     * @param array<int|string, mixed> $bindings
     */
    public function orWhereRaw(string $sql, array $bindings = []): self
    {
        return $this->whereRaw($sql, $bindings, 'OR');
    }

    /**
     * @param string|string[] ...$columns
     */
    public function groupBy(string|array ...$columns): self
    {
        foreach ($columns as $col) {
            if (is_array($col)) {
                foreach ($col as $nested) {
                    $this->groups[] = $this->resolveColumn((string) $nested);
                }
            } else {
                $this->groups[] = $this->resolveColumn($col);
            }
        }

        return $this;
    }

    public function having(string $column, mixed $operator = null, mixed $value = null, string $boolean = 'AND'): self
    {
        if (func_num_args() === 2) {
            $value = $operator;
            $operator = '=';
        }

        $this->havings[] = [
            'column' => $this->resolveColumn($column),
            'operator' => strtoupper((string) ($operator ?? '=')),
            'value' => $this->normalizeValue($value),
            'boolean' => strtoupper($boolean),
        ];
        $this->havingBindings[] = $this->normalizeValue($value);

        return $this;
    }

    public function orderBy(string $column, string $direction = 'asc'): self
    {
        $dir = strtoupper(trim($direction)) === 'DESC' ? 'DESC' : 'ASC';
        $this->orders[] = [
            'column' => $this->resolveColumn($column),
            'direction' => $dir,
        ];

        return $this;
    }

    public function orderByDesc(string $column): self
    {
        return $this->orderBy($column, 'DESC');
    }

    public function latest(string $column = 'created_at'): self
    {
        return $this->orderBy($column, 'DESC');
    }

    public function oldest(string $column = 'created_at'): self
    {
        return $this->orderBy($column, 'ASC');
    }

    public function limit(int $limit): self
    {
        $this->limit = max(0, $limit);
        return $this;
    }

    public function take(int $limit): self
    {
        return $this->limit($limit);
    }

    public function offset(int $offset): self
    {
        $this->offset = max(0, $offset);
        return $this;
    }

    public function skip(int $offset): self
    {
        return $this->offset($offset);
    }

    public function forPage(int $page, int $perPage = 15): self
    {
        $safePage = max(1, $page);
        $safePerPage = max(1, $perPage);
        return $this->offset(($safePage - 1) * $safePerPage)->limit($safePerPage);
    }

    /**
     * @return list<mixed>
     */
    public function get(): array
    {
        $rows = $this->connection->select($this->toSql(), $this->getBindings());

        if ($this->hydrateEntities && $this->hydrator !== null) {
            return array_map($this->hydrator, $rows);
        }

        return $rows;
    }

    public function first(): mixed
    {
        $clone = clone $this;
        $rows = $clone->limit(1)->get();
        return $rows[0] ?? null;
    }

    public function find(int|string $id, ?string $idColumn = null): mixed
    {
        $col = $idColumn ?? $this->entityMetadata?->idColumn?->columnName ?? 'id';
        return (clone $this)->where($col, '=', $id)->first();
    }

    public function value(string $column): mixed
    {
        $resolved = $this->resolveColumn($column);
        $row = (clone $this)->asArrays()->select($resolved)->limit(1)->first();
        if (!is_array($row)) {
            return null;
        }

        $shortName = str_contains($resolved, '.') ? substr($resolved, strrpos($resolved, '.') + 1) : $resolved;
        return $row[$resolved] ?? $row[$shortName] ?? reset($row);
    }

    /**
     * @return array<int|string, mixed>
     */
    public function pluck(string $column, ?string $key = null): array
    {
        $resolvedCol = $this->resolveColumn($column);
        $cols = [$resolvedCol];
        $resolvedKey = null;
        if ($key !== null) {
            $resolvedKey = $this->resolveColumn($key);
            $cols[] = $resolvedKey;
        }

        $rows = (clone $this)->asArrays()->select($cols)->get();
        $result = [];

        foreach ($rows as $row) {
            $val = $row[$resolvedCol] ?? null;
            if ($resolvedKey !== null) {
                $result[$row[$resolvedKey]] = $val;
            } else {
                $result[] = $val;
            }
        }

        return $result;
    }

    public function count(string $column = '*'): int
    {
        return (int) $this->aggregate('COUNT', $column);
    }

    public function sum(string $column): float|int
    {
        $val = $this->aggregate('SUM', $column);
        return $val === null ? 0 : (is_int($val) ? $val : (float) $val);
    }

    public function avg(string $column): ?float
    {
        $val = $this->aggregate('AVG', $column);
        return $val === null ? null : (float) $val;
    }

    public function min(string $column): mixed
    {
        return $this->aggregate('MIN', $column);
    }

    public function max(string $column): mixed
    {
        return $this->aggregate('MAX', $column);
    }

    public function exists(): bool
    {
        return (clone $this)->asArrays()->select(new RawExpression('1'))->limit(1)->first() !== null;
    }

    public function doesntExist(): bool
    {
        return !$this->exists();
    }

    /**
     * @return Paginator<mixed>
     */
    public function paginate(int $perPage = 15, int $page = 1): Paginator
    {
        $safePerPage = max(1, $perPage);
        $safePage = max(1, $page);

        $countQuery = clone $this;
        $countQuery->orders = [];
        $countQuery->limit = null;
        $countQuery->offset = null;
        $total = $countQuery->count();

        $items = $total > 0
            ? (clone $this)->forPage($safePage, $safePerPage)->get()
            : [];

        return new Paginator($items, $total, $safePerPage, $safePage);
    }

    /**
     * @param array<string, mixed> $values
     */
    public function insert(array $values): bool
    {
        [$sql, $bindings] = $this->compileInsert($values);
        return $this->connection->statement($sql, $bindings);
    }

    /**
     * @param array<string, mixed> $values
     */
    public function insertGetId(array $values, ?string $idColumn = null): int|string
    {
        [$sql, $bindings] = $this->compileInsert($values);
        $resolvedId = $idColumn ?? $this->entityMetadata?->idColumn?->columnName ?? 'id';
        return $this->connection->insertGetId($sql, $bindings, $resolvedId);
    }

    /**
     * @param array<string, mixed> $values
     */
    public function update(array $values): int
    {
        if ($values === []) {
            return 0;
        }

        $dialect = $this->connection->dialect();
        $sets = [];
        $bindings = [];

        foreach ($values as $column => $value) {
            $colSql = $dialect->quoteIdentifier($this->resolveColumn($column));
            if ($value instanceof RawExpression) {
                $sets[] = "{$colSql} = {$value->value}";
            } else {
                $sets[] = "{$colSql} = ?";
                $bindings[] = $this->normalizeValue($value);
            }
        }

        $sql = 'UPDATE ' . $dialect->quoteIdentifier($this->table) . ' SET ' . implode(', ', $sets);
        $whereSql = $this->compileWheres();
        if ($whereSql !== '') {
            $sql .= ' ' . $whereSql;
            array_push($bindings, ...$this->whereBindings);
        }

        return $this->connection->affectingStatement($sql, $bindings);
    }

    public function increment(string $column, int|float $amount = 1): int
    {
        $colSql = $this->connection->dialect()->quoteIdentifier($this->resolveColumn($column));
        return $this->update([$column => new RawExpression("{$colSql} + " . ($amount + 0))]);
    }

    public function decrement(string $column, int|float $amount = 1): int
    {
        $colSql = $this->connection->dialect()->quoteIdentifier($this->resolveColumn($column));
        return $this->update([$column => new RawExpression("{$colSql} - " . ($amount + 0))]);
    }

    public function delete(): int
    {
        $dialect = $this->connection->dialect();
        $sql = 'DELETE FROM ' . $dialect->quoteIdentifier($this->table);

        $whereSql = $this->compileWheres();
        if ($whereSql !== '') {
            $sql .= ' ' . $whereSql;
        }

        return $this->connection->affectingStatement($sql, $this->whereBindings);
    }

    public function toSql(): string
    {
        $dialect = $this->connection->dialect();

        $selectParts = array_map(function (string|RawExpression $col) use ($dialect): string {
            if ($col instanceof RawExpression) {
                return $col->value;
            }
            return $dialect->quoteIdentifier($this->resolveColumn($col));
        }, $this->columns);

        $sql = ($this->distinct ? 'SELECT DISTINCT ' : 'SELECT ')
            . implode(', ', $selectParts)
            . ' FROM ' . $dialect->quoteIdentifier($this->table);

        if ($this->tableAlias !== null && $this->tableAlias !== '') {
            $sql .= ' AS ' . $dialect->quoteIdentifier($this->tableAlias);
        }

        foreach ($this->joins as $join) {
            $sql .= sprintf(
                ' %s JOIN %s ON %s %s %s',
                $join['type'],
                $dialect->quoteIdentifier($join['table']),
                $dialect->quoteIdentifier($join['first']),
                $join['operator'],
                $dialect->quoteIdentifier($join['second'])
            );
        }

        $whereSql = $this->compileWheres();
        if ($whereSql !== '') {
            $sql .= ' ' . $whereSql;
        }

        if ($this->groups !== []) {
            $quotedGroups = array_map(
                fn (string $g): string => $dialect->quoteIdentifier($g),
                $this->groups
            );
            $sql .= ' GROUP BY ' . implode(', ', $quotedGroups);
        }

        $havingSql = $this->compileHavings();
        if ($havingSql !== '') {
            $sql .= ' ' . $havingSql;
        }

        $hasOrderBy = $this->orders !== [];
        if ($hasOrderBy) {
            $orderParts = array_map(
                fn (array $o): string => $dialect->quoteIdentifier($o['column']) . ' ' . $o['direction'],
                $this->orders
            );
            $sql .= ' ORDER BY ' . implode(', ', $orderParts);
        }

        $limitSql = $dialect->compileLimitOffset($this->limit, $this->offset, $hasOrderBy);
        if ($limitSql !== '') {
            $sql .= ' ' . $limitSql;
        }

        return $sql;
    }

    /**
     * @return list<mixed>
     */
    public function getBindings(): array
    {
        return array_merge($this->whereBindings, $this->havingBindings);
    }

    private function aggregate(string $function, string $column): mixed
    {
        $resolved = $column === '*' ? '*' : $this->resolveColumn($column);
        $arg = $resolved === '*' ? '*' : $this->connection->dialect()->quoteIdentifier($resolved);

        $clone = clone $this;
        $clone->hydrateEntities = false;
        $clone->columns = [new RawExpression("{$function}({$arg}) AS aggregate_value")];

        $row = $clone->connection->selectOne($clone->toSql(), $clone->getBindings());
        return $row['aggregate_value'] ?? null;
    }

    /**
     * @param array<string, mixed> $values
     * @return array{0: string, 1: list<mixed>}
     */
    private function compileInsert(array $values): array
    {
        if ($values === []) {
            throw new InvalidArgumentException('Cannot insert empty values.');
        }

        $dialect = $this->connection->dialect();
        $cols = [];
        $placeholders = [];
        $bindings = [];

        foreach ($values as $column => $value) {
            $cols[] = $dialect->quoteIdentifier($this->resolveColumn($column));
            if ($value instanceof RawExpression) {
                $placeholders[] = $value->value;
            } else {
                $placeholders[] = '?';
                $bindings[] = $this->normalizeValue($value);
            }
        }

        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $dialect->quoteIdentifier($this->table),
            implode(', ', $cols),
            implode(', ', $placeholders)
        );

        return [$sql, $bindings];
    }

    private function compileWheres(): string
    {
        if ($this->wheres === []) {
            return '';
        }

        return 'WHERE ' . $this->compileWhereList($this->wheres);
    }

    /**
     * @param array<int, array<string, mixed>> $wheres
     */
    private function compileWhereList(array $wheres): string
    {
        $dialect = $this->connection->dialect();
        $parts = [];

        foreach ($wheres as $index => $where) {
            $clause = match ($where['type']) {
                'basic' => $dialect->quoteIdentifier($where['column']) . ' ' . $where['operator'] . ' ?',
                'in' => $dialect->quoteIdentifier($where['column'])
                    . ($where['not'] ? ' NOT IN (' : ' IN (')
                    . implode(', ', array_fill(0, (int) $where['count'], '?'))
                    . ')',
                'null' => $dialect->quoteIdentifier($where['column']) . ($where['not'] ? ' IS NOT NULL' : ' IS NULL'),
                'between' => $dialect->quoteIdentifier($where['column'])
                    . ($where['not'] ? ' NOT BETWEEN ? AND ?' : ' BETWEEN ? AND ?'),
                'raw' => '(' . $where['sql'] . ')',
                'nested' => '(' . $this->compileWhereList($where['query']->wheres) . ')',
                default => '',
            };

            if ($clause === '') {
                continue;
            }

            $parts[] = $index === 0 ? $clause : ($where['boolean'] . ' ' . $clause);
        }

        return implode(' ', $parts);
    }

    private function compileHavings(): string
    {
        if ($this->havings === []) {
            return '';
        }

        $dialect = $this->connection->dialect();
        $parts = [];

        foreach ($this->havings as $index => $having) {
            $clause = $dialect->quoteIdentifier($having['column']) . ' ' . $having['operator'] . ' ?';
            $parts[] = $index === 0 ? $clause : ($having['boolean'] . ' ' . $clause);
        }

        return 'HAVING ' . implode(' ', $parts);
    }

    private function resolveColumn(string $column): string
    {
        if ($this->entityMetadata === null || str_contains($column, '.')) {
            return $column;
        }

        return $this->entityMetadata->resolveColumnName($column);
    }

    private function normalizeValue(mixed $value): mixed
    {
        if ($value instanceof \BackedEnum) {
            return $value->value;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        return $value;
    }

    /**
     * Converts named `:param` placeholders in raw SQL fragments into positional `?` bindings.
     *
     * @param array<int|string, mixed> $bindings
     * @return array{0: string, 1: list<mixed>}
     */
    private function normalizeRawBindings(string $sql, array $bindings): array
    {
        if ($bindings === [] || array_is_list($bindings)) {
            return [$sql, array_values(array_map($this->normalizeValue(...), $bindings))];
        }

        $ordered = [];
        $converted = (string) preg_replace_callback(
            '/:([a-zA-Z_][a-zA-Z0-9_]*)/',
            function (array $match) use ($bindings, &$ordered): string {
                $key = $match[1];
                if (array_key_exists($key, $bindings)) {
                    $ordered[] = $this->normalizeValue($bindings[$key]);
                    return '?';
                }
                if (array_key_exists(':' . $key, $bindings)) {
                    $ordered[] = $this->normalizeValue($bindings[':' . $key]);
                    return '?';
                }
                return $match[0];
            },
            $sql
        );

        return [$converted, $ordered];
    }
}
