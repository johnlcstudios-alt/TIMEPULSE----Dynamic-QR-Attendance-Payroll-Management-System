<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

/** Input validation failure. */
class ValidationException extends AppException
{
    public function __construct(public readonly array $errors = [], string $message = 'The given data was invalid.')
    {
        parent::__construct($message);
    }
}
