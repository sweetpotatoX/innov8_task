<?php

namespace App\Actions;

use App\Exceptions\InsufficientInventoryException;
use App\Exceptions\InventoryNotFoundException;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use Illuminate\Support\Facades\DB;

/**
 * Transfers stock from one warehouse to another.
 *
 * Flow:
 * 1. Begin transaction.
 * 2. Lock both source and destination inventory rows in a consistent
 *    order (by lowest ID first) to prevent deadlocks.
 * 3. Validate source inventory exists and has enough available stock
 *    (total_quantity - reserved_quantity >= quantity).
 * 4. Decrement source inventory.total_quantity by quantity.
 * 5. Find or create destination inventory record, increment its
 *    total_quantity by quantity.
 * 6. Log two InventoryMovements:
 *    a. 'transfer_out' on the source inventory (negative quantity).
 *    b. 'transfer_in' on the destination inventory (positive quantity).
 * 7. Commit transaction.
 *
 * Note: Only unreserved (available) stock can be transferred.
 * Reserved stock stays locked to its reservation.
 */
class TransferInventoryAction
{
    /**
     * Execute the transfer.
     *
     * @param int $productId       The product to transfer.
     * @param int $fromWarehouseId The source warehouse.
     * @param int $toWarehouseId   The destination warehouse.
     * @param int $quantity        The quantity to transfer (must be > 0).
     * @return void
     *
     * @throws InventoryNotFoundException
     * @throws InsufficientInventoryException
     */
    public function execute(int $productId, int $fromWarehouseId, int $toWarehouseId, int $quantity): void
    {
        // TODO: Phase 2.6 — Implement with DB::transaction + lockForUpdate
        throw new \RuntimeException('Not implemented yet.');
    }
}
