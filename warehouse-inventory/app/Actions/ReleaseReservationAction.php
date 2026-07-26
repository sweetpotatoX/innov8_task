<?php

namespace App\Actions;

use App\Exceptions\InvalidReservationException;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Reservation;
use App\Models\ReservationHistory;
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
        DB::transaction(function () use ($reservationId) {
            $reservation = Reservation::findOrFail($reservationId);

            if ($reservation->status !== 'active') {
                throw new InvalidReservationException();
            }

            // Lock inventory
            $inventory = Inventory::where('product_id', $reservation->product_id)
                ->where('warehouse_id', $reservation->warehouse_id)
                ->lockForUpdate()
                ->firstOrFail();

            // Update status and log history
            $oldStatus = $reservation->status;
            $reservation->update(['status' => 'released']);

            ReservationHistory::create([
                'reservation_id' => $reservation->id,
                'old_status' => $oldStatus,
                'new_status' => 'released',
            ]);

            // Free stock
            $inventory->decrement('reserved_quantity', $reservation->quantity);

            // Log movement
            InventoryMovement::create([
                'inventory_id' => $inventory->id,
                'movement_type' => 'release',
                'quantity' => $reservation->quantity,
                'reference_type' => Reservation::class,
                'reference_id' => $reservation->id,
            ]);
            \Illuminate\Support\Facades\Cache::forget('dashboard.data');
        });
    }
}
