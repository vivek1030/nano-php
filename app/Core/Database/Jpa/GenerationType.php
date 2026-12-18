<?php

declare(strict_types=1);

namespace App\Core\Database\Jpa;

enum GenerationType: string
{
    case AUTO = 'AUTO';
    case IDENTITY = 'IDENTITY';
    case UUID = 'UUID';
    case NONE = 'NONE';
}
