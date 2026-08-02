<?php

namespace App\Actions;

use App\Actions\Concerns\FreesReservedStock;
use App\Exceptions\InvalidReservationException;

/**
 * Releases an active reservation, freeing the reserved stock.
 *
 * Flow:
 * 1. Begin transaction.
 * 2. Find the reservation and validate it is 'active'.
 * 3. Look up the corresponding inventory record with lockForUpdate.
 * 4. Update reservation status to 'released'.
 * 5. Decrement inventory.reserved_quantity atomically.
 * 6. Log an InventoryMovement of type 'release'.
 * 7. Commit transaction.
 *
 * If the reservation is not active, throws InvalidReservationException
 * and the transaction is rolled back.
 */
class ReleaseReservationAction
{
    use FreesReservedStock;

    /**
     * Execute the release.
     *
     * @throws InvalidReservationException
     */
    public function execute(int $reservationId): void
    {
        $this->freeReservedStock($reservationId, 'released', 'release');
    }
}
