<?php

declare(strict_types=1);

namespace App\Core\Attributes;

use Attribute;

/**
 * Maps HTTP requests to controller classes (base path) or handler methods.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
class RequestMapping
{
    /** @var string[] */
    public readonly array $methods;

    /**
     * @param string|string[] $method
     */
    public function __construct(
        public readonly string $path = '',
        string|array $method = ['GET']
    ) {
        $methods = is_array($method) ? $method : [$method];
        $this->methods = array_map('strtoupper', $methods);
    }
}
