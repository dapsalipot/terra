<?php

namespace App\Exceptions;

use RuntimeException;

/** A provider vouched for an address that has no account, where a new account may not be made. Carries the address. */
class NoAccountYetException extends RuntimeException
{
    public function __construct(public readonly string $email)
    {
        parent::__construct('There is no joinr.ph account for '.$email.' yet.');
    }
}
