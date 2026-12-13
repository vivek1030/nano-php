<?php

declare(strict_types=1);

/** @var \App\Core\View $view */
?>
<section class="card">
    <h1>Minimal Master Layout</h1>
    <p>
        This page uses a separate master layout (<code>layouts/minimal.php</code>) assigned via
        <code>#[Layout('layouts/minimal')]</code> without the main header or footer.
    </p>
    <p>
        You can also choose a layout inside any view with <code>$view-&gt;layout('layouts.minimal')</code>
        or in a controller via <code>$this-&gt;view('pages/minimal', layout: 'layouts/minimal')</code>.
    </p>
    <p><a href="/">Back to Home</a></p>
</section>
