<?php

namespace App\Exceptions;

use Exception;

class BookingAlreadyCancelledException extends Exception
{
    public function __construct()
    {
        parent::__construct('Booking is already cancelled.');
    }
}
