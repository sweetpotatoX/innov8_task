<?php

use App\Jobs\ProcessShipment;
use App\Models\Order;
use App\Models\Reservation;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    $this->actingAs(User::factory()->create());
});

it('creates a pending shipment and queues it for processing', function () {
    $order = Order::factory()->create();
    Cache::put('dashboard.data', ['stale' => true]);

    $response = $this->postJson('/api/shipments', ['order_id' => $order->id])
        ->assertSuccessful()
        ->assertJsonPath('message', 'Shipment queued successfully.');

    $shipment = Shipment::findOrFail($response->json('shipment.id'));

    expect($shipment->status)->toBe('pending')
        ->and($shipment->carrier)->toBe('MockFedEx')
        ->and(Cache::has('dashboard.data'))->toBeFalse();

    Queue::assertPushed(ProcessShipment::class);
});

it('validates that the order exists when creating a shipment', function () {
    $this->postJson('/api/shipments', ['order_id' => 99999])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('order_id');

    Queue::assertNothingPushed();
});

it('refuses to create a second shipment while one is already in progress', function () {
    $order = Order::factory()->create();
    $existing = Shipment::factory()->create(['order_id' => $order->id, 'status' => 'processing']);

    $this->postJson('/api/shipments', ['order_id' => $order->id])
        ->assertUnprocessable()
        ->assertJsonPath('shipment.id', $existing->id);

    expect(Shipment::where('order_id', $order->id)->count())->toBe(1);
    Queue::assertNothingPushed();
});

it('queues a shipment for every order with an active reservation', function () {
    $firstOrder = Order::factory()->create();
    $secondOrder = Order::factory()->create();

    Reservation::factory()->create(['order_id' => $firstOrder->id, 'status' => 'active']);
    Reservation::factory()->create(['order_id' => $secondOrder->id, 'status' => 'active']);
    Reservation::factory()->released()->create(['order_id' => Order::factory()->create()->id]);

    $this->postJson('/api/shipments/all')
        ->assertSuccessful()
        ->assertJsonPath('message', 'Successfully queued 2 shipments.');

    expect(Shipment::whereIn('order_id', [$firstOrder->id, $secondOrder->id])->count())->toBe(2);
    Queue::assertPushed(ProcessShipment::class, 2);
});

it('skips orders that already have a shipment in progress when shipping all', function () {
    $order = Order::factory()->create();
    Reservation::factory()->create(['order_id' => $order->id, 'status' => 'active']);
    Shipment::factory()->create(['order_id' => $order->id, 'status' => 'pending']);

    $this->postJson('/api/shipments/all')
        ->assertSuccessful()
        ->assertJsonPath('message', 'Successfully queued 0 shipments.');

    expect(Shipment::where('order_id', $order->id)->count())->toBe(1);
    Queue::assertNothingPushed();
});
