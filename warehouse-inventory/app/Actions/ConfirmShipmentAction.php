<?php

namespace App\Actions;

use App\Exceptions\InvalidShipmentException;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Reservation;
use App\Models\Shipment;
use Illuminate\Support\Facades\DB;

/**
 * Confirms a full shipment — ships all active reservations on the order.
 *
 * Flow:
 * 1. Begin transaction.
 * 2. Find the shipment and validate it is 'pending'.
 * 3. Eager-load the order's active reservations.
 * 4. For each active reservation:
 *    a. Lock the inventory row (lockForUpdate).
 *    b. Decrement inventory.total_quantity by reservation quantity.
 *    c. Decrement inventory.reserved_quantity by reservation quantity.
 *    d. Mark reservation status as 'fulfilled'.
 *    e. Log an InventoryMovement of type 'ship'.
 * 5. Update shipment status to 'shipped' with shipped_at = now().
 * 6. Commit transaction.
 *
 * If the shipment is not pending, throws InvalidShipmentException.
 */
class ConfirmShipmentAction
{
    /**
     * Execute the shipment confirmation.
     *
     * @param int $shipmentId The shipment to confirm.
     * @return void
     *
     * @throws InvalidShipmentException
     */
    public function execute(int $shipmentId): void
    {
        // TODO: Phase 2.5 — Implement with DB::transaction + lockForUpdate
        throw new \RuntimeException('Not implemented yet.');
    }
}
