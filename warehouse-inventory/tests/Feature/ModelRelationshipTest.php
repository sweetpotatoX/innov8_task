<?php

use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\ReservationHistory;
use App\Models\Shipment;
use App\Models\User;
use App\Models\Warehouse;
use Carbon\CarbonInterface;

// ──────────────────────────────────────────────
//  PRODUCT
// ──────────────────────────────────────────────

it('exposes inventories, warehouses and reservations from a product', function () {
    $product = Product::factory()->create();
    $warehouse = Warehouse::factory()->create();
    $inventory = Inventory::factory()->create([
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
        'total_quantity' => 80,
        'reserved_quantity' => 30,
    ]);
    $reservation = Reservation::factory()->create([
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
    ]);

    expect($product->inventories->pluck('id')->all())->toBe([$inventory->id])
        ->and($product->warehouses->pluck('id')->all())->toBe([$warehouse->id])
        ->and($product->warehouses->first()->pivot->total_quantity)->toEqual(80)
        ->and($product->warehouses->first()->pivot->reserved_quantity)->toEqual(30)
        ->and($product->reservations->pluck('id')->all())->toBe([$reservation->id]);
});

it('casts product price to a two-decimal string and is_active to a boolean', function () {
    $product = Product::factory()->create(['price' => 12.5, 'is_active' => 1]);

    expect($product->fresh()->price)->toBe('12.50')
        ->and($product->fresh()->is_active)->toBeTrue();
});

// ──────────────────────────────────────────────
//  WAREHOUSE
// ──────────────────────────────────────────────

it('exposes inventories, products and reservations from a warehouse', function () {
    $warehouse = Warehouse::factory()->create();
    $product = Product::factory()->create();
    $inventory = Inventory::factory()->create([
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
    ]);
    $reservation = Reservation::factory()->create([
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
    ]);

    expect($warehouse->inventories->pluck('id')->all())->toBe([$inventory->id])
        ->and($warehouse->products->pluck('id')->all())->toBe([$product->id])
        ->and($warehouse->reservations->pluck('id')->all())->toBe([$reservation->id]);
});

it('casts warehouse is_active to a boolean', function () {
    $warehouse = Warehouse::factory()->create(['is_active' => 0]);

    expect($warehouse->fresh()->is_active)->toBeFalse();
});

// ──────────────────────────────────────────────
//  ORDER
// ──────────────────────────────────────────────

it('exposes the user, reservations and shipments of an order', function () {
    $user = User::factory()->create();
    $order = Order::factory()->create(['user_id' => $user->id]);
    $reservation = Reservation::factory()->create(['order_id' => $order->id]);
    $shipment = Shipment::factory()->create(['order_id' => $order->id]);

    expect($order->user->id)->toBe($user->id)
        ->and($order->reservations->pluck('id')->all())->toBe([$reservation->id])
        ->and($order->shipments->pluck('id')->all())->toBe([$shipment->id]);
});

it('leaves the user relation null for a guest order', function () {
    $order = Order::factory()->guest()->create();

    expect($order->user)->toBeNull();
});

// ──────────────────────────────────────────────
//  RESERVATION
// ──────────────────────────────────────────────

it('exposes product, warehouse, order, inventory and history from a reservation', function () {
    $product = Product::factory()->create();
    $warehouse = Warehouse::factory()->create();
    $order = Order::factory()->create();
    $inventory = Inventory::factory()->create([
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
    ]);
    $reservation = Reservation::factory()->create([
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
        'order_id' => $order->id,
    ]);
    $history = ReservationHistory::factory()->create(['reservation_id' => $reservation->id]);

    expect($reservation->product->id)->toBe($product->id)
        ->and($reservation->warehouse->id)->toBe($warehouse->id)
        ->and($reservation->order->id)->toBe($order->id)
        ->and($reservation->inventory->id)->toBe($inventory->id)
        ->and($reservation->history->pluck('id')->all())->toBe([$history->id]);
});

it('resolves the reservation inventory for its own warehouse only', function () {
    $product = Product::factory()->create();
    $otherWarehouse = Warehouse::factory()->create();
    $warehouse = Warehouse::factory()->create();

    Inventory::factory()->create(['product_id' => $product->id, 'warehouse_id' => $otherWarehouse->id]);
    $inventory = Inventory::factory()->create(['product_id' => $product->id, 'warehouse_id' => $warehouse->id]);

    $reservation = Reservation::factory()->create([
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
    ]);

    expect($reservation->inventory->id)->toBe($inventory->id);
});

it('casts reservation quantity to an integer and expires_at to a date', function () {
    $reservation = Reservation::factory()->create([
        'quantity' => '15',
        'expires_at' => '2030-01-01 10:00:00',
    ]);

    expect($reservation->fresh()->quantity)->toBe(15)
        ->and($reservation->fresh()->expires_at)->toBeInstanceOf(CarbonInterface::class)
        ->and($reservation->fresh()->expires_at->toDateTimeString())->toBe('2030-01-01 10:00:00');
});

// ──────────────────────────────────────────────
//  INVENTORY & MOVEMENTS
// ──────────────────────────────────────────────

it('computes available quantity as total minus reserved', function () {
    $inventory = Inventory::factory()->create([
        'total_quantity' => 120,
        'reserved_quantity' => 45,
    ]);

    expect($inventory->availableQuantity)->toBe(75);
});

it('exposes product, warehouse and movements from an inventory record', function () {
    $product = Product::factory()->create();
    $warehouse = Warehouse::factory()->create();
    $inventory = Inventory::factory()->create([
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
    ]);
    $movement = InventoryMovement::factory()->create(['inventory_id' => $inventory->id]);

    expect($inventory->product->id)->toBe($product->id)
        ->and($inventory->warehouse->id)->toBe($warehouse->id)
        ->and($inventory->movements->pluck('id')->all())->toBe([$movement->id]);
});

it('resolves the polymorphic reference of an inventory movement', function () {
    $reservation = Reservation::factory()->create();
    $movement = InventoryMovement::factory()->create([
        'movement_type' => 'reserve',
        'quantity' => '12',
        'reference_type' => Reservation::class,
        'reference_id' => $reservation->id,
    ]);

    expect($movement->reference)->toBeInstanceOf(Reservation::class)
        ->and($movement->reference->id)->toBe($reservation->id)
        ->and($movement->fresh()->quantity)->toBe(12);
});

it('has no reference when an inventory movement is a plain adjustment', function () {
    $movement = InventoryMovement::factory()->create();

    expect($movement->reference)->toBeNull();
});

// ──────────────────────────────────────────────
//  RESERVATION HISTORY
// ──────────────────────────────────────────────

it('links a reservation history entry back to its reservation', function () {
    $reservation = Reservation::factory()->create();
    $history = ReservationHistory::factory()->create([
        'reservation_id' => $reservation->id,
        'old_status' => 'active',
        'new_status' => 'released',
    ]);

    expect($history->reservation->id)->toBe($reservation->id)
        ->and($history->fresh()->changed_at)->toBeInstanceOf(CarbonInterface::class);
});
