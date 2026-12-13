<?php

declare(strict_types=1);

/** @var \App\Core\View $view */
/** @var string $name */
?>
<section class="card">
    <h1>Hello, <?= $view->e($name) ?>!</h1>
    <p>
        This page demonstrates Spring Boot style path variable binding via
        <code>#[GetMapping('/hello/{name}')]</code>.
    </p>
    <p>Try changing the URL to <a href="/hello/World">/hello/World</a>.</p>
</section>
