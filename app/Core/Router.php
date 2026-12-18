<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Attributes\Controller as ControllerAttribute;
use App\Core\Attributes\Layout as LayoutAttribute;
use App\Core\Attributes\RequestMapping;
use App\Core\Attributes\RestController as RestControllerAttribute;
use App\Core\Database\Connection;
use App\Core\Database\ConnectionManager;
use App\Core\Database\Jpa\EntityManager;
use App\Core\Database\Repository;
use App\Core\Security\CsrfException;
use App\Core\Validation\ValidationException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use RuntimeException;

/**
 * Reflection-based Spring Boot style router using PHP 8 attributes.
 */
final class Router
{
    /**
     * @var array<int, array{
     *     methods: string[],
     *     path: string,
     *     regex: string,
     *     controller: class-string,
     *     action: string,
     *     isRest: bool
     * }>
     */
    private array $routes = [];

    public function __construct(
        private readonly View $view,
        private readonly ?ConnectionManager $database = null,
        private readonly ?EntityManager $entityManager = null,
    ) {
    }

    /**
     * Scans a directory for controller classes and registers their mapped routes.
     */
    public function discoverControllers(string $controllersDir, string $baseNamespace = 'App\\Controllers'): void
    {
        if (!is_dir($controllersDir)) {
            return;
        }

        $root = rtrim($controllersDir, DIRECTORY_SEPARATOR);
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));

        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $relative = substr($file->getPathname(), strlen($root) + 1);
            $className = $baseNamespace . '\\' . str_replace(
                [DIRECTORY_SEPARATOR, '.php'],
                ['\\', ''],
                $relative
            );

            if (class_exists($className)) {
                $this->registerController($className);
            }
        }
    }

    /**
     * @param class-string[] $controllerClasses
     */
    public function registerControllers(array $controllerClasses): void
    {
        foreach ($controllerClasses as $controllerClass) {
            $this->registerController($controllerClass);
        }
    }

    /**
     * @param class-string $controllerClass
     */
    public function registerController(string $controllerClass): void
    {
        $refClass = new ReflectionClass($controllerClass);
        if ($refClass->isAbstract()) {
            return;
        }

        $controllerAttrs = $refClass->getAttributes(ControllerAttribute::class, ReflectionAttribute::IS_INSTANCEOF);
        $classMappings = $refClass->getAttributes(RequestMapping::class, ReflectionAttribute::IS_INSTANCEOF);
        $isRest = $refClass->getAttributes(RestControllerAttribute::class) !== [];

        // Require either #[Controller], #[RestController], or class-level #[RequestMapping] so utility classes are skipped.
        if ($controllerAttrs === [] && $classMappings === []) {
            return;
        }

        $prefixes = [];
        if ($controllerAttrs !== []) {
            $ctrlPrefix = $controllerAttrs[0]->newInstance()->prefix;
            if ($ctrlPrefix !== '') {
                $prefixes[] = $ctrlPrefix;
            }
        }

        $classPaths = $classMappings !== []
            ? array_map(static fn (ReflectionAttribute $attr): string => $attr->newInstance()->path, $classMappings)
            : [''];

        foreach ($refClass->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->isStatic() || $method->isConstructor()) {
                continue;
            }

            $methodMappings = $method->getAttributes(RequestMapping::class, ReflectionAttribute::IS_INSTANCEOF);
            if ($methodMappings === []) {
                continue;
            }

            foreach ($classPaths as $classPath) {
                $basePrefix = $this->joinPaths([...$prefixes, $classPath]);

                foreach ($methodMappings as $attr) {
                    /** @var RequestMapping $mapping */
                    $mapping = $attr->newInstance();
                    $fullPath = $this->joinPaths([$basePrefix, $mapping->path]);

                    $this->routes[] = [
                        'methods' => $mapping->methods,
                        'path' => $fullPath,
                        'regex' => $this->compilePathRegex($fullPath),
                        'controller' => $controllerClass,
                        'action' => $method->getName(),
                        'isRest' => $isRest,
                    ];
                }
            }
        }
    }

    /**
     * @return array<int, array{methods: string[], path: string, controller: string, action: string}>
     */
    public function getRoutes(): array
    {
        return array_map(
            static fn (array $route): array => [
                'methods' => $route['methods'],
                'path' => $route['path'],
                'controller' => $route['controller'],
                'action' => $route['action'],
                'isRest' => $route['isRest'],
            ],
            $this->routes
        );
    }

    public function dispatch(Request $request): Response
    {
        $path = $request->path();
        $method = $request->method();
        $this->view->share('currentPath', $path);
        $allowedMethods = [];

        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $path, $matches) !== 1) {
                continue;
            }

            if (!in_array($method, $route['methods'], true)) {
                $allowedMethods = array_merge($allowedMethods, $route['methods']);
                continue;
            }

            $routeParams = [];
            foreach ($matches as $key => $value) {
                if (is_string($key)) {
                    $routeParams[$key] = rawurldecode($value);
                }
            }

            try {
                return $this->invokeAction(
                    $route['controller'],
                    $route['action'],
                    $request->withRouteParams($routeParams),
                    $routeParams,
                    $route['isRest']
                );
            } catch (ValidationException $e) {
                if ($route['isRest'] || $request->expectsJson()) {
                    return Response::json([
                        'error' => 'Validation Failed',
                        'message' => $e->getMessage(),
                        'errors' => $e->errors(),
                    ], 422);
                }

                return Response::html(
                    $this->view->render('errors/404', [
                        'title' => '422 Unprocessable Entity',
                        'currentPath' => $path,
                        'statusCode' => 422,
                        'message' => $e->getMessage(),
                    ]),
                    422
                );
            } catch (CsrfException $e) {
                if ($route['isRest'] || $request->expectsJson()) {
                    return Response::json([
                        'error' => 'Page Expired',
                        'message' => $e->getMessage(),
                    ], 419);
                }

                return Response::html(
                    $this->view->render('errors/404', [
                        'title' => '419 Page Expired',
                        'currentPath' => $path,
                        'statusCode' => 419,
                        'message' => $e->getMessage(),
                    ]),
                    419
                );
            }
        }

        if ($allowedMethods !== []) {
            $allowed = implode(', ', array_unique($allowedMethods));
            if ($request->expectsJson()) {
                $jsonResponse = Response::json([
                    'error' => 'Method Not Allowed',
                    'message' => "Method {$method} is not allowed for {$path}. Allowed: {$allowed}",
                ], 405);
                return new Response(
                    $jsonResponse->content(),
                    405,
                    array_merge($jsonResponse->headers(), ['Allow' => $allowed])
                );
            }

            return new Response(
                $this->view->render('errors/404', [
                    'title' => '405 Method Not Allowed',
                    'currentPath' => $path,
                    'statusCode' => 405,
                    'message' => "Method {$method} is not allowed for {$path}. Allowed: {$allowed}",
                ]),
                405,
                [
                    'Content-Type' => 'text/html; charset=UTF-8',
                    'Allow' => $allowed,
                ]
            );
        }

        if ($request->expectsJson()) {
            return Response::json([
                'error' => 'Not Found',
                'message' => "No route matches {$path}.",
            ], 404);
        }

        return Response::html(
            $this->view->render('errors/404', [
                'title' => '404 Page Not Found',
                'currentPath' => $path,
                'statusCode' => 404,
                'message' => "No route matches {$path}.",
            ]),
            404
        );
    }

    /**
     * @param class-string $controllerClass
     * @param array<string, string> $routeParams
     */
    private function invokeAction(
        string $controllerClass,
        string $action,
        Request $request,
        array $routeParams,
        bool $isRest = false
    ): Response {
        $controller = new $controllerClass();
        $refMethod = new ReflectionMethod($controller, $action);

        if ($controller instanceof Controller) {
            $controller->setView($this->view);
            $controller->setRequest($request);
            $controller->setLayout($this->resolveAttributeLayout($controllerClass, $refMethod));
        }

        $args = [];

        foreach ($refMethod->getParameters() as $param) {
            $type = $param->getType();
            if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                $typeName = $type->getName();
                if ($typeName === Request::class) {
                    $args[] = $request;
                    continue;
                }
                if ($typeName === self::class) {
                    $args[] = $this;
                    continue;
                }
                if ($typeName === ConnectionManager::class && $this->database !== null) {
                    $args[] = $this->database;
                    continue;
                }
                if ($typeName === Connection::class && $this->database !== null) {
                    $args[] = $this->database->connection();
                    continue;
                }
                if ($typeName === EntityManager::class && $this->entityManager !== null) {
                    $args[] = $this->entityManager;
                    continue;
                }
                if (is_subclass_of($typeName, Repository::class) && $this->entityManager !== null) {
                    $args[] = $this->entityManager->getRepository($typeName);
                    continue;
                }
            }

            $name = $param->getName();
            if (array_key_exists($name, $routeParams)) {
                $args[] = $this->castParam($routeParams[$name], $type);
                continue;
            }

            if ($param->isDefaultValueAvailable()) {
                $args[] = $param->getDefaultValue();
                continue;
            }

            throw new RuntimeException(
                "Unable to resolve parameter \${$name} for {$controllerClass}::{$action}()"
            );
        }

        $result = $refMethod->invokeArgs($controller, $args);

        if ($result instanceof Response) {
            return $result;
        }

        if ($isRest || is_array($result)) {
            return Response::json($result);
        }

        return Response::html((string) $result);
    }

    /**
     * @param class-string $controllerClass
     */
    private function resolveAttributeLayout(string $controllerClass, ReflectionMethod $method): ?string
    {
        $methodLayouts = $method->getAttributes(LayoutAttribute::class);
        if ($methodLayouts !== []) {
            return $methodLayouts[0]->newInstance()->name;
        }

        $classLayouts = (new ReflectionClass($controllerClass))->getAttributes(LayoutAttribute::class);
        if ($classLayouts !== []) {
            return $classLayouts[0]->newInstance()->name;
        }

        return null;
    }

    private function castParam(string $value, ?\ReflectionType $type): mixed
    {
        if (!$type instanceof ReflectionNamedType || !$type->isBuiltin()) {
            return $value;
        }

        return match ($type->getName()) {
            'int' => (int) $value,
            'float' => (float) $value,
            'bool' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            default => $value,
        };
    }

    /**
     * @param string[] $segments
     */
    private function joinPaths(array $segments): string
    {
        $parts = [];
        foreach ($segments as $segment) {
            $trimmed = trim($segment, '/');
            if ($trimmed !== '') {
                $parts[] = $trimmed;
            }
        }

        return $parts === [] ? '/' : '/' . implode('/', $parts);
    }

    private function compilePathRegex(string $path): string
    {
        if ($path === '/') {
            return '#^/$#';
        }

        $segments = explode('/', trim($path, '/'));
        $patternParts = [];

        foreach ($segments as $segment) {
            if (preg_match('/^\{([a-zA-Z_][a-zA-Z0-9_]*)\}$/', $segment, $match) === 1) {
                $patternParts[] = '(?P<' . $match[1] . '>[^/]+)';
            } else {
                $patternParts[] = preg_quote($segment, '#');
            }
        }

        return '#^/' . implode('/', $patternParts) . '$#';
    }
}
