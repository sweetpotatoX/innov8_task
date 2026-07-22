<?php

use App\Actions\PartialShipmentAction;
use App\Actions\TransferInventoryAction;
use App\Exceptions\InsufficientInventoryException;
use App\Exceptions\InvalidReservationException;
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

function makeActiveReservation(int $total = 100, int $reserved = 50, int $reservedQty = 50): array
{
    $product   = Product::factory()->create();
    $warehouse = Warehouse::factory()->create();
    $inventory = Inventory::factory()->create([
        'product_id'        => $product->id,
        'warehouse_id'      => $warehouse->id,
        'total_quantity'    => $total,
        'reserved_quantity' => $reserved,
    ]);
    $order = Order::factory()->create();
    $reservation = Reservation::factory()->create([
        'product_id'   => $product->id,
        'warehouse_id' => $warehouse->id,
        'order_id'     => $order->id,
        'quantity'     => $reservedQty,
        'status'       => 'active',
    ]);

    return compact('inventory', 'reservation', 'product', 'warehouse');
}

// ──────────────────────────────────────────────
//  2.8.5 — PARTIAL SHIPMENT
// ──────────────────────────────────────────────

it('reduces inventory and reservation quantity when partially shipping', function () {
    ['inventory' => $inventory, 'reservation' => $reservation]
        = makeActiveReservation(total: 100, reserved: 50, reservedQty: 50);

    app(PartialShipmentAction::class)->execute($reservation->id, 20);

    $inventory->refresh();
    $reservation->refresh();

    expect($inventory->total_quantity)->toBe(80)     // 100 - 20
        ->and($inventory->reserved_quantity)->toBe(30)  // 50 - 20
        ->and($reservation->quantity)->toBe(30)          // 50 - 20
        ->and($reservation->status)->toBe('active');     // still active, remainder left
});

it('marks reservation as fulfilled when entire remaining quantity is shipped partially', function () {
    ['inventory' => $inventory, 'reservation' => $reservation]
        = makeActiveReservation(total: 100, reserved: 50, reservedQty: 50);

    // Ship all 50 via partial shipment
    app(PartialShipmentAction::class)->execute($reservation->id, 50);

    $reservation->refresh();
    expect($reservation->status)->toBe('fulfilled')
        ->and($reservation->quantity)->toBe(0);
});

it('creates a reservation history record when partial shipment fulfills a reservation', function () {
    ['reservation' => $reservation] = makeActiveReservation(total: 100, reserved: 30, reservedQty: 30);

    app(PartialShipmentAction::class)->execute($reservation->id, 30);

    $history = ReservationHistory::where('reservation_id', $reservation->id)->first();

    expect($history)->not->toBeNull()
        ->and($history->old_status)->toBe('active')
        ->and($history->new_status)->toBe('fulfilled');
});

it('logs a ship movement for the partially shipped quantity', function () {
    ['reservation' => $reservation] = makeActiveReservation(total: 100, reserved: 40, reservedQty: 40);

    app(PartialShipmentAction::class)->execute($reservation->id, 15);

    $movement = InventoryMovement::where('reference_id', $reservation->id)
        ->where('movement_type', 'ship')
        ->first();

    expect($movement)->not->toBeNull()
        ->and($movement->quantity)->toBe(15);
});

it('throws InvalidReservationException when partially shipping a non-active reservation', function () {
    ['inventory' => $inventory] = makeActiveReservation();
    $order = Order::factory()->create();

    $reservation = Reservation::factory()->create([
        'product_id'   => $inventory->product_id,
        'warehouse_id' => $inventory->warehouse_id,
        'order_id'     => $order->id,
        'quantity'     => 10,
        'status'       => 'released',
    ]);

    app(PartialShipmentAction::class)->execute($reservation->id, 5);
})->throws(InvalidReservationException::class);

it('throws InsufficientInventoryException when quantityToShip exceeds reservation quantity', function () {
    ['reservation' => $reservation] = makeActiveReservation(total: 100, reserved: 10, reservedQty: 10);

    app(PartialShipmentAction::class)->execute($reservation->id, 99);
})->throws(InsufficientInventoryException::class);

it('does not modify inventory when partial shipment fails', function () {
    ['inventory' => $inventory, 'reservation' => $reservation]
        = makeActiveReservation(total: 100, reserved: 10, reservedQty: 10);

    try {
        app(PartialShipmentAction::class)->execute($reservation->id, 99);
    } catch (InsufficientInventoryException) {
        // expected
    }

    $inventory->refresh();
    expect($inventory->total_quantity)->toBe(100);   // unchanged
    expect($inventory->reserved_quantity)->toBe(10); // unchanged
});

// ──────────────────────────────────────────────
//  2.8.6 — TRANSFER INVENTORY
// ──────────────────────────────────────────────

it('moves available stock from source to destination warehouse', function () {
    $product        = Product::factory()->create();
    $sourceWarehouse = Warehouse::factory()->create();
    $destWarehouse   = Warehouse::factory()->create();

    $sourceInventory = Inventory::factory()->create([
        'product_id'        => $product->id,
        'warehouse_id'      => $sourceWarehouse->id,
        'total_quantity'    => 100,
        'reserved_quantity' => 10,
    ]);
    // Destination starts at 0
    $destInventory = Inventory::factory()->create([
        'product_id'        => $product->id,
        'warehouse_id'      => $destWarehouse->id,
        'total_quantity'    => 0,
        'reserved_quantity' => 0,
    ]);

    app(TransferInventoryAction::class)
        ->execute($product->id, $sourceWarehouse->id, $destWarehouse->id, 50);

    $sourceInventory->refresh();
    $destInventory->refresh();

    expect($sourceInventory->total_quantity)->toBe(50)   // 100 - 50
        ->and($destInventory->total_quantity)->toBe(50); // 0 + 50
});

it('logs transfer_out and transfer_in movements', function () {
    $product        = Product::factory()->create();
    $sourceWarehouse = Warehouse::factory()->create();
    $destWarehouse   = Warehouse::factory()->create();

    $sourceInventory = Inventory::factory()->create([
        'product_id'        => $product->id,
        'warehouse_id'      => $sourceWarehouse->id,
        'total_quantity'    => 100,
        'reserved_quantity' => 0,
    ]);
    $destInventory = Inventory::factory()->create([
        'product_id'        => $product->id,
        'warehouse_id'      => $destWarehouse->id,
        'total_quantity'    => 0,
        'reserved_quantity' => 0,
    ]);

    app(TransferInventoryAction::class)
        ->execute($product->id, $sourceWarehouse->id, $destWarehouse->id, 30);

    $outMovement = InventoryMovement::where('inventory_id', $sourceInventory->id)
        ->where('movement_type', 'transfer_out')
        ->first();
    $inMovement = InventoryMovement::where('inventory_id', $destInventory->id)
        ->where('movement_type', 'transfer_in')
        ->first();

    expect($outMovement)->not->toBeNull()->and($outMovement->quantity)->toBe(30);
    expect($inMovement)->not->toBeNull()->and($inMovement->quantity)->toBe(30);
});

it('throws InsufficientInventoryException when transferring more than available stock', function () {
    $product   = Product::factory()->create();
    $source    = Warehouse::factory()->create();
    $dest      = Warehouse::factory()->create();

    // total=100 reserved=90 → available=10
    Inventory::factory()->create([
        'product_id'        => $product->id,
        'warehouse_id'      => $source->id,
        'total_quantity'    => 100,
        'reserved_quantity' => 90,
    ]);
    Inventory::factory()->create([
        'product_id'        => $product->id,
        'warehouse_id'      => $dest->id,
        'total_quantity'    => 0,
        'reserved_quantity' => 0,
    ]);

    app(TransferInventoryAction::class)->execute($product->id, $source->id, $dest->id, 50);
})->throws(InsufficientInventoryException::class);

it('creates destination inventory if it does not exist on transfer', function () {
    $product   = Product::factory()->create();
    $source    = Warehouse::factory()->create();
    $dest      = Warehouse::factory()->create();

    Inventory::factory()->create([
        'product_id'        => $product->id,
        'warehouse_id'      => $source->id,
        'total_quantity'    => 100,
        'reserved_quantity' => 0,
    ]);

    // No destination inventory record exists yet
    app(TransferInventoryAction::class)->execute($product->id, $source->id, $dest->id, 20);

    $destInventory = Inventory::where('product_id', $product->id)
        ->where('warehouse_id', $dest->id)
        ->first();

    expect($destInventory)->not->toBeNull()
        ->and($destInventory->total_quantity)->toBe(20);
});
