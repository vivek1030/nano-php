<?php

declare(strict_types=1);

namespace App\Core\Attributes;

use Attribute;

/**
 * Specifies the master layout for a controller class or handler method.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
final class Layout
{
    public function __construct(
        public readonly string $name
    ) {
    }
}
