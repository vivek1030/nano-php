<?php

declare(strict_types=1);

namespace App\Core\Validation;

use RuntimeException;

/**
 * Thrown when request input fails validation rules.
 */
final class ValidationException extends RuntimeException
{
    /**
     * @param array<string, string[]> $errors
     */
    public function __construct(
        private readonly array $errors,
        string $message = 'Validation failed.'
    ) {
        parent::__construct($message, 422);
    }

    /**
     * @return array<string, string[]>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    public function firstError(string $field): ?string
    {
        return $this->errors[$field][0] ?? null;
    }
}
