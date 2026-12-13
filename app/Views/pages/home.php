<?php

declare(strict_types=1);

/** @var \App\Core\View $view */
/** @var string $heading */
/** @var string $description */
/** @var array<int, array{methods: string[], path: string, controller: string, action: string}> $routes */
?>
<section class="hero card">
    <h1><?= $view->e($heading) ?></h1>
    <p><?= $view->e($description) ?></p>
</section>

<section class="card">
    <h2>Registered Routes</h2>
    <p>Routes are auto-discovered from controllers using Spring Boot style PHP 8 attributes.</p>
    <table class="route-table">
        <thead>
            <tr>
                <th>Type</th>
                <th>Methods</th>
                <th>Path</th>
                <th>Handler</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($routes as $route): ?>
                <tr>
                    <td>
                        <span class="<?= $view->classes(['badge', 'badge-rest' => !empty($route['isRest'])]) ?>">
                            <?= !empty($route['isRest']) ? 'REST' : 'Web' ?>
                        </span>
                    </td>
                    <td><code><?= $view->e(implode(', ', $route['methods'])) ?></code></td>
                    <td><code><?= $view->e($route['path']) ?></code></td>
                    <td><code><?= $view->e($route['controller'] . '::' . $route['action'] . '()') ?></code></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</section>
