<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when an operation is attempted on a shipment that
 * is not in the expected state (e.g., trying to confirm a
 * shipment that has already been shipped or delivered).
 */
class InvalidShipmentException extends RuntimeException
{
    public function __construct(
        string $message = 'Shipment is not in a valid state for this operation.',
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}
