<?php

namespace App\Actions;

use App\Exceptions\InsufficientInventoryException;
use App\Exceptions\InventoryNotFoundException;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Reservation;
use Illuminate\Support\Facades\DB;

/**
 * Reserves inventory for an order.
 *
 * Flow:
 * 1. Begin transaction with pessimistic lock on the inventory row.
 * 2. Check available stock (total_quantity - reserved_quantity).
 * 3. Create a Reservation record with status 'active'.
 * 4. Increment inventory.reserved_quantity atomically.
 * 5. Log an InventoryMovement of type 'reserve'.
 * 6. Commit transaction.
 *
 * If available stock is insufficient, throws InsufficientInventoryException
 * and the transaction is rolled back automatically.
 */
class ReserveInventoryAction
{
    /**
     * Execute the reservation.
     *
     * @param int $productId   The product to reserve.
     * @param int $warehouseId The warehouse to reserve from.
     * @param int $quantity    The quantity to reserve (must be > 0).
     * @param int $orderId     The order this reservation belongs to.
     * @return Reservation     The newly created reservation.
     *
     * @throws InventoryNotFoundException
     * @throws InsufficientInventoryException
     */
    public function execute(int $productId, int $warehouseId, int $quantity, int $orderId): Reservation
    {
        // TODO: Phase 2.3 — Implement with DB::transaction + lockForUpdate
        throw new \RuntimeException('Not implemented yet.');
    }
}
