<?php

use App\Models\Inventory;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;

beforeEach(function () {
    $this->product = Product::factory()->create();
    $this->source = Warehouse::factory()->create();
    $this->destination = Warehouse::factory()->create();
    $this->sourceInventory = Inventory::factory()->create([
        'product_id' => $this->product->id,
        'warehouse_id' => $this->source->id,
        'total_quantity' => 100,
        'reserved_quantity' => 0,
    ]);

    $this->actingAs(User::factory()->create());
});

it('transfers stock between warehouses', function () {
    $this->postJson('/api/inventory/transfer', [
        'product_id' => $this->product->id,
        'from_warehouse_id' => $this->source->id,
        'to_warehouse_id' => $this->destination->id,
        'quantity' => 30,
    ])->assertSuccessful()->assertJsonPath('message', 'Inventory transferred successfully.');

    $destinationInventory = Inventory::where('product_id', $this->product->id)
        ->where('warehouse_id', $this->destination->id)
        ->first();

    expect($this->sourceInventory->fresh()->total_quantity)->toBe(70)
        ->and($destinationInventory->total_quantity)->toBe(30);
});

it('validates the transfer payload', function (array $payload, string $invalidField) {
    $this->postJson('/api/inventory/transfer', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($invalidField);
})->with([
    'missing product' => [['from_warehouse_id' => 1, 'to_warehouse_id' => 2, 'quantity' => 5], 'product_id'],
    'missing destination' => [['product_id' => 1, 'from_warehouse_id' => 1, 'quantity' => 5], 'to_warehouse_id'],
    'zero quantity' => [['product_id' => 1, 'from_warehouse_id' => 1, 'to_warehouse_id' => 2, 'quantity' => 0], 'quantity'],
]);

it('returns a 400 when the source warehouse has no inventory for the product', function () {
    $emptyWarehouse = Warehouse::factory()->create();

    $this->postJson('/api/inventory/transfer', [
        'product_id' => $this->product->id,
        'from_warehouse_id' => $emptyWarehouse->id,
        'to_warehouse_id' => $this->destination->id,
        'quantity' => 10,
    ])->assertStatus(400)->assertJsonStructure(['message']);
});

it('returns a 400 when transferring more than the source holds', function () {
    $this->postJson('/api/inventory/transfer', [
        'product_id' => $this->product->id,
        'from_warehouse_id' => $this->source->id,
        'to_warehouse_id' => $this->destination->id,
        'quantity' => 500,
    ])->assertStatus(400)->assertJsonStructure(['message']);

    expect($this->sourceInventory->fresh()->total_quantity)->toBe(100);
});
