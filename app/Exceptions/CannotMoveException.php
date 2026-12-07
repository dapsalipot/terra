<?php

namespace App\Exceptions;

use RuntimeException;

/** A booking cannot go to the date it was asked to. The message is written for the admin who asked. */
class CannotMoveException extends RuntimeException
{
    public function __construct(string $message)
    {
        parent::__construct($message);
    }
}
