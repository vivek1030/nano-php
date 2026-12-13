<?php

declare(strict_types=1);

namespace App\Core\Attributes;

use Attribute;

/**
 * Marks a class as a web controller discovered by the router.
 */
#[Attribute(Attribute::TARGET_CLASS)]
class Controller
{
    public function __construct(
        public readonly string $prefix = ''
    ) {
    }
}
