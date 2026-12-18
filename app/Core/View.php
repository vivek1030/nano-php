<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Security\Csrf;
use InvalidArgumentException;
use LogicException;
use RuntimeException;

/**
 * Lightweight PHP view engine with layouts, partials, sections, stacks, and escaping helpers.
 */
final class View
{
    private readonly string $viewsPath;
    private readonly string $realViewsPath;

    /** @var array<string, mixed> */
    private array $shared = [];

    /** @var array<string, mixed> */
    private array $currentData = [];

    /** @var array<string, string> */
    private array $sections = [];

    /** @var string[] */
    private array $sectionStack = [];

    /** @var array<string, string[]> */
    private array $stacks = [];

    /** @var string[] */
    private array $pushStack = [];

    private ?string $layoutOverride = null;

    public function __construct(
        string $viewsPath,
        private readonly string $defaultLayout = 'layouts/main'
    ) {
        $this->viewsPath = rtrim($viewsPath, DIRECTORY_SEPARATOR);
        $real = realpath($this->viewsPath);
        if ($real === false || !is_dir($real)) {
            throw new RuntimeException("Views directory does not exist: {$this->viewsPath}");
        }
        $this->realViewsPath = $real;
    }

    /**
     * Shares one or more variables across all rendered templates and partials.
     *
     * @param string|array<string, mixed> $key
     */
    public function share(string|array $key, mixed $value = null): void
    {
        if (is_array($key)) {
            foreach ($key as $name => $val) {
                $this->shared[(string) $name] = $val;
            }
            return;
        }

        $this->shared[$key] = $value;
    }

    public function shared(string $key, mixed $default = null): mixed
    {
        return $this->shared[$key] ?? $default;
    }

    public function exists(string $template): bool
    {
        try {
            $this->resolveTemplatePath($template);
            return true;
        } catch (RuntimeException|InvalidArgumentException) {
            return false;
        }
    }

    /**
     * Renders a page template wrapped in a master layout (pass '' for no layout).
     *
     * @param array<string, mixed> $data
     */
    public function render(
        string $template,
        array $data = [],
        ?string $layout = null,
        ?string $fallbackLayout = null
    ): string {
        $this->resetRenderState();

        try {
            $content = $this->renderFile($template, $data);
            $this->assertBuffersClosed();

            if (!array_key_exists('content', $this->sections)) {
                $this->sections['content'] = $content;
            }

            $currentContent = $this->sections['content'];
            $targetLayout = $layout ?? $this->layoutOverride ?? $fallbackLayout ?? $this->defaultLayout;
            $visitedLayouts = [];

            while ($targetLayout !== '') {
                $resolvedLayout = $this->resolveTemplatePath($targetLayout);
                if (in_array($resolvedLayout, $visitedLayouts, true)) {
                    throw new LogicException("Circular view layout inheritance detected: {$targetLayout}");
                }
                $visitedLayouts[] = $resolvedLayout;

                $this->layoutOverride = null;
                $currentContent = $this->renderFile($targetLayout, array_merge($data, [
                    'content' => $currentContent,
                ]));
                $this->assertBuffersClosed();

                $targetLayout = $this->layoutOverride ?? '';
            }

            return $currentContent;
        } finally {
            $this->cleanupOpenBuffers();
            $this->resetRenderState();
        }
    }

    /**
     * Allows a template or layout to select or override its parent master layout.
     */
    public function layout(string $layout): void
    {
        $this->layoutOverride = $layout;
    }

    /**
     * Alias for layout() to extend a parent master layout.
     */
    public function extends(string $layout): void
    {
        $this->layout($layout);
    }

    /**
     * Disables master layout wrapping for the current template.
     */
    public function withoutLayout(): void
    {
        $this->layout('');
    }

    /**
     * Renders a partial template without wrapping it in a layout.
     *
     * @param array<string, mixed> $data
     */
    public function partial(string $template, array $data = []): string
    {
        return $this->renderFile($template, $data);
    }

    /**
     * Renders a partial only if the template exists.
     *
     * @param array<string, mixed> $data
     */
    public function partialIf(string $template, array $data = []): string
    {
        return $this->exists($template) ? $this->renderFile($template, $data) : '';
    }

    /**
     * Renders a partial once per item in a collection, or an optional empty template.
     *
     * @param iterable<mixed, mixed> $items
     * @param array<string, mixed> $extraData
     */
    public function each(
        string $template,
        iterable $items,
        string $itemName = 'item',
        string $emptyTemplate = '',
        array $extraData = []
    ): string {
        $output = '';
        $count = 0;

        foreach ($items as $key => $item) {
            $output .= $this->renderFile($template, array_merge($extraData, [
                $itemName => $item,
                'key' => $key,
                'index' => $count,
            ]));
            $count++;
        }

        if ($count === 0 && $emptyTemplate !== '') {
            return $this->renderFile($emptyTemplate, $extraData);
        }

        return $output;
    }

    /**
     * Sets an inline section value or starts capturing a block section when $content is null.
     */
    public function section(string $name, ?string $content = null): void
    {
        if ($content !== null) {
            $this->sections[$name] = $content;
            return;
        }

        $this->startSection($name);
    }

    public function startSection(string $name): void
    {
        $this->sectionStack[] = $name;
        ob_start();
    }

    public function endSection(): void
    {
        if ($this->sectionStack === []) {
            throw new LogicException('Cannot end a section without an active startSection() call.');
        }

        $name = array_pop($this->sectionStack);
        $this->sections[$name] = (string) ob_get_clean();
    }

    public function hasSection(string $name): bool
    {
        return array_key_exists($name, $this->sections) && $this->sections[$name] !== '';
    }

    public function yield(string $name, string $default = ''): string
    {
        return $this->sections[$name] ?? $default;
    }

    /**
     * Renders a named section when defined, or falls back to lazily rendering a partial.
     *
     * @param array<string, mixed> $data
     */
    public function yieldPartial(string $section, string $defaultPartial, array $data = []): string
    {
        if ($this->hasSection($section)) {
            return $this->yield($section);
        }

        return $this->partial($defaultPartial, $data);
    }

    /**
     * Starts pushing content onto a named stack (e.g. 'styles' or 'scripts').
     */
    public function push(string $name): void
    {
        $this->pushStack[] = $name;
        ob_start();
    }

    public function endPush(): void
    {
        if ($this->pushStack === []) {
            throw new LogicException('Cannot end a stack push without an active push() call.');
        }

        $name = array_pop($this->pushStack);
        $this->stacks[$name][] = (string) ob_get_clean();
    }

    public function stack(string $name, string $separator = "\n"): string
    {
        if (!isset($this->stacks[$name])) {
            return '';
        }

        return implode($separator, $this->stacks[$name]);
    }

    /**
     * Escapes a value safely for HTML text and attribute output.
     */
    public function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Encodes data as JSON safe for embedding inside HTML/script tags.
     */
    public function json(mixed $value): string
    {
        return json_encode(
            $value,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );
    }

    /**
     * Builds a CSS class string from unconditional strings and conditional key => bool pairs.
     *
     * @param array<int|string, string|bool> $classMap
     */
    public function classes(array $classMap): string
    {
        $classes = [];
        foreach ($classMap as $key => $value) {
            if (is_int($key)) {
                $className = trim((string) $value);
                if ($className !== '') {
                    $classes[] = $className;
                }
            } elseif ($value) {
                $className = trim((string) $key);
                if ($className !== '') {
                    $classes[] = $className;
                }
            }
        }

        return implode(' ', $classes);
    }

    /**
     * Builds an escaped HTML attribute string; skips null/false and renders true as boolean attributes.
     *
     * @param array<string, mixed> $attributes
     */
    public function attr(array $attributes): string
    {
        $parts = [];
        foreach ($attributes as $name => $value) {
            if ($value === null || $value === false) {
                continue;
            }

            $safeName = preg_replace('/[^a-zA-Z0-9_:\-]/', '', (string) $name);
            if ($safeName === null || $safeName === '') {
                continue;
            }

            if ($value === true) {
                $parts[] = $safeName;
            } else {
                $parts[] = $safeName . '="' . $this->e($value) . '"';
            }
        }

        return implode(' ', $parts);
    }

    public function hasError(string $field): bool
    {
        $errors = $this->currentData['errors'] ?? $this->shared['errors'] ?? [];
        return is_array($errors) && !empty($errors[$field]);
    }

    public function error(string $field): ?string
    {
        $errors = $this->currentData['errors'] ?? $this->shared['errors'] ?? [];
        if (!is_array($errors) || empty($errors[$field])) {
            return null;
        }

        $entry = $errors[$field];
        return is_array($entry) ? (string) ($entry[0] ?? '') : (string) $entry;
    }

    public function old(string $field, mixed $default = ''): mixed
    {
        $old = $this->currentData['old'] ?? $this->shared['old'] ?? [];
        if (is_array($old) && array_key_exists($field, $old)) {
            return $old[$field];
        }

        return $default;
    }

    public function csrfToken(): string
    {
        return Csrf::token();
    }

    public function csrfField(): string
    {
        return '<input type="hidden" name="_token" value="' . $this->e(Csrf::token()) . '">';
    }

    private function assertBuffersClosed(): void
    {
        if ($this->sectionStack !== []) {
            $unclosed = implode(', ', $this->sectionStack);
            throw new LogicException("Unclosed view section(s): {$unclosed}");
        }
        if ($this->pushStack !== []) {
            $unclosed = implode(', ', $this->pushStack);
            throw new LogicException("Unclosed view stack push(es): {$unclosed}");
        }
    }

    private function cleanupOpenBuffers(): void
    {
        $openCount = count($this->sectionStack) + count($this->pushStack);
        while ($openCount > 0 && ob_get_level() > 0) {
            ob_end_clean();
            $openCount--;
        }
    }

    private function resetRenderState(): void
    {
        $this->sections = [];
        $this->sectionStack = [];
        $this->stacks = [];
        $this->pushStack = [];
        $this->layoutOverride = null;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderFile(string $template, array $data): string
    {
        $file = $this->resolveTemplatePath($template);
        $mergedData = array_merge($this->shared, $data);
        $previousData = $this->currentData;
        $this->currentData = $mergedData;
        $view = $this;

        $renderScope = static function (string $__file, array $__data) use ($view): string {
            extract($__data, EXTR_SKIP);
            ob_start();
            try {
                require $__file;
                return (string) ob_get_clean();
            } catch (\Throwable $e) {
                ob_end_clean();
                throw $e;
            }
        };

        try {
            return $renderScope($file, $mergedData);
        } finally {
            $this->currentData = $previousData;
        }
    }

    private function resolveTemplatePath(string $template): string
    {
        if (str_contains($template, "\0")) {
            throw new InvalidArgumentException('Template name contains invalid null byte.');
        }

        $trimmed = trim($template, "/\\");
        if ($trimmed === '' || str_contains($trimmed, '..') || str_starts_with($trimmed, '.') || str_ends_with($trimmed, '.')) {
            throw new InvalidArgumentException("Invalid template name: {$template}");
        }

        $segments = preg_split('#[./\\\\]+#', $trimmed);
        if ($segments === false || $segments === []) {
            throw new InvalidArgumentException("Invalid template name: {$template}");
        }

        foreach ($segments as $segment) {
            if ($segment === '') {
                throw new InvalidArgumentException("Invalid template path segment in: {$template}");
            }
        }

        $candidate = $this->viewsPath . DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, $segments) . '.php';
        $realFile = realpath($candidate);

        if ($realFile === false || !is_file($realFile) || !str_starts_with($realFile, $this->realViewsPath . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException("View template not found: {$template}");
        }

        return $realFile;
    }
}
