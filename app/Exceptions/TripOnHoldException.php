<?php

namespace App\Exceptions;

use RuntimeException;

/** The trip's host has not saved payment details yet, so it takes no new bookings. See PaymentDetails. */
class TripOnHoldException extends RuntimeException
{
    public function __construct(string $message = 'This trip is not taking bookings right now.')
    {
        parent::__construct($message);
    }
}
