<?php

use App\Actions\ConfirmShipmentAction;
use App\Actions\ExpireReservationAction;
use App\Actions\PartialShipmentAction;
use App\Actions\ReleaseReservationAction;
use App\Actions\ReserveInventoryAction;
use App\Actions\TransferInventoryAction;
use App\Contracts\InventoryServiceInterface;
use App\Models\Reservation;
use App\Services\InventoryService;
use Mockery\MockInterface;
use Tests\TestCase;

uses(TestCase::class);

/**
 * Builds an InventoryService whose actions are all mocks, keyed by action class name.
 *
 * @return array{service: InventoryService, mocks: array<class-string, MockInterface>}
 */
function makeInventoryServiceWithMockedActions(): array
{
    $mocks = [];
    foreach ([
        ReserveInventoryAction::class,
        ReleaseReservationAction::class,
        ConfirmShipmentAction::class,
        PartialShipmentAction::class,
        TransferInventoryAction::class,
        ExpireReservationAction::class,
    ] as $action) {
        $mocks[$action] = Mockery::mock($action);
    }

    $service = new InventoryService(
        $mocks[ReserveInventoryAction::class],
        $mocks[ReleaseReservationAction::class],
        $mocks[ConfirmShipmentAction::class],
        $mocks[PartialShipmentAction::class],
        $mocks[TransferInventoryAction::class],
        $mocks[ExpireReservationAction::class],
    );

    return compact('service', 'mocks');
}

it('is resolved from the container for the inventory service contract', function () {
    expect(app(InventoryServiceInterface::class))->toBeInstanceOf(InventoryService::class);
});

it('delegates reserveInventory to the reserve action and returns its reservation', function () {
    ['service' => $service, 'mocks' => $mocks] = makeInventoryServiceWithMockedActions();
    $reservation = new Reservation(['quantity' => 5]);

    $mocks[ReserveInventoryAction::class]
        ->shouldReceive('execute')
        ->once()
        ->with(1, 2, 5, 3)
        ->andReturn($reservation);

    expect($service->reserveInventory(1, 2, 5, 3))->toBe($reservation);
});

it('delegates releaseReservation to the release action', function () {
    ['service' => $service, 'mocks' => $mocks] = makeInventoryServiceWithMockedActions();

    $mocks[ReleaseReservationAction::class]->shouldReceive('execute')->once()->with(7);

    $service->releaseReservation(7);
});

it('delegates confirmShipment to the confirm action', function () {
    ['service' => $service, 'mocks' => $mocks] = makeInventoryServiceWithMockedActions();

    $mocks[ConfirmShipmentAction::class]->shouldReceive('execute')->once()->with(11);

    $service->confirmShipment(11);
});

it('delegates partialShipment to the partial shipment action', function () {
    ['service' => $service, 'mocks' => $mocks] = makeInventoryServiceWithMockedActions();

    $mocks[PartialShipmentAction::class]->shouldReceive('execute')->once()->with(4, 2);

    $service->partialShipment(4, 2);
});

it('delegates transferInventory to the transfer action', function () {
    ['service' => $service, 'mocks' => $mocks] = makeInventoryServiceWithMockedActions();

    $mocks[TransferInventoryAction::class]->shouldReceive('execute')->once()->with(1, 2, 3, 40);

    $service->transferInventory(1, 2, 3, 40);
});

it('delegates expireReservation to the expire action', function () {
    ['service' => $service, 'mocks' => $mocks] = makeInventoryServiceWithMockedActions();

    $mocks[ExpireReservationAction::class]->shouldReceive('execute')->once()->with(9);

    $service->expireReservation(9);
});
