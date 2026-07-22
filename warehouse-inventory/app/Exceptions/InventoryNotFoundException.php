<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when no inventory record exists for a given
 * product_id + warehouse_id combination.
 */
class InventoryNotFoundException extends RuntimeException
{
    public function __construct(
        string $message = 'No inventory record found for this product and warehouse.',
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}
