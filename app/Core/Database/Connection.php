<?php

declare(strict_types=1);

namespace App\Core\Database;

use App\Core\Database\Dialects\DialectInterface;
use Closure;
use PDO;
use PDOStatement;
use Throwable;

/**
 * Wraps a lazy PDO connection paired with its SQL dialect and transaction management.
 */
final class Connection
{
    private ?PDO $pdo = null;
    private int $transactionLevel = 0;
    private bool $loggingQueries = false;

    /** @var array<int, array{sql: string, bindings: array<int|string, mixed>, timeMs: float}> */
    private array $queryLog = [];

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly string $name,
        private readonly array $config,
        private readonly DialectInterface $dialect,
    ) {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function driver(): string
    {
        return $this->dialect->driver();
    }

    public function dialect(): DialectInterface
    {
        return $this->dialect;
    }

    public function pdo(): PDO
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }

        $dsn = $this->dialect->buildDsn($this->config);
        $username = isset($this->config['username']) ? (string) $this->config['username'] : null;
        $password = isset($this->config['password']) ? (string) $this->config['password'] : null;
        $options = is_array($this->config['options'] ?? null) ? $this->config['options'] : [];

        $pdo = new PDO(
            $dsn,
            $this->driver() === 'sqlite' ? null : $username,
            $this->driver() === 'sqlite' ? null : $password,
            $options
        );

        $this->dialect->configurePdo($pdo, $this->config);
        $this->pdo = $pdo;

        return $this->pdo;
    }

    public function table(string $table, ?string $alias = null): QueryBuilder
    {
        return (new QueryBuilder($this))->from($table, $alias);
    }

    public function raw(string $sql): RawExpression
    {
        return new RawExpression($sql);
    }

    /**
     * @param array<int|string, mixed> $bindings
     * @return list<array<string, mixed>>
     */
    public function select(string $sql, array $bindings = []): array
    {
        return $this->run($sql, $bindings, static function (PDOStatement $stmt): array {
            /** @var list<array<string, mixed>> */
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        });
    }

    /**
     * @param array<int|string, mixed> $bindings
     * @return array<string, mixed>|null
     */
    public function selectOne(string $sql, array $bindings = []): ?array
    {
        $rows = $this->select($sql, $bindings);
        return $rows[0] ?? null;
    }

    /**
     * @param array<int|string, mixed> $bindings
     */
    public function statement(string $sql, array $bindings = []): bool
    {
        return $this->run($sql, $bindings, static fn (): bool => true);
    }

    /**
     * @param array<int|string, mixed> $bindings
     */
    public function affectingStatement(string $sql, array $bindings = []): int
    {
        return $this->run($sql, $bindings, static fn (PDOStatement $stmt): int => $stmt->rowCount());
    }

    /**
     * @param array<int|string, mixed> $bindings
     */
    public function insertGetId(string $sql, array $bindings = [], ?string $idColumn = null): int|string
    {
        if ($this->dialect->supportsReturning() && $idColumn !== null) {
            $returningSql = $this->dialect->compileInsertReturning($sql, $idColumn);
            return $this->run($returningSql, $bindings, static function (PDOStatement $stmt): int|string {
                $val = $stmt->fetchColumn();
                return is_numeric($val) ? (int) $val : (string) $val;
            });
        }

        $this->affectingStatement($sql, $bindings);
        $id = $this->pdo()->lastInsertId();

        return is_numeric($id) ? (int) $id : (string) $id;
    }

    public function beginTransaction(): void
    {
        if ($this->transactionLevel === 0) {
            $this->pdo()->beginTransaction();
        } else {
            $this->pdo()->exec('SAVEPOINT trans' . ($this->transactionLevel + 1));
        }

        $this->transactionLevel++;
    }

    public function commit(): void
    {
        if ($this->transactionLevel === 0) {
            return;
        }

        if ($this->transactionLevel === 1) {
            $this->pdo()->commit();
        } else {
            $this->pdo()->exec('RELEASE SAVEPOINT trans' . $this->transactionLevel);
        }

        $this->transactionLevel--;
    }

    public function rollBack(): void
    {
        if ($this->transactionLevel === 0) {
            return;
        }

        if ($this->transactionLevel === 1) {
            $this->pdo()->rollBack();
        } else {
            $this->pdo()->exec('ROLLBACK TO SAVEPOINT trans' . $this->transactionLevel);
        }

        $this->transactionLevel--;
    }

    /**
     * @template T
     * @param Closure(Connection): T $callback
     * @return T
     */
    public function transaction(Closure $callback): mixed
    {
        $this->beginTransaction();

        try {
            $result = $callback($this);
            $this->commit();
            return $result;
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }

    public function enableQueryLog(bool $enabled = true): void
    {
        $this->loggingQueries = $enabled;
    }

    public function flushQueryLog(): void
    {
        $this->queryLog = [];
    }

    /**
     * @return array<int, array{sql: string, bindings: array<int|string, mixed>, timeMs: float}>
     */
    public function getQueryLog(): array
    {
        return $this->queryLog;
    }

    public function disconnect(): void
    {
        $this->pdo = null;
        $this->transactionLevel = 0;
    }

    /**
     * @template T
     * @param array<int|string, mixed> $bindings
     * @param Closure(PDOStatement): T $handler
     * @return T
     */
    private function run(string $sql, array $bindings, Closure $handler): mixed
    {
        $start = $this->loggingQueries ? microtime(true) : 0.0;
        $stmt = $this->pdo()->prepare($sql);
        $this->bindValues($stmt, $bindings);
        $stmt->execute();

        if ($this->loggingQueries) {
            $this->queryLog[] = [
                'sql' => $sql,
                'bindings' => $bindings,
                'timeMs' => round((microtime(true) - $start) * 1000, 3),
            ];
        }

        return $handler($stmt);
    }

    /**
     * @param array<int|string, mixed> $bindings
     */
    private function bindValues(PDOStatement $stmt, array $bindings): void
    {
        $isList = array_is_list($bindings);

        foreach ($bindings as $key => $value) {
            if ($value instanceof \BackedEnum) {
                $value = $value->value;
            } elseif ($value instanceof \DateTimeInterface) {
                $value = $value->format('Y-m-d H:i:s');
            }

            $param = $isList
                ? ((int) $key + 1)
                : (str_starts_with((string) $key, ':') ? (string) $key : ':' . $key);

            if ($value === null) {
                $stmt->bindValue($param, null, PDO::PARAM_NULL);
            } elseif (is_bool($value)) {
                if ($this->driver() === 'pgsql') {
                    $stmt->bindValue($param, $value, PDO::PARAM_BOOL);
                } else {
                    $stmt->bindValue($param, $value ? 1 : 0, PDO::PARAM_INT);
                }
            } elseif (is_int($value)) {
                $stmt->bindValue($param, $value, PDO::PARAM_INT);
            } else {
                $stmt->bindValue($param, (string) $value, PDO::PARAM_STR);
            }
        }
    }
}
