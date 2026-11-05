<?php

namespace App\Exceptions;

use RuntimeException;

class EventNotAvailableForBookingException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Event not available for booking.');
    }
}
