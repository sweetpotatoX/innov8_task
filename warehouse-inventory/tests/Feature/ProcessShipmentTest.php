<?php

use App\Contracts\ShippingProviderInterface;
use App\Exceptions\PermanentShippingFailureException;
use App\Exceptions\ShippingTimeoutException;
use App\Jobs\ProcessShipment;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\Shipment;
use App\Models\Warehouse;
use Illuminate\Support\Facades\Queue;
use Tests\Fakes\FakeShippingProvider;

// ──────────────────────────────────────────────
//  HELPERS
// ──────────────────────────────────────────────

function makePendingShipmentScenario(int $total = 100, int $reserved = 20): array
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
        'quantity'     => $reserved,
        'status'       => 'active',
    ]);
    $shipment = Shipment::factory()->create([
        'order_id' => $order->id,
        'status'   => 'pending',
    ]);

    return compact('inventory', 'order', 'reservation', 'shipment');
}

// ──────────────────────────────────────────────
//  3.5 — PROCESS SHIPMENT JOB TESTS
// ──────────────────────────────────────────────

it('processes a pending shipment successfully with FakeShippingProvider', function () {
    ['inventory' => $inventory, 'shipment' => $shipment, 'reservation' => $reservation]
        = makePendingShipmentScenario(total: 100, reserved: 30);

    // Swap DI binding to FakeShippingProvider
    $this->app->bind(ShippingProviderInterface::class, function () {
        return new FakeShippingProvider(trackingNumber: 'TRACK-12345', carrier: 'MockFedEx');
    });

    // Execute job synchronously
    $job = new ProcessShipment($shipment->id);
    $this->app->call([$job, 'handle']);

    $shipment->refresh();
    $inventory->refresh();
    $reservation->refresh();

    expect($shipment->status)->toBe('shipped')
        ->and($shipment->tracking_number)->toBe('TRACK-12345')
        ->and($shipment->carrier)->toBe('MockFedEx')
        ->and($shipment->shipped_at)->not->toBeNull()
        ->and($reservation->status)->toBe('fulfilled')
        ->and($inventory->total_quantity)->toBe(70)
        ->and($inventory->reserved_quantity)->toBe(0);
});

it('handles permanent shipping failure without retrying and marks shipment failed', function () {
    ['inventory' => $inventory, 'shipment' => $shipment] = makePendingShipmentScenario();

    // Mock carrier throwing PermanentShippingFailureException
    $mockProvider = Mockery::mock(ShippingProviderInterface::class);
    $mockProvider->shouldReceive('createShipment')
        ->once()
        ->andThrow(new PermanentShippingFailureException('Invalid address'));

    $this->app->instance(ShippingProviderInterface::class, $mockProvider);

    $job = new ProcessShipment($shipment->id);

    try {
        $this->app->call([$job, 'handle']);
    } catch (\Throwable $e) {
        // Exception thrown when job fails permanently
    }

    $shipment->refresh();
    $inventory->refresh();

    expect($shipment->status)->toBe('failed')
        ->and($inventory->total_quantity)->toBe(100)   // total stock unchanged
        ->and($inventory->reserved_quantity)->toBe(0);  // reserved stock freed back to available pool
});

it('handles transient shipping timeout and lets exception bubble up for retry', function () {
    ['inventory' => $inventory, 'shipment' => $shipment] = makePendingShipmentScenario();

    // Mock carrier throwing ShippingTimeoutException
    $mockProvider = Mockery::mock(ShippingProviderInterface::class);
    $mockProvider->shouldReceive('createShipment')
        ->once()
        ->andThrow(new ShippingTimeoutException('Carrier API timed out'));

    $this->app->instance(ShippingProviderInterface::class, $mockProvider);

    $job = new ProcessShipment($shipment->id);

    expect(fn () => $this->app->call([$job, 'handle']))
        ->toThrow(ShippingTimeoutException::class);

    $shipment->refresh();
    $inventory->refresh();

    // Shipment remains pending so retry can pick it up
    expect($shipment->status)->toBe('pending')
        ->and($inventory->total_quantity)->toBe(100)
        ->and($inventory->reserved_quantity)->toBe(20);
});

it('is idempotent when executed multiple times on the same shipment', function () {
    ['inventory' => $inventory, 'shipment' => $shipment] = makePendingShipmentScenario(total: 100, reserved: 20);

    $this->app->bind(ShippingProviderInterface::class, FakeShippingProvider::class);

    $job = new ProcessShipment($shipment->id);

    // Run 1: Should process
    $this->app->call([$job, 'handle']);
    $shipment->refresh();
    expect($shipment->status)->toBe('shipped');

    // Run 2: Already shipped, should skip silently
    $this->app->call([$job, 'handle']);
    $inventory->refresh();

    // Stock deducted ONLY ONCE (100 - 20 = 80)
    expect($inventory->total_quantity)->toBe(80)
        ->and($inventory->reserved_quantity)->toBe(0);
});

it('handles non-existent shipment ID gracefully', function () {
    $job = new ProcessShipment(999999);

    // Should return gracefully without throwing errors
    $this->app->call([$job, 'handle']);

    expect(true)->toBeTrue();
});

// ──────────────────────────────────────────────
//  3.5b — PROCESS SHIPMENTS COMMAND TESTS
// ──────────────────────────────────────────────

it('dispatches ProcessShipment jobs for all pending shipments', function () {
    Queue::fake();

    $order1 = Order::factory()->create();
    $order2 = Order::factory()->create();

    Shipment::factory()->create(['order_id' => $order1->id, 'status' => 'pending']);
    Shipment::factory()->create(['order_id' => $order2->id, 'status' => 'pending']);
    Shipment::factory()->create(['order_id' => $order1->id, 'status' => 'shipped']); // Should not be dispatched

    $this->artisan('inventory:process-shipments')
        ->expectsOutputToContain('Successfully dispatched 2 ProcessShipment jobs')
        ->assertSuccessful();

    Queue::assertPushed(ProcessShipment::class, 2);
});

it('handles process shipments command when no pending shipments exist', function () {
    Queue::fake();

    $this->artisan('inventory:process-shipments')
        ->expectsOutputToContain('No pending shipments found.')
        ->assertSuccessful();

    Queue::assertNothingPushed();
});
