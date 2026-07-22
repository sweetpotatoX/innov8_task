<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when an operation is attempted on a reservation that
 * is not in the expected state (e.g., trying to release a
 * reservation that has already been released or fulfilled).
 */
class InvalidReservationException extends RuntimeException
{
    public function __construct(
        string $message = 'Reservation is not in a valid state for this operation.',
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}
