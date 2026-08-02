<?php

use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Warehouse;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->product = Product::factory()->create();
    $this->warehouse = Warehouse::factory()->create();
    $this->inventory = Inventory::factory()->create([
        'product_id' => $this->product->id,
        'warehouse_id' => $this->warehouse->id,
        'total_quantity' => 100,
        'reserved_quantity' => 0,
    ]);

    $this->actingAs($this->user);
});

it('reserves inventory and attaches the reservation to a new order for the user', function () {
    $response = $this->postJson('/api/reservations', [
        'product_id' => $this->product->id,
        'warehouse_id' => $this->warehouse->id,
        'quantity' => 10,
    ])->assertSuccessful()->assertJsonPath('message', 'Inventory reserved successfully');

    $reservation = Reservation::findOrFail($response->json('reservation.id'));

    expect($reservation->quantity)->toBe(10)
        ->and($reservation->status)->toBe('active')
        ->and($reservation->order->user_id)->toBe($this->user->id)
        ->and($this->inventory->fresh()->reserved_quantity)->toBe(10);
});

it('validates the reservation payload', function (array $payload, string $invalidField) {
    $this->postJson('/api/reservations', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($invalidField);
})->with([
    'missing product' => [['warehouse_id' => 1, 'quantity' => 1], 'product_id'],
    'unknown warehouse' => [['product_id' => 1, 'warehouse_id' => 99999, 'quantity' => 1], 'warehouse_id'],
    'zero quantity' => [['product_id' => 1, 'warehouse_id' => 1, 'quantity' => 0], 'quantity'],
]);

it('returns a 400 with the failure reason when stock is insufficient', function () {
    $this->postJson('/api/reservations', [
        'product_id' => $this->product->id,
        'warehouse_id' => $this->warehouse->id,
        'quantity' => 500,
    ])->assertStatus(400)->assertJsonStructure(['message']);

    expect($this->inventory->fresh()->reserved_quantity)->toBe(0);
});

it('releases a reservation', function () {
    $this->inventory->update(['reserved_quantity' => 25]);
    $reservation = Reservation::factory()->create([
        'product_id' => $this->product->id,
        'warehouse_id' => $this->warehouse->id,
        'order_id' => Order::factory()->create(['user_id' => $this->user->id])->id,
        'quantity' => 25,
        'status' => 'active',
    ]);

    $this->deleteJson("/api/reservations/{$reservation->id}")
        ->assertSuccessful()
        ->assertJsonPath('message', 'Reservation released successfully');

    expect($reservation->fresh()->status)->toBe('released')
        ->and($this->inventory->fresh()->reserved_quantity)->toBe(0);
});

it('returns a 400 when releasing a reservation that does not exist', function () {
    $this->deleteJson('/api/reservations/99999')
        ->assertStatus(400)
        ->assertJsonStructure(['message']);
});

it('partially ships a reservation', function () {
    $this->inventory->update(['reserved_quantity' => 40]);
    $reservation = Reservation::factory()->create([
        'product_id' => $this->product->id,
        'warehouse_id' => $this->warehouse->id,
        'quantity' => 40,
        'status' => 'active',
    ]);

    $this->postJson("/api/reservations/{$reservation->id}/partial-ship", ['quantity' => 15])
        ->assertSuccessful()
        ->assertJsonPath('message', 'Partial shipment processed successfully.');

    expect($reservation->fresh()->quantity)->toBe(25)
        ->and($this->inventory->fresh()->total_quantity)->toBe(85)
        ->and($this->inventory->fresh()->reserved_quantity)->toBe(25);
});

it('validates the quantity when partially shipping', function () {
    $reservation = Reservation::factory()->create([
        'product_id' => $this->product->id,
        'warehouse_id' => $this->warehouse->id,
    ]);

    $this->postJson("/api/reservations/{$reservation->id}/partial-ship", ['quantity' => 0])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('quantity');
});

it('returns a 400 when partially shipping more than the reserved quantity', function () {
    $this->inventory->update(['reserved_quantity' => 5]);
    $reservation = Reservation::factory()->create([
        'product_id' => $this->product->id,
        'warehouse_id' => $this->warehouse->id,
        'quantity' => 5,
        'status' => 'active',
    ]);

    $this->postJson("/api/reservations/{$reservation->id}/partial-ship", ['quantity' => 50])
        ->assertStatus(400)
        ->assertJsonStructure(['message']);

    expect($reservation->fresh()->quantity)->toBe(5);
});
