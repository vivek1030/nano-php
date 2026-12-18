<?php

declare(strict_types=1);

namespace App\Core\Database\Attributes;

use Attribute;

/**
 * Marks an entity property as the primary key.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class Id
{
}
