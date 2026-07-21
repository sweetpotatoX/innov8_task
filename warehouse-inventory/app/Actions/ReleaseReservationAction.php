<?php

namespace App\Actions;

use App\Exceptions\InvalidReservationException;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Reservation;
use Illuminate\Support\Facades\DB;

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
    /**
     * Execute the release.
     *
     * @param int $reservationId The reservation to release.
     * @return void
     *
     * @throws InvalidReservationException
     */
    public function execute(int $reservationId): void
    {
        // TODO: Phase 2.4 — Implement with DB::transaction + lockForUpdate
        throw new \RuntimeException('Not implemented yet.');
    }
}
