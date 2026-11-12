<?php

namespace App\Exceptions;

use RuntimeException;

class BookingAlreadyCancelledException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Booking is already cancelled.');
    }
}
