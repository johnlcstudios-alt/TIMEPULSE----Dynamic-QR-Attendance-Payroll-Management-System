<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

/** Authentication required. */
class AuthException extends AppException
{
    public function __construct(string $message = 'Authentication required.', public readonly ?string $loginUrl = null)
    {
        parent::__construct($message);
    }
}
