<?php

declare(strict_types=1);

/** @var \App\Core\View $view */
/** @var int $statusCode */
/** @var string $message */
?>
<section class="card">
    <h1><?= $view->e((string) ($statusCode ?? 404)) ?></h1>
    <p><?= $view->e($message ?? 'Page not found.') ?></p>
    <p><a href="/">Return to Home</a></p>
</section>
