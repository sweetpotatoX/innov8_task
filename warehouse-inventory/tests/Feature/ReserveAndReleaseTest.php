<?php

use App\Actions\ReserveInventoryAction;
use App\Actions\ReleaseReservationAction;
use App\Exceptions\InsufficientInventoryException;
use App\Exceptions\InvalidReservationException;
use App\Exceptions\InventoryNotFoundException;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\ReservationHistory;
use App\Models\Warehouse;

// ──────────────────────────────────────────────
//  HELPERS
// ──────────────────────────────────────────────

/**
 * Creates a clean inventory record with predictable quantities.
 * Returns an array with ['inventory', 'order'] so tests stay concise.
 */
function makeInventory(int $total = 100, int $reserved = 0): array
{
    $product   = Product::factory()->create();
    $warehouse = Warehouse::factory()->create();
    $inventory = Inventory::factory()->create([
        'product_id'         => $product->id,
        'warehouse_id'       => $warehouse->id,
        'total_quantity'     => $total,
        'reserved_quantity'  => $reserved,
    ]);
    $order = Order::factory()->create();

    return compact('inventory', 'order', 'product', 'warehouse');
}

// ──────────────────────────────────────────────
//  2.8.1 — RESERVE WITH SUFFICIENT STOCK
// ──────────────────────────────────────────────

it('creates a reservation when sufficient stock is available', function () {
    ['inventory' => $inventory, 'order' => $order] = makeInventory(total: 100, reserved: 0);

    $reservation = app(ReserveInventoryAction::class)
        ->execute($inventory->product_id, $inventory->warehouse_id, 30, $order->id);

    // Reservation record is created correctly
    expect($reservation)->toBeInstanceOf(Reservation::class)
        ->and($reservation->quantity)->toBe(30)
        ->and($reservation->status)->toBe('active')
        ->and($reservation->expires_at)->not->toBeNull();

    // reserved_quantity incremented on inventory
    $inventory->refresh();
    expect($inventory->reserved_quantity)->toBe(30);
});

it('logs an inventory movement of type reserve', function () {
    ['inventory' => $inventory, 'order' => $order] = makeInventory(total: 100, reserved: 0);

    $reservation = app(ReserveInventoryAction::class)
        ->execute($inventory->product_id, $inventory->warehouse_id, 20, $order->id);

    $movement = InventoryMovement::where('reference_id', $reservation->id)
        ->where('reference_type', Reservation::class)
        ->first();

    expect($movement)->not->toBeNull()
        ->and($movement->movement_type)->toBe('reserve')
        ->and($movement->quantity)->toBe(20)
        ->and($movement->inventory_id)->toBe($inventory->id);
});

it('sets expires_at to approximately one hour from now', function () {
    ['inventory' => $inventory, 'order' => $order] = makeInventory();

    $reservation = app(ReserveInventoryAction::class)
        ->execute($inventory->product_id, $inventory->warehouse_id, 5, $order->id);

    expect($reservation->expires_at->diffInMinutes(now()))->toBeLessThanOrEqual(61);
    expect($reservation->expires_at->isFuture())->toBeTrue();
});

// ──────────────────────────────────────────────
//  2.8.2 — RESERVE WITH INSUFFICIENT STOCK
// ──────────────────────────────────────────────

it('throws InsufficientInventoryException when available stock is too low', function () {
    // total=50, reserved=40 → available=10
    ['inventory' => $inventory, 'order' => $order] = makeInventory(total: 50, reserved: 40);

    app(ReserveInventoryAction::class)
        ->execute($inventory->product_id, $inventory->warehouse_id, 20, $order->id);
})->throws(InsufficientInventoryException::class);

it('does not modify the inventory when reservation fails due to insufficient stock', function () {
    ['inventory' => $inventory, 'order' => $order] = makeInventory(total: 50, reserved: 45);

    try {
        app(ReserveInventoryAction::class)
            ->execute($inventory->product_id, $inventory->warehouse_id, 10, $order->id);
    } catch (InsufficientInventoryException) {
        // expected
    }

    $inventory->refresh();
    // Nothing changed
    expect($inventory->reserved_quantity)->toBe(45);
    expect(Reservation::count())->toBe(0);
});

it('throws InsufficientInventoryException when requesting exactly 0 available', function () {
    // total=30, reserved=30 → available=0
    ['inventory' => $inventory, 'order' => $order] = makeInventory(total: 30, reserved: 30);

    app(ReserveInventoryAction::class)
        ->execute($inventory->product_id, $inventory->warehouse_id, 1, $order->id);
})->throws(InsufficientInventoryException::class);

it('throws InventoryNotFoundException for unknown product+warehouse combination', function () {
    $order = Order::factory()->create();

    app(ReserveInventoryAction::class)
        ->execute(productId: 99999, warehouseId: 99999, quantity: 1, orderId: $order->id);
})->throws(InventoryNotFoundException::class);

// ──────────────────────────────────────────────
//  2.8.3 — RELEASE RESERVATION
// ──────────────────────────────────────────────

it('releases an active reservation and frees reserved stock', function () {
    ['inventory' => $inventory, 'order' => $order] = makeInventory(total: 100, reserved: 30);

    $reservation = Reservation::factory()->create([
        'product_id'   => $inventory->product_id,
        'warehouse_id' => $inventory->warehouse_id,
        'order_id'     => $order->id,
        'quantity'     => 30,
        'status'       => 'active',
    ]);

    app(ReleaseReservationAction::class)->execute($reservation->id);

    $inventory->refresh();
    $reservation->refresh();

    expect($inventory->reserved_quantity)->toBe(0);
    expect($reservation->status)->toBe('released');
});

it('logs an inventory movement of type release', function () {
    ['inventory' => $inventory, 'order' => $order] = makeInventory(total: 100, reserved: 25);

    $reservation = Reservation::factory()->create([
        'product_id'   => $inventory->product_id,
        'warehouse_id' => $inventory->warehouse_id,
        'order_id'     => $order->id,
        'quantity'     => 25,
        'status'       => 'active',
    ]);

    app(ReleaseReservationAction::class)->execute($reservation->id);

    $movement = InventoryMovement::where('reference_id', $reservation->id)
        ->where('movement_type', 'release')
        ->first();

    expect($movement)->not->toBeNull()
        ->and($movement->quantity)->toBe(25);
});

it('creates a reservation history record on release', function () {
    ['inventory' => $inventory, 'order' => $order] = makeInventory(total: 100, reserved: 10);

    $reservation = Reservation::factory()->create([
        'product_id'   => $inventory->product_id,
        'warehouse_id' => $inventory->warehouse_id,
        'order_id'     => $order->id,
        'quantity'     => 10,
        'status'       => 'active',
    ]);

    app(ReleaseReservationAction::class)->execute($reservation->id);

    $history = ReservationHistory::where('reservation_id', $reservation->id)->first();

    expect($history)->not->toBeNull()
        ->and($history->old_status)->toBe('active')
        ->and($history->new_status)->toBe('released');
});

it('throws InvalidReservationException when releasing a non-active reservation', function () {
    ['inventory' => $inventory, 'order' => $order] = makeInventory();

    $reservation = Reservation::factory()->create([
        'product_id'   => $inventory->product_id,
        'warehouse_id' => $inventory->warehouse_id,
        'order_id'     => $order->id,
        'quantity'     => 10,
        'status'       => 'released', // already released
    ]);

    app(ReleaseReservationAction::class)->execute($reservation->id);
})->throws(InvalidReservationException::class);

it('does not decrement inventory when releasing a non-active reservation', function () {
    ['inventory' => $inventory, 'order' => $order] = makeInventory(total: 100, reserved: 20);

    $reservation = Reservation::factory()->create([
        'product_id'   => $inventory->product_id,
        'warehouse_id' => $inventory->warehouse_id,
        'order_id'     => $order->id,
        'quantity'     => 20,
        'status'       => 'fulfilled',
    ]);

    try {
        app(ReleaseReservationAction::class)->execute($reservation->id);
    } catch (InvalidReservationException) {
        // expected
    }

    $inventory->refresh();
    expect($inventory->reserved_quantity)->toBe(20); // unchanged
});
