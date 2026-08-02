<?php

use App\Contracts\InventoryServiceInterface;
use App\Exceptions\InvalidReservationException;
use App\Jobs\ExpireReservationJob;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\Queue;

// ──────────────────────────────────────────────
//  DOMAIN EXCEPTIONS → HTTP STATUS CODES
// ──────────────────────────────────────────────

it('returns 422 when reserving more than the available stock', function () {
    $inventory = Inventory::factory()->create([
        'total_quantity' => 10,
        'reserved_quantity' => 0,
    ]);

    $this->actingAs(User::factory()->create())
        ->postJson('/api/reservations', [
            'product_id' => $inventory->product_id,
            'warehouse_id' => $inventory->warehouse_id,
            'quantity' => 50,
        ])
        ->assertStatus(422)
        ->assertJsonStructure(['message']);
});

it('returns 404 when no inventory record exists for the product and warehouse', function () {
    $this->actingAs(User::factory()->create())
        ->postJson('/api/reservations', [
            'product_id' => Product::factory()->create()->id,
            'warehouse_id' => Warehouse::factory()->create()->id,
            'quantity' => 1,
        ])
        ->assertStatus(404)
        ->assertJsonStructure(['message']);
});

it('returns 409 when releasing a reservation that is not active', function () {
    $reservation = Reservation::factory()->create(['status' => 'released']);

    $this->actingAs(User::factory()->create())
        ->deleteJson("/api/reservations/{$reservation->id}")
        ->assertStatus(409)
        ->assertJsonStructure(['message']);
});

it('returns 404 when releasing a reservation that does not exist', function () {
    $this->actingAs(User::factory()->create())
        ->deleteJson('/api/reservations/999999')
        ->assertStatus(404);
});

it('returns 422 when transferring between the same warehouse', function () {
    $inventory = Inventory::factory()->create(['total_quantity' => 10]);

    $this->actingAs(User::factory()->create())
        ->postJson('/api/inventory/transfer', [
            'product_id' => $inventory->product_id,
            'from_warehouse_id' => $inventory->warehouse_id,
            'to_warehouse_id' => $inventory->warehouse_id,
            'quantity' => 1,
        ])
        ->assertStatus(422);
});

// ──────────────────────────────────────────────
//  QUEUED EXPIRATION — FAILURE PROPAGATION
// ──────────────────────────────────────────────

it('propagates unexpected failures from the expiration job so the queue can retry', function () {
    $reservation = Reservation::factory()->create([
        'status' => 'active',
        'expires_at' => now()->subMinute(),
    ]);

    $service = Mockery::mock(InventoryServiceInterface::class);
    $service->shouldReceive('expireReservation')
        ->once()
        ->andThrow(new RuntimeException('database is gone'));

    expect(fn () => (new ExpireReservationJob($reservation->id))->handle($service))
        ->toThrow(RuntimeException::class, 'database is gone');
});

it('treats a concurrently deactivated reservation as a no-op in the expiration job', function () {
    $reservation = Reservation::factory()->create([
        'status' => 'active',
        'expires_at' => now()->subMinute(),
    ]);

    $service = Mockery::mock(InventoryServiceInterface::class);
    $service->shouldReceive('expireReservation')
        ->once()
        ->andThrow(new InvalidReservationException);

    (new ExpireReservationJob($reservation->id))->handle($service);
})->throwsNoExceptions();

// ──────────────────────────────────────────────
//  SHIP ALL — SKIPPED WORK IS REPORTED
// ──────────────────────────────────────────────

it('reports how many reservations were skipped when shipping everything', function () {
    Queue::fake();

    $order = Order::factory()->create();
    Reservation::factory()->count(2)->create([
        'status' => 'active',
        'order_id' => $order->id,
    ]);

    $this->actingAs(User::factory()->create())
        ->postJson('/api/shipments/all')
        ->assertOk()
        ->assertJson(['queued' => 1, 'skipped' => 1]);
});
