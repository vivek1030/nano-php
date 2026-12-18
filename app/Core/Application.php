<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Config\Env;
use App\Core\Database\ConnectionManager;
use App\Core\Database\Jpa\EntityManager;

/**
 * Lightweight application bootstrap that wires env config, database/JPA, views, and routing.
 */
final class Application
{
    private readonly View $view;
    private readonly Router $router;
    private readonly ConnectionManager $database;
    private readonly EntityManager $entityManager;

    public function __construct(string $baseDir)
    {
        $base = rtrim($baseDir, DIRECTORY_SEPARATOR);

        Env::load($base . DIRECTORY_SEPARATOR . '.env');

        $dbConfigFile = $base . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';
        $dbConfig = is_file($dbConfigFile)
            ? require $dbConfigFile
            : [
                'default' => 'sqlite',
                'auto_create_sqlite' => true,
                'connections' => [
                    'sqlite' => [
                        'driver' => 'sqlite',
                        'database' => $base . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'database.sqlite',
                    ],
                ],
            ];

        $this->database = new ConnectionManager(is_array($dbConfig) ? $dbConfig : []);
        ConnectionManager::setInstance($this->database);
        $this->entityManager = new EntityManager($this->database);

        $this->view = new View($base . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views');
        $this->view->share([
            'appName' => 'PHP Micro',
            'year' => date('Y'),
        ]);

        $this->router = new Router($this->view, $this->database, $this->entityManager);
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

    public function database(): ConnectionManager
    {
        return $this->database;
    }

    public function entityManager(): EntityManager
    {
        return $this->entityManager;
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
