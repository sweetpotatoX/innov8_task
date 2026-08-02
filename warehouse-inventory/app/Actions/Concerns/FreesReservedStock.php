<?php

namespace App\Actions\Concerns;

use App\Exceptions\InvalidReservationException;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Reservation;
use App\Models\ReservationHistory;
use App\Support\DashboardCache;
use Illuminate\Support\Facades\DB;

/**
 * Shared logic for actions that terminate an active reservation and return its
 * reserved stock to the pool (release and expire follow the identical flow,
 * differing only in the resulting status and movement type).
 */
trait FreesReservedStock
{
    /**
     * Transition an active reservation to a terminal status and free its reserved stock.
     *
     * @throws InvalidReservationException
     */
    protected function freeReservedStock(int $reservationId, string $newStatus, string $movementType): void
    {
        DB::transaction(function () use ($reservationId, $newStatus, $movementType) {
            $reservation = Reservation::findOrFail($reservationId);

            if ($reservation->status !== 'active') {
                throw new InvalidReservationException();
            }

            $inventory = Inventory::forProductWarehouse($reservation->product_id, $reservation->warehouse_id)
                ->lockForUpdate()
                ->firstOrFail();

            $oldStatus = $reservation->status;
            $reservation->update(['status' => $newStatus]);

            ReservationHistory::record($reservation, $oldStatus, $newStatus);

            $inventory->decrement('reserved_quantity', $reservation->quantity);

            InventoryMovement::log($inventory, $movementType, $reservation->quantity, $reservation);

            DashboardCache::flush();
        });
    }
}
