<?php

use App\Actions\ExpireReservationAction;
use App\Console\Commands\ExpireReservationsCommand;
use App\Exceptions\InvalidReservationException;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\ReservationHistory;
use App\Models\Warehouse;
use Illuminate\Support\Carbon;

// ──────────────────────────────────────────────
//  2.8.7 — RESERVATION EXPIRATION
// ──────────────────────────────────────────────

function makeExpiredReservation(string $expiresAt): array
{
    $product   = Product::factory()->create();
    $warehouse = Warehouse::factory()->create();
    $inventory = Inventory::factory()->create([
        'product_id'        => $product->id,
        'warehouse_id'      => $warehouse->id,
        'total_quantity'    => 100,
        'reserved_quantity' => 30,
    ]);
    $order       = Order::factory()->create();
    $reservation = Reservation::factory()->create([
        'product_id'   => $product->id,
        'warehouse_id' => $warehouse->id,
        'order_id'     => $order->id,
        'quantity'     => 30,
        'status'       => 'active',
        'expires_at'   => $expiresAt,
    ]);

    return compact('inventory', 'reservation');
}

it('expires an active reservation and frees reserved stock', function () {
    ['inventory' => $inventory, 'reservation' => $reservation]
        = makeExpiredReservation(expiresAt: now()->subMinutes(5)); // already expired

    app(ExpireReservationAction::class)->execute($reservation->id);

    $inventory->refresh();
    $reservation->refresh();

    expect($reservation->status)->toBe('expired')
        ->and($inventory->reserved_quantity)->toBe(0);
});

it('logs an inventory movement of type expire', function () {
    ['reservation' => $reservation] = makeExpiredReservation(expiresAt: now()->subMinutes(5));

    app(ExpireReservationAction::class)->execute($reservation->id);

    $movement = InventoryMovement::where('reference_id', $reservation->id)
        ->where('movement_type', 'expire')
        ->first();

    expect($movement)->not->toBeNull()
        ->and($movement->quantity)->toBe(30);
});

it('creates a reservation history entry on expiration', function () {
    ['reservation' => $reservation] = makeExpiredReservation(expiresAt: now()->subMinutes(5));

    app(ExpireReservationAction::class)->execute($reservation->id);

    $history = ReservationHistory::where('reservation_id', $reservation->id)->first();

    expect($history)->not->toBeNull()
        ->and($history->old_status)->toBe('active')
        ->and($history->new_status)->toBe('expired');
});

it('throws InvalidReservationException when expiring a non-active reservation', function () {
    $product   = Product::factory()->create();
    $warehouse = Warehouse::factory()->create();
    Inventory::factory()->create([
        'product_id'        => $product->id,
        'warehouse_id'      => $warehouse->id,
        'total_quantity'    => 100,
        'reserved_quantity' => 0,
    ]);
    $reservation = Reservation::factory()->create([
        'product_id'   => $product->id,
        'warehouse_id' => $warehouse->id,
        'order_id'     => Order::factory()->create()->id,
        'quantity'     => 10,
        'status'       => 'released', // already released
        'expires_at'   => now()->subHour(),
    ]);

    app(ExpireReservationAction::class)->execute($reservation->id);
})->throws(InvalidReservationException::class);

// ──────────────────────────────────────────────
//  2.8.7b — EXPIRE COMMAND INTEGRATION
// ──────────────────────────────────────────────

it('artisan command expires only reservations past their expires_at', function () {
    // Past — should be expired by the command
    ['inventory' => $expiredInventory, 'reservation' => $expiredReservation]
        = makeExpiredReservation(expiresAt: Carbon::now()->subMinutes(30));

    // Future — should NOT be touched
    $product2   = Product::factory()->create();
    $warehouse2 = Warehouse::factory()->create();
    $futureInventory = Inventory::factory()->create([
        'product_id'        => $product2->id,
        'warehouse_id'      => $warehouse2->id,
        'total_quantity'    => 100,
        'reserved_quantity' => 20,
    ]);
    $futureReservation = Reservation::factory()->create([
        'product_id'   => $product2->id,
        'warehouse_id' => $warehouse2->id,
        'order_id'     => Order::factory()->create()->id,
        'quantity'     => 20,
        'status'       => 'active',
        'expires_at'   => Carbon::now()->addHour(), // still valid
    ]);

    $this->artisan('inventory:expire-reservations')->assertSuccessful();

    $expiredReservation->refresh();
    $futureReservation->refresh();
    $expiredInventory->refresh();
    $futureInventory->refresh();

    // Past reservation was expired
    expect($expiredReservation->status)->toBe('expired');
    expect($expiredInventory->reserved_quantity)->toBe(0);

    // Future reservation was left untouched
    expect($futureReservation->status)->toBe('active');
    expect($futureInventory->reserved_quantity)->toBe(20);
});

it('artisan command outputs a success message', function () {
    makeExpiredReservation(expiresAt: now()->subHour());

    $this->artisan('inventory:expire-reservations')
        ->expectsOutputToContain('Successfully expired')
        ->assertSuccessful();
});

it('artisan command outputs message when no reservations to expire', function () {
    $this->artisan('inventory:expire-reservations')
        ->expectsOutputToContain('No expired reservations found.')
        ->assertSuccessful();
});
