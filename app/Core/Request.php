<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Validation\Validator;

/**
 * Represents an incoming HTTP request with query, form, JSON body, header, and validation helpers.
 */
final class Request
{
    /** @var array<string, string> */
    private readonly array $headers;

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $body
     * @param array<string, string> $routeParams
     * @param array<string, string> $headers
     * @param array<string, mixed> $jsonBody
     */
    public function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly array $query = [],
        private readonly array $body = [],
        private readonly array $routeParams = [],
        array $headers = [],
        private readonly array $jsonBody = []
    ) {
        $normalized = [];
        foreach ($headers as $name => $value) {
            $normalized[strtolower((string) $name)] = (string) $value;
        }
        $this->headers = $normalized;
    }

    public static function capture(): self
    {
        $rawUri = $_SERVER['REQUEST_URI'] ?? '/';
        $parsedPath = parse_url($rawUri, PHP_URL_PATH);
        $path = self::normalizePath(is_string($parsedPath) ? $parsedPath : '/');
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $headers = self::extractHeadersFromServer($_SERVER);
        $jsonBody = self::parseJsonBody($headers['content-type'] ?? '');

        return new self($method, $path, $_GET, $_POST, [], $headers, $jsonBody);
    }

    public static function normalizePath(string $path): string
    {
        $trimmed = '/' . trim($path, '/');
        return $trimmed === '//' ? '/' : $trimmed;
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $this->jsonBody[$key] ?? $this->query[$key] ?? $default;
    }

    public function json(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->jsonBody;
        }

        return $this->jsonBody[$key] ?? $default;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return array_merge($this->query, $this->jsonBody, $this->body);
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->all());
    }

    /**
     * @param string[] $keys
     * @return array<string, mixed>
     */
    public function only(array $keys): array
    {
        $all = $this->all();
        $subset = [];
        foreach ($keys as $key) {
            if (array_key_exists($key, $all)) {
                $subset[$key] = $all[$key];
            }
        }

        return $subset;
    }

    public function param(string $key, mixed $default = null): mixed
    {
        return $this->routeParams[$key] ?? $default;
    }

    public function header(string $name, mixed $default = null): mixed
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    public function expectsJson(): bool
    {
        $accept = strtolower((string) $this->header('accept', ''));
        $contentType = strtolower((string) $this->header('content-type', ''));

        return str_contains($accept, 'application/json')
            || str_contains($contentType, 'application/json')
            || $this->path === '/api'
            || str_starts_with($this->path, '/api/');
    }

    /**
     * Validates request input and returns validated data.
     *
     * @param array<string, string|string[]> $rules
     * @param array<string, string> $messages
     * @return array<string, mixed>
     */
    public function validate(array $rules, array $messages = []): array
    {
        return Validator::validate($this->all(), $rules, $messages);
    }

    /**
     * @param array<string, string> $routeParams
     */
    public function withRouteParams(array $routeParams): self
    {
        return new self(
            $this->method,
            $this->path,
            $this->query,
            $this->body,
            $routeParams,
            $this->headers,
            $this->jsonBody
        );
    }

    /**
     * @param array<string, mixed> $server
     * @return array<string, string>
     */
    private static function extractHeadersFromServer(array $server): array
    {
        $headers = [];
        foreach ($server as $key => $value) {
            if (!is_string($value)) {
                continue;
            }
            if (str_starts_with($key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] = $value;
            } elseif ($key === 'CONTENT_TYPE') {
                $headers['content-type'] = $value;
            } elseif ($key === 'CONTENT_LENGTH') {
                $headers['content-length'] = $value;
            }
        }

        return $headers;
    }

    /**
     * @return array<string, mixed>
     */
    private static function parseJsonBody(string $contentType): array
    {
        if (!str_contains(strtolower($contentType), 'application/json')) {
            return [];
        }

        $raw = file_get_contents('php://input');
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }
}
