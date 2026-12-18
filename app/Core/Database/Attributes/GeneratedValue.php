<?php

declare(strict_types=1);

namespace App\Core\Database\Attributes;

use App\Core\Database\Jpa\GenerationType;
use Attribute;

/**
 * Configures primary key generation strategy for an #[Id] property.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class GeneratedValue
{
    public function __construct(
        public readonly GenerationType $strategy = GenerationType::AUTO,
    ) {
    }
}
