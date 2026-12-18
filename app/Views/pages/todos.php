<?php

declare(strict_types=1);

/** @var \App\Core\View $view */
/** @var \App\Entities\Todo[] $items */
/** @var array{total: int, completed: int, pending: int} $summary */
/** @var string $statusFilter */
/** @var string $priorityFilter */
/** @var string $search */
/** @var ?\App\Entities\Todo $editingTodo */
/** @var ?string $flash */

$isEditing = $editingTodo !== null;
$formAction = $isEditing ? '/todos/' . $editingTodo->id . '/update' : '/todos';
$selectedPriority = (string) $view->old('priority', $isEditing ? $editingTodo->priority : 'medium');
$isCompletedChecked = (bool) $view->old('completed', $isEditing ? $editingTodo->completed : false);
?>
<section class="card">
    <div class="todo-header">
        <div>
            <h1>Todo List</h1>
            <p class="todo-subtitle">
                CRUD backed by <code>App\Entities\Todo</code>, <code>TodoRepository</code>, and SQLite via JPA attributes &amp; Laravel-style queries.
            </p>
        </div>
        <div class="todo-stats">
            <span class="badge">Total: <?= (int) $summary['total'] ?></span>
            <span class="badge badge-pending">Pending: <?= (int) $summary['pending'] ?></span>
            <span class="badge badge-done">Done: <?= (int) $summary['completed'] ?></span>
            <?php if ((int) $summary['completed'] > 0): ?>
                <form method="post" action="/todos/clear-completed" style="margin:0;">
                    <?= $view->csrfField() ?>
                    <button type="submit" class="btn-small btn-danger">Clear Completed</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty($flash)): ?>
        <div class="alert"><?= $view->e($flash) ?></div>
    <?php endif; ?>

    <h2><?= $isEditing ? 'Edit Todo #' . (int) $editingTodo->id : 'Add New Todo' ?></h2>
    <form method="post" action="<?= $view->e($formAction) ?>" class="contact-form todo-form" novalidate>
        <?= $view->csrfField() ?>
        <label>
            Title
            <input
                type="text"
                name="title"
                placeholder="e.g., Test JPA CRUD in SQLite"
                class="<?= $view->classes(['input-error' => $view->hasError('title')]) ?>"
                value="<?= $view->e($view->old('title', $isEditing ? $editingTodo->title : '')) ?>"
            >
            <?php if ($view->hasError('title')): ?>
                <span class="field-error"><?= $view->e($view->error('title')) ?></span>
            <?php endif; ?>
        </label>

        <label>
            Description (optional)
            <textarea
                name="description"
                rows="2"
                placeholder="Optional notes..."
                class="<?= $view->classes(['input-error' => $view->hasError('description')]) ?>"
            ><?= $view->e($view->old('description', $isEditing ? ($editingTodo->description ?? '') : '')) ?></textarea>
            <?php if ($view->hasError('description')): ?>
                <span class="field-error"><?= $view->e($view->error('description')) ?></span>
            <?php endif; ?>
        </label>

        <div class="todo-form-row">
            <label>
                Priority
                <select name="priority">
                    <?php foreach (['low' => 'Low', 'medium' => 'Medium', 'high' => 'High'] as $val => $label): ?>
                        <option value="<?= $val ?>" <?= $selectedPriority === $val ? 'selected' : '' ?>>
                            <?= $label ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if ($view->hasError('priority')): ?>
                    <span class="field-error"><?= $view->e($view->error('priority')) ?></span>
                <?php endif; ?>
            </label>

            <?php if ($isEditing): ?>
                <label class="todo-checkbox">
                    <input type="checkbox" name="completed" value="1" <?= $isCompletedChecked ? 'checked' : '' ?>>
                    Mark as completed
                </label>
            <?php endif; ?>
        </div>

        <div class="todo-actions">
            <button type="submit"><?= $isEditing ? 'Update Todo' : 'Add Todo' ?></button>
            <?php if ($isEditing): ?>
                <a class="btn-secondary" href="/todos">Cancel</a>
            <?php endif; ?>
        </div>
    </form>
</section>

<section class="card">
    <form method="get" action="/todos" class="todo-filters">
        <input
            type="text"
            name="q"
            placeholder="Search todos..."
            value="<?= $view->e($search) ?>"
        >
        <select name="status">
            <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All Status</option>
            <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Pending</option>
            <option value="completed" <?= $statusFilter === 'completed' ? 'selected' : '' ?>>Completed</option>
        </select>
        <select name="priority">
            <option value="" <?= $priorityFilter === '' ? 'selected' : '' ?>>All Priorities</option>
            <option value="high" <?= $priorityFilter === 'high' ? 'selected' : '' ?>>High</option>
            <option value="medium" <?= $priorityFilter === 'medium' ? 'selected' : '' ?>>Medium</option>
            <option value="low" <?= $priorityFilter === 'low' ? 'selected' : '' ?>>Low</option>
        </select>
        <button type="submit" class="btn-secondary">Filter</button>
        <?php if ($search !== '' || $statusFilter !== 'all' || $priorityFilter !== ''): ?>
            <a class="btn-link" href="/todos">Reset</a>
        <?php endif; ?>
    </form>

    <?php if ($items === []): ?>
        <p class="todo-empty">No todos found. Add your first todo above!</p>
    <?php else: ?>
        <ul class="todo-list">
            <?php foreach ($items as $todo): ?>
                <li class="<?= $view->classes(['todo-item', 'is-completed' => $todo->completed]) ?>">
                    <div class="todo-item-main">
                        <div class="todo-item-title-row">
                            <span class="todo-title"><?= $view->e($todo->title) ?></span>
                            <span class="<?= $view->classes(['badge', 'badge-priority-' . $todo->priority]) ?>">
                                <?= $view->e(ucfirst($todo->priority)) ?>
                            </span>
                            <span class="<?= $view->classes(['badge', 'badge-done' => $todo->completed, 'badge-pending' => !$todo->completed]) ?>">
                                <?= $todo->completed ? 'Done' : 'Pending' ?>
                            </span>
                        </div>
                        <?php if ($todo->description !== null && $todo->description !== ''): ?>
                            <p class="todo-desc"><?= $view->e($todo->description) ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="todo-item-actions">
                        <form method="post" action="/todos/<?= (int) $todo->id ?>/toggle">
                            <?= $view->csrfField() ?>
                            <button type="submit" class="btn-small">
                                <?= $todo->completed ? 'Reopen' : 'Complete' ?>
                            </button>
                        </form>
                        <a class="btn-small btn-secondary" href="/todos?edit=<?= (int) $todo->id ?>">Edit</a>
                        <form method="post" action="/todos/<?= (int) $todo->id ?>/delete">
                            <?= $view->csrfField() ?>
                            <button type="submit" class="btn-small btn-danger">Delete</button>
                        </form>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
