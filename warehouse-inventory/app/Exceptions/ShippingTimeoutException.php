<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when an external shipping API times out or has a transient error.
 * The job should let this bubble up so that the queue system can retry it with backoff.
 */
class ShippingTimeoutException extends RuntimeException
{
    public function __construct(
        string $message = 'Carrier API connection timed out. Retry recommended.',
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}
