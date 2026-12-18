<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Security\Csrf;

/**
 * Base controller providing view, JSON, and redirect helpers.
 */
abstract class Controller
{
    private ?View $view = null;
    private ?Request $request = null;
    private ?string $layout = null;

    public function setView(View $view): void
    {
        $this->view = $view;
    }

    public function setRequest(Request $request): void
    {
        $this->request = $request;
    }

    public function setLayout(?string $layout): void
    {
        $this->layout = $layout;
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function view(
        string $template,
        array $data = [],
        int $status = 200,
        ?string $layout = null
    ): Response {
        if ($this->view === null) {
            throw new \RuntimeException('View renderer has not been initialized on controller.');
        }

        if ($this->request !== null && !array_key_exists('currentPath', $data)) {
            $data['currentPath'] = $this->request->path();
        }

        return Response::html($this->view->render($template, $data, $layout, $this->layout), $status);
    }

    protected function json(mixed $data, int $status = 200): Response
    {
        return Response::json($data, $status);
    }

    /**
     * Validates incoming request data against validation rules.
     *
     * @param array<string, string|string[]> $rules
     * @param array<string, string> $messages
     * @return array<string, mixed>
     */
    protected function validate(Request $request, array $rules, array $messages = []): array
    {
        return $request->validate($rules, $messages);
    }

    protected function verifyCsrf(Request $request): void
    {
        Csrf::verify($request);
    }

    protected function redirect(string $url, int $status = 302): Response
    {
        return Response::redirect($url, $status);
    }
}
