<?php

namespace App\Exceptions;

use RuntimeException;

class IdempotencyKeyConflictException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Idempotency-Key already used with different request data.');
    }
}
