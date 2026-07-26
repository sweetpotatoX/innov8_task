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
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('Quantity must be greater than zero.');
        }

        return DB::transaction(function () use ($productId, $warehouseId, $quantity, $orderId) {
            // 1. Fetch inventory using pessimistic lock
            $inventory = Inventory::where('product_id', $productId)
                ->where('warehouse_id', $warehouseId)
                ->lockForUpdate()
                ->first();

            if (!$inventory) {
                throw new InventoryNotFoundException();
            }

            // 2. Check available stock
            if ($inventory->availableQuantity < $quantity) {
                throw new InsufficientInventoryException();
            }

            // 3. Create Reservation
            $reservation = Reservation::create([
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
                'order_id' => $orderId,
                'quantity' => $quantity,
                'status' => 'active',
                'expires_at' => now()->addHour(), // 1 hour expiration
            ]);

            // Dispatch reactive delayed job to expire this reservation automatically in Redis
            \App\Jobs\ExpireReservationJob::dispatch($reservation->id)
                ->delay($reservation->expires_at);

            // 4. Increment reserved_quantity
            $inventory->increment('reserved_quantity', $quantity);

            // 5. Log InventoryMovement
            InventoryMovement::create([
                'inventory_id' => $inventory->id,
                'movement_type' => 'reserve',
                'quantity' => $quantity,
                'reference_type' => Reservation::class,
                'reference_id' => $reservation->id,
            ]);

            \Illuminate\Support\Facades\Cache::forget('dashboard.data');

            return $reservation;
        });
    }
}
