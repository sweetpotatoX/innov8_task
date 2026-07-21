<?php

namespace App\Actions;

use App\Exceptions\InvalidReservationException;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Reservation;
use App\Models\ReservationHistory;
use Illuminate\Support\Facades\DB;

/**
 * Expires a reservation, freeing the reserved stock.
 * Similar to ReleaseReservationAction, but records an 'expire' movement
 * and an 'expired' status.
 */
class ExpireReservationAction
{
    /**
     * Execute the expiration.
     *
     * @param int $reservationId The reservation to expire.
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
            $reservation->update(['status' => 'expired']);

            ReservationHistory::create([
                'reservation_id' => $reservation->id,
                'old_status' => $oldStatus,
                'new_status' => 'expired',
            ]);

            // Free stock
            $inventory->decrement('reserved_quantity', $reservation->quantity);

            // Log movement
            InventoryMovement::create([
                'inventory_id' => $inventory->id,
                'movement_type' => 'expire',
                'quantity' => $reservation->quantity,
                'reference_type' => Reservation::class,
                'reference_id' => $reservation->id,
            ]);
        });
    }
}
