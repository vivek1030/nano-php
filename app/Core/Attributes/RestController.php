<?php

declare(strict_types=1);

namespace App\Core\Attributes;

use Attribute;

/**
 * Marks a class as a REST API controller whose responses default to JSON.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class RestController extends Controller
{
    public function __construct(string $prefix = '')
    {
        parent::__construct($prefix);
    }
}
