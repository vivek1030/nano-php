<?php

declare(strict_types=1);

/** @var \App\Core\View $view */
/** @var ?string $submittedName */
/** @var ?string $submittedEmail */
/** @var ?string $submittedMessage */
?>
<section class="card">
    <h1>Contact</h1>
    <p>
        Demonstrates class-level <code>#[RequestMapping('/contact')]</code> with <code>#[GetMapping]</code>,
        <code>#[PostMapping]</code>, and request validation.
    </p>

    <?php if (!empty($submittedName)): ?>
        <div class="alert">
            <strong>Received from <?= $view->e($submittedName) ?><?= !empty($submittedEmail) ? ' (' . $view->e($submittedEmail) . ')' : '' ?>:</strong>
            <?= $view->e($submittedMessage ?? '') ?>
        </div>
    <?php endif; ?>

    <form method="post" action="/contact" class="contact-form" novalidate>
        <?= $view->csrfField() ?>
        <label>
            Name
            <input
                type="text"
                name="name"
                placeholder="Your name"
                class="<?= $view->classes(['input-error' => $view->hasError('name')]) ?>"
                value="<?= $view->e($view->old('name', $submittedName ?? '')) ?>"
            >
            <?php if ($view->hasError('name')): ?>
                <span class="field-error"><?= $view->e($view->error('name')) ?></span>
            <?php endif; ?>
        </label>

        <label>
            Email (optional)
            <input
                type="email"
                name="email"
                placeholder="you@example.com"
                class="<?= $view->classes(['input-error' => $view->hasError('email')]) ?>"
                value="<?= $view->e($view->old('email')) ?>"
            >
            <?php if ($view->hasError('email')): ?>
                <span class="field-error"><?= $view->e($view->error('email')) ?></span>
            <?php endif; ?>
        </label>

        <label>
            Message
            <textarea
                name="message"
                rows="4"
                placeholder="Write a short message..."
                class="<?= $view->classes(['input-error' => $view->hasError('message')]) ?>"
            ><?= $view->e($view->old('message')) ?></textarea>
            <?php if ($view->hasError('message')): ?>
                <span class="field-error"><?= $view->e($view->error('message')) ?></span>
            <?php endif; ?>
        </label>

        <button type="submit">Send Message</button>
    </form>
</section>
