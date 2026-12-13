<?php

declare(strict_types=1);

namespace App\Core\Attributes;

use Attribute;

/**
 * Shortcut for #[RequestMapping(path, method: ['POST'])].
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final class PostMapping extends RequestMapping
{
    public function __construct(string $path = '')
    {
        parent::__construct($path, ['POST']);
    }
}
