<?php

declare(strict_types=1);

namespace App\Core\Database\Attributes;

use Attribute;

/**
 * Configures the database table, optional schema, and connection name for an entity.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class Table
{
    public function __construct(
        public readonly string $name,
        public readonly ?string $schema = null,
        public readonly ?string $connection = null,
    ) {
    }
}
