<?php

declare(strict_types=1);

namespace App\Core\Database\Attributes;

use Attribute;

/**
 * Marks a class as a JPA-managed database entity.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class Entity
{
    public function __construct(
        public readonly ?string $table = null,
        public readonly ?string $connection = null,
    ) {
    }
}
