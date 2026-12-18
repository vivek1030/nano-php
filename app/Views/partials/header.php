<?php

declare(strict_types=1);

/** @var \App\Core\View $view */
$activePath = $currentPath ?? '/';
$brandName = $appName ?? 'PHP Micro';
$navItems = [
    '/' => 'Home',
    '/todos' => 'Todos',
    '/about' => 'About',
    '/hello/Developer' => 'Dynamic Route',
    '/minimal' => 'Minimal Layout',
    '/contact' => 'Contact',
];
?>
<header class="site-header">
    <div class="container header-inner">
        <a class="brand" href="/"><?= $view->e($brandName) ?></a>
        <nav class="site-nav" aria-label="Main navigation">
            <?php foreach ($navItems as $href => $label): ?>
                <?php $isActive = $activePath === $href; ?>
                <a <?= $view->attr([
                    'class' => $view->classes(['nav-link', 'active' => $isActive]),
                    'href' => $href,
                    'aria-current' => $isActive ? 'page' : null,
                ]) ?>>
                    <?= $view->e($label) ?>
                </a>
            <?php endforeach; ?>
        </nav>
    </div>
</header>
