<?php

namespace App\Services;

use App\Actions\ConfirmShipmentAction;
use App\Actions\ExpireReservationAction;
use App\Actions\PartialShipmentAction;
use App\Actions\ReleaseReservationAction;
use App\Actions\ReserveInventoryAction;
use App\Actions\TransferInventoryAction;
use App\Contracts\InventoryServiceInterface;
use App\Models\Reservation;

/**
 * Orchestrating service that implements InventoryServiceInterface.
 *
 * This class delegates each operation to the corresponding Action class,
 * keeping each operation's logic isolated in its own file (SRP).
 *
 * Controllers, commands, and jobs should type-hint InventoryServiceInterface
 * in their constructors — Laravel's service container will resolve this
 * concrete implementation automatically via the binding in AppServiceProvider.
 */
class InventoryService implements InventoryServiceInterface
{
    public function __construct(
        private ReserveInventoryAction $reserveAction,
        private ReleaseReservationAction $releaseAction,
        private ConfirmShipmentAction $confirmAction,
        private PartialShipmentAction $partialAction,
        private TransferInventoryAction $transferAction,
        private ExpireReservationAction $expireAction,
    ) {}

    /**
     * {@inheritDoc}
     */
    public function reserveInventory(int $productId, int $warehouseId, int $quantity, int $orderId): Reservation
    {
        return $this->reserveAction->execute($productId, $warehouseId, $quantity, $orderId);
    }

    /**
     * {@inheritDoc}
     */
    public function releaseReservation(int $reservationId): void
    {
        $this->releaseAction->execute($reservationId);
    }

    /**
     * {@inheritDoc}
     */
    public function confirmShipment(int $shipmentId): void
    {
        $this->confirmAction->execute($shipmentId);
    }

    /**
     * {@inheritDoc}
     */
    public function partialShipment(int $reservationId, int $quantityToShip): void
    {
        $this->partialAction->execute($reservationId, $quantityToShip);
    }

    /**
     * {@inheritDoc}
     */
    public function transferInventory(int $productId, int $fromWarehouseId, int $toWarehouseId, int $quantity): void
    {
        $this->transferAction->execute($productId, $fromWarehouseId, $toWarehouseId, $quantity);
    }

    /**
     * {@inheritDoc}
     */
    public function expireReservation(int $reservationId): void
    {
        $this->expireAction->execute($reservationId);
    }
}
