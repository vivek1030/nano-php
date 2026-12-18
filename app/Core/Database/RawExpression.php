<?php

declare(strict_types=1);

namespace App\Core\Database;

/**
 * Wraps a raw SQL fragment that should not be quoted by QueryBuilder.
 */
final class RawExpression
{
    public function __construct(
        public readonly string $value
    ) {
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
