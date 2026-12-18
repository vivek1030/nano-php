<?php

declare(strict_types=1);

namespace App\Core\Database\Attributes;

use Attribute;

/**
 * Excludes an entity property from database persistence.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class Transient
{
}
