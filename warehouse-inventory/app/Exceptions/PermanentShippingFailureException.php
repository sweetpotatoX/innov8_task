<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when an external shipping API returns a permanent failure
 * (e.g. bad address, rejected payload, invalid credentials).
 * The job should catch this, mark the shipment as failed, and not retry.
 */
class PermanentShippingFailureException extends RuntimeException
{
    public function __construct(
        string $message = 'Carrier rejected shipment creation permanently.',
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}
