<?php

declare(strict_types=1);

namespace App\Core\Security;

use RuntimeException;

/**
 * Thrown when a state-changing web request fails CSRF token validation.
 */
final class CsrfException extends RuntimeException
{
    public function __construct(string $message = 'Invalid or missing CSRF token.')
    {
        parent::__construct($message, 419);
    }
}
