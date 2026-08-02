<?php

namespace App\Actions;

use App\Exceptions\InsufficientInventoryException;
use App\Exceptions\InvalidReservationException;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Reservation;
use App\Models\ReservationHistory;
use App\Models\Shipment;
use App\Support\DashboardCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Partially ships a reservation — ships only a portion of the reserved quantity.
 *
 * Flow:
 * 1. Begin transaction.
 * 2. Find the reservation and validate it is 'active'.
 * 3. Validate quantityToShip > 0 and <= reservation quantity.
 * 4. Lock the inventory row (lockForUpdate).
 * 5. Decrement inventory.total_quantity by quantityToShip.
 * 6. Decrement inventory.reserved_quantity by quantityToShip.
 * 7. Reduce reservation.quantity by quantityToShip.
 * 8. If reservation.quantity reaches 0, mark as 'fulfilled'.
 * 9. Log an InventoryMovement of type 'ship' for quantityToShip.
 * 10. Commit transaction.
 *
 * If the reservation is not active, throws InvalidReservationException.
 * If quantityToShip exceeds reservation quantity, throws InsufficientInventoryException.
 */
class PartialShipmentAction
{
    /**
     * Execute the partial shipment.
     *
     * @param int $reservationId  The reservation to partially ship.
     * @param int $quantityToShip The quantity to ship (must be > 0 and <= reservation quantity).
     * @return void
     *
     * @throws InvalidReservationException
     * @throws InsufficientInventoryException
     */
    public function execute(int $reservationId, int $quantityToShip): void
    {
        if ($quantityToShip <= 0) {
            throw new \InvalidArgumentException('Quantity to ship must be greater than 0.');
        }

        DB::transaction(function () use ($reservationId, $quantityToShip) {
            $reservation = Reservation::findOrFail($reservationId);

            if ($reservation->status !== 'active') {
                throw new InvalidReservationException();
            }

            if ($quantityToShip > $reservation->quantity) {
                throw new InsufficientInventoryException('Cannot ship more than the reserved quantity.');
            }

            // Lock inventory
            $inventory = Inventory::forProductWarehouse($reservation->product_id, $reservation->warehouse_id)
                ->lockForUpdate()
                ->firstOrFail();

            // Update inventory
            $inventory->decrement('total_quantity', $quantityToShip);
            $inventory->decrement('reserved_quantity', $quantityToShip);

            // Update reservation
            $newQuantity = $reservation->quantity - $quantityToShip;
            $oldStatus = $reservation->status;
            
            if ($newQuantity === 0) {
                $reservation->update([
                    'quantity' => 0,
                    'status' => 'fulfilled'
                ]);

                ReservationHistory::record($reservation, $oldStatus, 'fulfilled');
            } else {
                $reservation->update(['quantity' => $newQuantity]);
            }

            // Log movement
            InventoryMovement::log($inventory, 'ship', $quantityToShip, $reservation);

            // Create a Shipment record so it appears on the dashboard tracker
            Shipment::create([
                'order_id' => $reservation->order_id,
                'tracking_number' => 'PARTIAL-' . strtoupper(Str::random(8)),
                'carrier' => 'MockCarrier (Partial)',
                'status' => 'shipped',
                'shipped_at' => now(),
            ]);

            DashboardCache::flush();
        });
    }
}
