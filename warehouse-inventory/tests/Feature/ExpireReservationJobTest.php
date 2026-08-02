<?php

use App\Contracts\InventoryServiceInterface;
use App\Jobs\ExpireReservationJob;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\Warehouse;
use Illuminate\Support\Facades\Log;

/**
 * Creates an active reservation backed by matching inventory.
 *
 * @return array{reservation: Reservation, inventory: Inventory}
 */
function makeExpirableReservation(int $quantity = 20, ?DateTimeInterface $expiresAt = null): array
{
    $product = Product::factory()->create();
    $warehouse = Warehouse::factory()->create();
    $inventory = Inventory::factory()->create([
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
        'total_quantity' => 100,
        'reserved_quantity' => $quantity,
    ]);
    $reservation = Reservation::factory()->create([
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => $quantity,
        'status' => 'active',
        'expires_at' => $expiresAt ?? now()->subMinute(),
    ]);

    return compact('reservation', 'inventory');
}

it('expires an active reservation whose expiry has passed', function () {
    ['reservation' => $reservation, 'inventory' => $inventory] = makeExpirableReservation();

    (new ExpireReservationJob($reservation->id))->handle(app(InventoryServiceInterface::class));

    expect($reservation->fresh()->status)->toBe('expired')
        ->and($inventory->fresh()->reserved_quantity)->toBe(0);
});

it('does nothing when the reservation no longer exists', function () {
    $service = Mockery::mock(InventoryServiceInterface::class);
    $service->shouldNotReceive('expireReservation');

    (new ExpireReservationJob(99999))->handle($service);
});

it('does nothing when the reservation is not active', function () {
    $reservation = Reservation::factory()->released()->create();

    $service = Mockery::mock(InventoryServiceInterface::class);
    $service->shouldNotReceive('expireReservation');

    (new ExpireReservationJob($reservation->id))->handle($service);

    expect($reservation->fresh()->status)->toBe('released');
});

it('leaves a reservation untouched while its expiry is still in the future', function () {
    ['reservation' => $reservation, 'inventory' => $inventory]
        = makeExpirableReservation(expiresAt: now()->addHour());

    (new ExpireReservationJob($reservation->id))->handle(app(InventoryServiceInterface::class));

    expect($reservation->fresh()->status)->toBe('active')
        ->and($inventory->fresh()->reserved_quantity)->toBe(20);
});

it('logs a warning instead of failing when expiration throws', function () {
    ['reservation' => $reservation] = makeExpirableReservation();

    $service = Mockery::mock(InventoryServiceInterface::class);
    $service->shouldReceive('expireReservation')
        ->once()
        ->andThrow(new RuntimeException('inventory locked'));

    Log::shouldReceive('warning')
        ->once()
        ->withArgs(fn (string $message) => str_contains($message, 'inventory locked'));

    (new ExpireReservationJob($reservation->id))->handle($service);
});

it('retries three times with a five second backoff', function () {
    $job = new ExpireReservationJob(1);

    expect($job->tries)->toBe(3)
        ->and($job->backoff)->toBe(5);
});
