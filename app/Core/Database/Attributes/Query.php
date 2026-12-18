<?php

declare(strict_types=1);

namespace App\Core\Database\Attributes;

use Attribute;

/**
 * Attaches a custom SQL query to a repository method.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final class Query
{
    public function __construct(
        public readonly string $sql,
        public readonly bool $hydrate = true,
        public readonly ?string $connection = null,
    ) {
    }
}
