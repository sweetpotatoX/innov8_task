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
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('Transfer quantity must be greater than 0.');
        }

        if ($fromWarehouseId === $toWarehouseId) {
            return; // Nothing to do
        }

        DB::transaction(function () use ($productId, $fromWarehouseId, $toWarehouseId, $quantity) {
            // Find or create destination first so we have an ID to sort for locking
            $destInventory = Inventory::firstOrCreate(
                ['product_id' => $productId, 'warehouse_id' => $toWarehouseId],
                ['total_quantity' => 0, 'reserved_quantity' => 0]
            );

            $sourceInventory = Inventory::where('product_id', $productId)
                ->where('warehouse_id', $fromWarehouseId)
                ->first();

            if (!$sourceInventory) {
                throw new InventoryNotFoundException('Source inventory not found.');
            }

            // Deadlock prevention: sort IDs and lock in ascending order
            $ids = [$sourceInventory->id, $destInventory->id];
            sort($ids);

            $lockedInventories = Inventory::whereIn('id', $ids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // Now get the locked instances
            $lockedSource = $lockedInventories->get($sourceInventory->id);
            $lockedDest = $lockedInventories->get($destInventory->id);

            // Validate source has enough available stock
            if ($lockedSource->availableQuantity < $quantity) {
                throw new InsufficientInventoryException('Not enough available stock to transfer.');
            }

            // Update quantities
            $lockedSource->decrement('total_quantity', $quantity);
            $lockedDest->increment('total_quantity', $quantity);

            // Log movements
            InventoryMovement::create([
                'inventory_id' => $lockedSource->id,
                'movement_type' => 'transfer_out',
                'quantity' => $quantity,
            ]);

            InventoryMovement::create([
                'inventory_id' => $lockedDest->id,
                'movement_type' => 'transfer_in',
                'quantity' => $quantity,
            ]);
        });
    }
}
