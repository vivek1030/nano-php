<?php

declare(strict_types=1);

namespace App\Core\Database\Attributes;

use Attribute;

/**
 * Maps an entity property to a database column with optional DDL metadata.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class Column
{
    public const NO_DEFAULT = '__NANO_NO_DEFAULT__';

    public function __construct(
        public readonly ?string $name = null,
        public readonly ?string $type = null,
        public readonly ?int $length = null,
        public readonly ?bool $nullable = null,
        public readonly bool $unique = false,
        public readonly mixed $default = self::NO_DEFAULT,
        public readonly ?int $precision = null,
        public readonly ?int $scale = null,
    ) {
    }
}
