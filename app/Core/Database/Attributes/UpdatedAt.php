<?php

declare(strict_types=1);

namespace App\Core\Database\Attributes;

use Attribute;

/**
 * Automatically updates a timestamp property whenever the entity is saved.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class UpdatedAt
{
    public function __construct(
        public readonly ?string $column = null,
    ) {
    }
}
