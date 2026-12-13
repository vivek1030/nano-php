<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Lightweight application bootstrap that wires views, routing, and request handling.
 */
final class Application
{
    private readonly View $view;
    private readonly Router $router;

    public function __construct(string $baseDir)
    {
        $base = rtrim($baseDir, DIRECTORY_SEPARATOR);
        $this->view = new View($base . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views');
        $this->view->share([
            'appName' => 'PHP Micro',
            'year' => date('Y'),
        ]);
        $this->router = new Router($this->view);
        $this->router->discoverControllers($base . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Controllers');
    }

    public function router(): Router
    {
        return $this->router;
    }

    public function view(): View
    {
        return $this->view;
    }

    public function handle(Request $request): Response
    {
        return $this->router->dispatch($request);
    }

    public function run(): void
    {
        $response = $this->handle(Request::capture());
        $response->send();
    }
}
