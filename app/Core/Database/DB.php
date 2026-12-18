<?php

declare(strict_types=1);

namespace App\Core\Database;

use Closure;

/**
 * Static facade for quick access to database connections, Laravel-style query builder, and raw queries.
 */
final class DB
{
    public static function connection(?string $name = null): Connection
    {
        return ConnectionManager::instance()->connection($name);
    }

    public static function table(string $table, ?string $connection = null): QueryBuilder
    {
        return self::connection($connection)->table($table);
    }

    public static function raw(string $sql): RawExpression
    {
        return new RawExpression($sql);
    }

    /**
     * @param array<int|string, mixed> $bindings
     * @return list<array<string, mixed>>
     */
    public static function select(string $sql, array $bindings = [], ?string $connection = null): array
    {
        return self::connection($connection)->select($sql, $bindings);
    }

    /**
     * @param array<int|string, mixed> $bindings
     * @return array<string, mixed>|null
     */
    public static function selectOne(string $sql, array $bindings = [], ?string $connection = null): ?array
    {
        return self::connection($connection)->selectOne($sql, $bindings);
    }

    /**
     * @param array<int|string, mixed> $bindings
     */
    public static function statement(string $sql, array $bindings = [], ?string $connection = null): bool
    {
        return self::connection($connection)->statement($sql, $bindings);
    }

    /**
     * @param array<int|string, mixed> $bindings
     */
    public static function affectingStatement(string $sql, array $bindings = [], ?string $connection = null): int
    {
        return self::connection($connection)->affectingStatement($sql, $bindings);
    }

    /**
     * @template T
     * @param Closure(Connection): T $callback
     * @return T
     */
    public static function transaction(Closure $callback, ?string $connection = null): mixed
    {
        return self::connection($connection)->transaction($callback);
    }
}
