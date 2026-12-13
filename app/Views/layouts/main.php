<?php

declare(strict_types=1);

/** @var \App\Core\View $view */
/** @var string $content */
$pageTitle = $view->yield('title', (string) ($title ?? ($appName ?? 'PHP Micro')));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $view->e($pageTitle) ?></title>
    <link rel="stylesheet" href="/assets/css/style.css">
    <?= $view->yield('head') ?>
    <?= $view->stack('styles') ?>
</head>
<body>
    <?= $view->yieldPartial('header', 'partials.header') ?>

    <main class="container main-content">
        <?= $view->yield('content', $content) ?>
        <?php if ($view->hasSection('sidebar')): ?>
            <aside class="card sidebar">
                <?= $view->yield('sidebar') ?>
            </aside>
        <?php endif; ?>
    </main>

    <?= $view->yieldPartial('footer', 'partials.footer') ?>
    <?= $view->stack('scripts') ?>
</body>
</html>
