<?php

namespace App\Actions;

use App\Exceptions\InsufficientInventoryException;
use App\Exceptions\InventoryNotFoundException;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Reservation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Transfers stock from one warehouse to another.
 *
 * Flow:
 * 1. Begin transaction.
 * 2. Lock both source and destination inventory rows in a consistent
 *    order (by lowest ID first) to prevent deadlocks.
 * 3. Validate source inventory exists and has enough total stock
 *    (total_quantity >= quantity).
 * 4. Move total_quantity from source to destination.
 * 5. If transfer quantity exceeds available stock, move reserved_quantity
 *    deficit and re-assign active Reservation records to the destination warehouse.
 * 6. Log InventoryMovements.
 * 7. Commit transaction.
 */
class TransferInventoryAction
{
    /**
     * Execute the transfer.
     *
     * @param  int  $productId  The product to transfer.
     * @param  int  $fromWarehouseId  The source warehouse.
     * @param  int  $toWarehouseId  The destination warehouse.
     * @param  int  $quantity  The quantity to transfer (must be > 0).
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
            throw new \InvalidArgumentException('Source and destination warehouses must be different.');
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

            if (! $sourceInventory) {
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

            if (! $lockedSource || ! $lockedDest) {
                throw new InventoryNotFoundException(
                    "Inventory rows for product #{$productId} could not be locked for transfer."
                );
            }

            // Validate source has enough total stock
            if ($lockedSource->total_quantity < $quantity) {
                throw new InsufficientInventoryException('Not enough total stock to transfer.');
            }

            $availableToMove = min($lockedSource->availableQuantity, $quantity);
            $reservedToMove = $quantity - $availableToMove;

            // Move total stock
            $lockedSource->decrement('total_quantity', $quantity);
            $lockedDest->increment('total_quantity', $quantity);

            // If reserved stock is included in transfer, adjust reserved_quantity & re-assign reservation records
            if ($reservedToMove > 0) {
                $lockedSource->decrement('reserved_quantity', $reservedToMove);
                $lockedDest->increment('reserved_quantity', $reservedToMove);

                $activeReservations = Reservation::where('product_id', $productId)
                    ->where('warehouse_id', $fromWarehouseId)
                    ->where('status', 'active')
                    ->get();

                $remainingToReassign = $reservedToMove;
                foreach ($activeReservations as $reservation) {
                    if ($remainingToReassign <= 0) {
                        break;
                    }

                    if ($reservation->quantity <= $remainingToReassign) {
                        $remainingToReassign -= $reservation->quantity;
                        $reservation->update(['warehouse_id' => $toWarehouseId]);
                    } else {
                        // Partial split of reservation to new warehouse
                        $newQty = $reservation->quantity - $remainingToReassign;
                        $reservation->update(['quantity' => $newQty]);

                        Reservation::create([
                            'product_id' => $productId,
                            'warehouse_id' => $toWarehouseId,
                            'order_id' => $reservation->order_id,
                            'quantity' => $remainingToReassign,
                            'status' => 'active',
                            'expires_at' => $reservation->expires_at,
                        ]);

                        $remainingToReassign = 0;
                    }
                }

                if ($remainingToReassign > 0) {
                    throw new \RuntimeException(
                        "Inconsistent inventory: {$remainingToReassign} reserved units of product #{$productId} in warehouse #{$fromWarehouseId} have no matching active reservation to re-assign."
                    );
                }
            }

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

            Cache::forget('dashboard.data');
        });
    }
}
