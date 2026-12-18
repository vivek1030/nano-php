<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database\Attributes\Query;
use App\Core\Database\Repository;
use App\Entities\Todo;

/**
 * @method list<Todo> findByPriority(string $priority)
 * @method list<Todo> findByPriorityAndCompletedOrderByIdDesc(string $priority, bool $completed)
 * @method int countByCompleted(bool $completed)
 * @method int deleteByCompleted(bool $completed)
 * @method list<Todo> findByPriorityCustom(string $priority, bool $completed = false)
 *
 * @extends Repository<Todo, int>
 */
final class TodoRepository extends Repository
{
    protected static string $entity = Todo::class;

    /**
     * Zero-boilerplate #[Query] function (protected method auto-invoked via __call).
     *
     * @return list<Todo>
     */
    #[Query('SELECT * FROM todos WHERE priority = :priority AND completed = :completed ORDER BY id DESC')]
    protected function findByPriorityCustom(string $priority, bool $completed = false): array
    {
        return [];
    }

    /**
     * Custom SQL aggregate returning total and completed counts.
     *
     * @return array{total: int, completed: int, pending: int}
     */
    #[Query(
        'SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN completed = 1 THEN 1 ELSE 0 END), 0) AS completed FROM todos',
        hydrate: false
    )]
    public function summarizeCounts(): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->executeAttributeQuery(__FUNCTION__);
        $row = $rows[0] ?? ['total' => 0, 'completed' => 0];
        $total = (int) ($row['total'] ?? 0);
        $completed = (int) ($row['completed'] ?? 0);

        return [
            'total' => $total,
            'completed' => $completed,
            'pending' => max(0, $total - $completed),
        ];
    }
}
