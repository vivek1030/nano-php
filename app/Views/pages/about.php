<?php

declare(strict_types=1);

/** @var \App\Core\View $view */
/** @var string $heading */
/** @var string[] $features */
?>
<section class="card">
    <h1><?= $view->e($heading) ?></h1>
    <p>This lightweight framework keeps only what you need right now:</p>
    <ul class="feature-list">
        <?php foreach ($features as $feature): ?>
            <li><?= $view->e($feature) ?></li>
        <?php endforeach; ?>
    </ul>
</section>
