<?php

namespace App\Exceptions;

use RuntimeException;

class EventAlreadyCancelledException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Event already cancelled.');
    }
}
