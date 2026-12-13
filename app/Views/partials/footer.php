<?php

declare(strict_types=1);

/** @var \App\Core\View $view */
$brandName = $appName ?? 'PHP Micro';
$copyrightYear = $year ?? date('Y');
?>
<footer class="site-footer">
    <div class="container footer-inner">
        <p>&copy; <?= $view->e($copyrightYear) ?> <?= $view->e($brandName) ?> Framework. Lightweight MVC (Route, Controller, View).</p>
    </div>
</footer>
