<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when a reservation or transfer is attempted but the
 * available stock (total_quantity - reserved_quantity) is less
 * than the requested quantity.
 */
class InsufficientInventoryException extends RuntimeException
{
    public function __construct(
        string $message = 'Not enough stock available.',
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}
