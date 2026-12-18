<?php

declare(strict_types=1);

namespace App\Core\Database\Attributes;

use Attribute;

/**
 * Automatically populates a timestamp property when the entity is inserted.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class CreatedAt
{
    public function __construct(
        public readonly ?string $column = null,
    ) {
    }
}
