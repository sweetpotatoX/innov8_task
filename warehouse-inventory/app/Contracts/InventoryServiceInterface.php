<?php

namespace App\Contracts;

use App\Exceptions\InsufficientInventoryException;
use App\Exceptions\InvalidReservationException;
use App\Exceptions\InvalidShipmentException;
use App\Exceptions\InventoryNotFoundException;
use App\Models\Reservation;

/**
 * Defines the public API for all inventory operations.
 *
 * This interface is the single entry point for controllers, commands,
 * and jobs to interact with inventory. It is bound to a concrete
 * implementation (InventoryService) via the service container.
 *
 * All mutating operations use database transactions and pessimistic
 * locking (lockForUpdate) to guarantee correctness under concurrency.
 */
interface InventoryServiceInterface
{
    /**
     * Reserve inventory for an order.
     *
     * Locks the inventory row, checks available stock (total - reserved),
     * creates a Reservation record, increments reserved_quantity, and
     * logs an InventoryMovement.
     *
     * @param int $productId   The product to reserve.
     * @param int $warehouseId The warehouse to reserve from.
     * @param int $quantity    The quantity to reserve (must be > 0).
     * @param int $orderId     The order this reservation belongs to.
     * @return Reservation     The newly created reservation.
     *
     * @throws InventoryNotFoundException      When no inventory record exists for this product+warehouse.
     * @throws InsufficientInventoryException  When available stock < requested quantity.
     */
    public function reserveInventory(int $productId, int $warehouseId, int $quantity, int $orderId): Reservation;

    /**
     * Release an active reservation, freeing the reserved stock.
     *
     * Marks the reservation as 'released', decrements reserved_quantity
     * on the inventory record, and logs an InventoryMovement.
     *
     * @param int $reservationId The reservation to release.
     * @return void
     *
     * @throws InvalidReservationException When the reservation is not in 'active' status.
     */
    public function releaseReservation(int $reservationId): void;

    /**
     * Confirm a full shipment — ships all active reservations on the order.
     *
     * For each active reservation on the shipment's order:
     * - Decrements both total_quantity and reserved_quantity.
     * - Marks the reservation as 'fulfilled'.
     * - Logs an InventoryMovement.
     * Then marks the shipment as 'shipped' with a shipped_at timestamp.
     *
     * @param int $shipmentId The shipment to confirm.
     * @return void
     *
     * @throws InvalidShipmentException When the shipment is not in 'pending' status.
     */
    public function confirmShipment(int $shipmentId): void;

    /**
     * Partially ship a reservation — ship only a portion of the reserved quantity.
     *
     * Decrements total_quantity and reserved_quantity by the shipped amount.
     * Reduces the reservation's quantity by the shipped amount.
     * If the reservation's remaining quantity reaches 0, marks it as 'fulfilled'.
     * Logs an InventoryMovement for the shipped portion.
     *
     * @param int $reservationId  The reservation to partially ship.
     * @param int $quantityToShip The quantity to ship (must be > 0 and <= reservation quantity).
     * @return void
     *
     * @throws InvalidReservationException     When the reservation is not in 'active' status.
     * @throws InsufficientInventoryException  When quantityToShip exceeds the reservation's quantity.
     */
    public function partialShipment(int $reservationId, int $quantityToShip): void;

    /**
     * Transfer stock from one warehouse to another.
     *
     * Locks both source and destination inventory rows (in consistent order
     * to prevent deadlocks), decrements the source's total_quantity, increments
     * the destination's total_quantity (creating the record if needed), and
     * logs two InventoryMovements (outbound transfer + inbound transfer).
     *
     * @param int $productId       The product to transfer.
     * @param int $fromWarehouseId The source warehouse.
     * @param int $toWarehouseId   The destination warehouse.
     * @param int $quantity        The quantity to transfer (must be > 0).
     * @return void
     *
     * @throws InventoryNotFoundException      When source inventory record doesn't exist.
     * @throws InsufficientInventoryException  When source available stock < quantity.
     */
    public function transferInventory(int $productId, int $fromWarehouseId, int $toWarehouseId, int $quantity): void;

    /**
     * Expire a reservation that has timed out.
     *
     * Marks the reservation as 'expired', decrements reserved_quantity
     * on the inventory record, and logs an InventoryMovement.
     *
     * @param int $reservationId The reservation to expire.
     * @return void
     *
     * @throws InvalidReservationException When the reservation is not in 'active' status.
     */
    public function expireReservation(int $reservationId): void;
}
