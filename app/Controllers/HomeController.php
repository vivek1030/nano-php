<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Attributes\Controller as ControllerAttribute;
use App\Core\Attributes\GetMapping;
use App\Core\Attributes\Layout;
use App\Core\Controller;
use App\Core\Response;
use App\Core\Router;

#[ControllerAttribute]
final class HomeController extends Controller
{
    #[GetMapping('/')]
    public function index(Router $router): Response
    {
        return $this->view('pages/home', [
            'title' => 'Home - PHP Micro Framework',
            'heading' => 'Lightweight PHP Framework',
            'description' => 'Spring Boot style attribute routing, clean controllers, and a master layout with separate header and footer partials.',
            'routes' => $router->getRoutes(),
        ]);
    }

    #[GetMapping('/about')]
    public function about(): Response
    {
        return $this->view('pages/about', [
            'title' => 'About - PHP Micro Framework',
            'heading' => 'About This Framework',
            'features' => [
                'Zero external dependencies with PSR-4 style autoloading',
                'Spring Boot style attributes: #[Controller], #[RequestMapping], #[GetMapping], #[PostMapping]',
                'Automatic path variable binding (e.g., /hello/{name})',
                'View engine with master layouts, partials, sections, stacks, shared data, and safe HTML helpers',
                'Spring Boot JPA-style entities & repositories with Laravel-style queries, custom SQL, and multi-database support (SQLite default)',
            ],
        ]);
    }

    #[GetMapping('/hello/{name}')]
    public function hello(string $name): Response
    {
        return $this->view('pages/hello', [
            'title' => "Hello {$name}",
            'name' => $name,
        ]);
    }

    #[GetMapping('/minimal')]
    #[Layout('layouts/minimal')]
    public function minimal(): Response
    {
        return $this->view('pages/minimal', [
            'title' => 'Minimal Layout - PHP Micro Framework',
        ]);
    }
}
