<?php

use App\Actions\TransferInventoryAction;
use App\Exceptions\InventoryNotFoundException;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\Warehouse;

/**
 * Creates a source inventory holding both available and reserved stock.
 *
 * @return array{product: Product, source: Warehouse, destination: Warehouse, sourceInventory: Inventory}
 */
function makeTransferScenario(int $total = 100, int $reserved = 60): array
{
    $product = Product::factory()->create();
    $source = Warehouse::factory()->create();
    $destination = Warehouse::factory()->create();
    $sourceInventory = Inventory::factory()->create([
        'product_id' => $product->id,
        'warehouse_id' => $source->id,
        'total_quantity' => $total,
        'reserved_quantity' => $reserved,
    ]);

    return compact('product', 'source', 'destination', 'sourceInventory');
}

it('rejects a transfer of a non-positive quantity', function (int $quantity) {
    ['product' => $product, 'source' => $source, 'destination' => $destination] = makeTransferScenario();

    app(TransferInventoryAction::class)->execute($product->id, $source->id, $destination->id, $quantity);
})->with([0, -5])->throws(InvalidArgumentException::class, 'Transfer quantity must be greater than 0.');

it('does nothing when source and destination warehouses are the same', function () {
    ['product' => $product, 'source' => $source, 'sourceInventory' => $sourceInventory] = makeTransferScenario();

    app(TransferInventoryAction::class)->execute($product->id, $source->id, $source->id, 10);

    expect($sourceInventory->fresh()->total_quantity)->toBe(100)
        ->and(Inventory::where('product_id', $product->id)->count())->toBe(1);
});

it('throws when the source warehouse holds no inventory for the product', function () {
    $product = Product::factory()->create();
    $emptySource = Warehouse::factory()->create();
    $destination = Warehouse::factory()->create();

    app(TransferInventoryAction::class)->execute($product->id, $emptySource->id, $destination->id, 5);
})->throws(InventoryNotFoundException::class, 'Source inventory not found.');

it('moves reserved stock and re-assigns whole reservations to the destination', function () {
    ['product' => $product, 'source' => $source, 'destination' => $destination, 'sourceInventory' => $sourceInventory]
        = makeTransferScenario(total: 100, reserved: 60);

    // available = 40, so transferring 70 pulls 30 out of reserved stock
    $firstReservation = Reservation::factory()->create([
        'product_id' => $product->id,
        'warehouse_id' => $source->id,
        'order_id' => Order::factory()->create()->id,
        'quantity' => 30,
        'status' => 'active',
    ]);
    $untouchedReservation = Reservation::factory()->create([
        'product_id' => $product->id,
        'warehouse_id' => $source->id,
        'order_id' => Order::factory()->create()->id,
        'quantity' => 30,
        'status' => 'active',
    ]);

    app(TransferInventoryAction::class)->execute($product->id, $source->id, $destination->id, 70);

    $destinationInventory = Inventory::where('product_id', $product->id)
        ->where('warehouse_id', $destination->id)
        ->firstOrFail();

    expect($sourceInventory->fresh()->total_quantity)->toBe(30)
        ->and($sourceInventory->fresh()->reserved_quantity)->toBe(30)
        ->and($destinationInventory->total_quantity)->toBe(70)
        ->and($destinationInventory->reserved_quantity)->toBe(30)
        ->and($firstReservation->fresh()->warehouse_id)->toBe($destination->id)
        ->and($untouchedReservation->fresh()->warehouse_id)->toBe($source->id);
});

it('splits a reservation when only part of it moves with the transferred stock', function () {
    ['product' => $product, 'source' => $source, 'destination' => $destination]
        = makeTransferScenario(total: 100, reserved: 60);

    // available = 40, so transferring 50 pulls 10 out of a single 60-unit reservation
    $reservation = Reservation::factory()->create([
        'product_id' => $product->id,
        'warehouse_id' => $source->id,
        'order_id' => Order::factory()->create()->id,
        'quantity' => 60,
        'status' => 'active',
        'expires_at' => now()->addHours(2),
    ]);

    app(TransferInventoryAction::class)->execute($product->id, $source->id, $destination->id, 50);

    $splitReservation = Reservation::where('warehouse_id', $destination->id)->firstOrFail();

    expect($reservation->fresh()->quantity)->toBe(50)
        ->and($reservation->fresh()->warehouse_id)->toBe($source->id)
        ->and($splitReservation->quantity)->toBe(10)
        ->and($splitReservation->order_id)->toBe($reservation->order_id)
        ->and($splitReservation->status)->toBe('active')
        ->and($splitReservation->expires_at->toDateTimeString())->toBe($reservation->fresh()->expires_at->toDateTimeString());
});

it('ignores non-active reservations when re-assigning reserved stock', function () {
    ['product' => $product, 'source' => $source, 'destination' => $destination]
        = makeTransferScenario(total: 100, reserved: 60);

    Reservation::factory()->released()->create([
        'product_id' => $product->id,
        'warehouse_id' => $source->id,
        'quantity' => 60,
    ]);

    app(TransferInventoryAction::class)->execute($product->id, $source->id, $destination->id, 50);

    expect(Reservation::where('warehouse_id', $destination->id)->count())->toBe(0);
});
