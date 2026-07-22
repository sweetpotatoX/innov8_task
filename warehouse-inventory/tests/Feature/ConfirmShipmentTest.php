<?php

use App\Actions\ConfirmShipmentAction;
use App\Exceptions\InvalidShipmentException;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\ReservationHistory;
use App\Models\Shipment;
use App\Models\Warehouse;

// ──────────────────────────────────────────────
//  HELPERS
// ──────────────────────────────────────────────

/**
 * Creates a full shipment scenario with one order, one reservation, and one pending shipment.
 */
function makeShipmentScenario(int $total = 100, int $reserved = 40, int $reservedQty = 40): array
{
    $product   = Product::factory()->create();
    $warehouse = Warehouse::factory()->create();
    $inventory = Inventory::factory()->create([
        'product_id'        => $product->id,
        'warehouse_id'      => $warehouse->id,
        'total_quantity'    => $total,
        'reserved_quantity' => $reserved,
    ]);
    $order = Order::factory()->create(['status' => 'confirmed']);
    $reservation = Reservation::factory()->create([
        'product_id'   => $product->id,
        'warehouse_id' => $warehouse->id,
        'order_id'     => $order->id,
        'quantity'     => $reservedQty,
        'status'       => 'active',
    ]);
    $shipment = Shipment::factory()->create([
        'order_id' => $order->id,
        'status'   => 'pending',
    ]);

    return compact('inventory', 'order', 'reservation', 'shipment');
}

// ──────────────────────────────────────────────
//  2.8.4 — CONFIRM SHIPMENT
// ──────────────────────────────────────────────

it('marks shipment as shipped and fulfills all active reservations', function () {
    ['inventory' => $inventory, 'shipment' => $shipment, 'reservation' => $reservation]
        = makeShipmentScenario(total: 100, reserved: 40, reservedQty: 40);

    app(ConfirmShipmentAction::class)->execute($shipment->id);

    $inventory->refresh();
    $shipment->refresh();
    $reservation->refresh();

    expect($shipment->status)->toBe('shipped')
        ->and($shipment->shipped_at)->not->toBeNull()
        ->and($reservation->status)->toBe('fulfilled')
        ->and($inventory->total_quantity)->toBe(60)    // 100 - 40
        ->and($inventory->reserved_quantity)->toBe(0); // 40 - 40
});

it('decrements total_quantity and reserved_quantity by the reservation quantity on shipment', function () {
    ['inventory' => $inventory, 'shipment' => $shipment]
        = makeShipmentScenario(total: 200, reserved: 50, reservedQty: 50);

    app(ConfirmShipmentAction::class)->execute($shipment->id);

    $inventory->refresh();
    expect($inventory->total_quantity)->toBe(150);
    expect($inventory->reserved_quantity)->toBe(0);
});

it('logs an inventory movement of type ship for each fulfilled reservation', function () {
    ['shipment' => $shipment, 'reservation' => $reservation]
        = makeShipmentScenario(total: 100, reserved: 20, reservedQty: 20);

    app(ConfirmShipmentAction::class)->execute($shipment->id);

    $movement = InventoryMovement::where('reference_id', $reservation->id)
        ->where('movement_type', 'ship')
        ->first();

    expect($movement)->not->toBeNull()
        ->and($movement->quantity)->toBe(20);
});

it('creates a reservation history record when reservation is fulfilled', function () {
    ['shipment' => $shipment, 'reservation' => $reservation]
        = makeShipmentScenario(total: 100, reserved: 15, reservedQty: 15);

    app(ConfirmShipmentAction::class)->execute($shipment->id);

    $history = ReservationHistory::where('reservation_id', $reservation->id)->first();

    expect($history)->not->toBeNull()
        ->and($history->old_status)->toBe('active')
        ->and($history->new_status)->toBe('fulfilled');
});

it('throws InvalidShipmentException when confirming a non-pending shipment', function () {
    ['order' => $order] = makeShipmentScenario();
    $shipment = Shipment::factory()->create([
        'order_id' => $order->id,
        'status'   => 'shipped', // already shipped
    ]);

    app(ConfirmShipmentAction::class)->execute($shipment->id);
})->throws(InvalidShipmentException::class);

it('does not change inventory when confirming an already-shipped shipment', function () {
    ['inventory' => $inventory, 'order' => $order]
        = makeShipmentScenario(total: 100, reserved: 30, reservedQty: 30);

    $alreadyShipped = Shipment::factory()->create([
        'order_id' => $order->id,
        'status'   => 'shipped',
    ]);

    try {
        app(ConfirmShipmentAction::class)->execute($alreadyShipped->id);
    } catch (InvalidShipmentException) {
        // expected
    }

    $inventory->refresh();
    // totals must be unchanged since we never entered the logic
    expect($inventory->total_quantity)->toBe(100);
    expect($inventory->reserved_quantity)->toBe(30);
});

it('handles a shipment with no active reservations gracefully', function () {
    $order    = Order::factory()->create();
    $shipment = Shipment::factory()->create(['order_id' => $order->id, 'status' => 'pending']);

    // No reservations created for this order
    app(ConfirmShipmentAction::class)->execute($shipment->id);

    $shipment->refresh();
    expect($shipment->status)->toBe('shipped');
});
