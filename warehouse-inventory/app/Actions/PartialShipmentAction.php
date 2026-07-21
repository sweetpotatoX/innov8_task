<?php

namespace App\Actions;

use App\Exceptions\InsufficientInventoryException;
use App\Exceptions\InvalidReservationException;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Reservation;
use Illuminate\Support\Facades\DB;

/**
 * Partially ships a reservation — ships only a portion of the reserved quantity.
 *
 * Flow:
 * 1. Begin transaction.
 * 2. Find the reservation and validate it is 'active'.
 * 3. Validate quantityToShip > 0 and <= reservation quantity.
 * 4. Lock the inventory row (lockForUpdate).
 * 5. Decrement inventory.total_quantity by quantityToShip.
 * 6. Decrement inventory.reserved_quantity by quantityToShip.
 * 7. Reduce reservation.quantity by quantityToShip.
 * 8. If reservation.quantity reaches 0, mark as 'fulfilled'.
 * 9. Log an InventoryMovement of type 'ship' for quantityToShip.
 * 10. Commit transaction.
 *
 * If the reservation is not active, throws InvalidReservationException.
 * If quantityToShip exceeds reservation quantity, throws InsufficientInventoryException.
 */
class PartialShipmentAction
{
    /**
     * Execute the partial shipment.
     *
     * @param int $reservationId  The reservation to partially ship.
     * @param int $quantityToShip The quantity to ship (must be > 0 and <= reservation quantity).
     * @return void
     *
     * @throws InvalidReservationException
     * @throws InsufficientInventoryException
     */
    public function execute(int $reservationId, int $quantityToShip): void
    {
        // TODO: Phase 2.6 — Implement with DB::transaction + lockForUpdate
        throw new \RuntimeException('Not implemented yet.');
    }
}
