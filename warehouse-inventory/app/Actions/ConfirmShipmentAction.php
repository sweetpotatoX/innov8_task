<?php

namespace App\Actions;

use App\Exceptions\InvalidShipmentException;
use App\Exceptions\InventoryNotFoundException;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Reservation;
use App\Models\ReservationHistory;
use App\Models\Shipment;
use Illuminate\Support\Facades\Cache;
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
     * @param  int  $shipmentId  The shipment to confirm.
     *
     * @throws InvalidShipmentException
     * @throws InventoryNotFoundException
     */
    public function execute(int $shipmentId): void
    {
        DB::transaction(function () use ($shipmentId) {
            $shipment = Shipment::with(['order.reservations' => function ($query) {
                $query->where('status', 'active');
            }])->findOrFail($shipmentId);

            if ($shipment->status !== 'pending') {
                throw new InvalidShipmentException;
            }

            $reservations = $shipment->order->reservations;
            if ($reservations->isEmpty()) {
                // Nothing to ship, but maybe we just mark shipment as shipped anyway?
                $shipment->update(['status' => 'shipped', 'shipped_at' => now()]);

                return;
            }

            // Deadlock prevention: Find all relevant inventory IDs first, sort them, then lock them.
            // Since Reservation doesn't have inventory_id, we look it up.
            $inventoryIds = [];
            foreach ($reservations as $reservation) {
                // This is a dirty read just to get the ID, which is fine since IDs don't change.
                $inv = Inventory::where('product_id', $reservation->product_id)
                    ->where('warehouse_id', $reservation->warehouse_id)
                    ->first();
                if ($inv) {
                    $inventoryIds[] = $inv->id;
                }
            }

            $inventoryIds = array_unique($inventoryIds);
            sort($inventoryIds); // Lock in ascending order

            // Acquire locks
            $lockedInventories = Inventory::whereIn('id', $inventoryIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy(function ($inv) {
                    return $inv->product_id.'-'.$inv->warehouse_id;
                });

            foreach ($reservations as $reservation) {
                $key = $reservation->product_id.'-'.$reservation->warehouse_id;
                $inventory = $lockedInventories->get($key);

                if (! $inventory) {
                    throw new InventoryNotFoundException(
                        "No inventory record for product #{$reservation->product_id} in warehouse #{$reservation->warehouse_id}; cannot ship reservation #{$reservation->id}."
                    );
                }

                // Update inventory
                $inventory->decrement('total_quantity', $reservation->quantity);
                $inventory->decrement('reserved_quantity', $reservation->quantity);

                // Update reservation status and log history
                $oldStatus = $reservation->status;
                $reservation->update(['status' => 'fulfilled']);

                ReservationHistory::create([
                    'reservation_id' => $reservation->id,
                    'old_status' => $oldStatus,
                    'new_status' => 'fulfilled',
                ]);

                // Log movement
                InventoryMovement::create([
                    'inventory_id' => $inventory->id,
                    'movement_type' => 'ship',
                    'quantity' => $reservation->quantity,
                    'reference_type' => Reservation::class,
                    'reference_id' => $reservation->id,
                ]);
            }

            // Update shipment
            $shipment->update(['status' => 'shipped', 'shipped_at' => now()]);

            Cache::forget('dashboard.data');
        });
    }
}
