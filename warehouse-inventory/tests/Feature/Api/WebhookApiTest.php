<?php

use App\Models\Shipment;
use Illuminate\Support\Facades\Cache;

it('marks a shipment as delivered', function () {
    $shipment = Shipment::factory()->shipped()->create();
    Cache::put('dashboard.data', ['stale' => true]);

    $this->postJson('/api/webhooks/shipping/delivery', [
        'shipment_id' => $shipment->id,
        'tracking_number' => $shipment->tracking_number,
        'status' => 'delivered',
    ])->assertSuccessful()->assertJsonPath('message', 'Shipment successfully marked as delivered.');

    expect($shipment->fresh()->status)->toBe('delivered')
        ->and(Cache::has('dashboard.data'))->toBeFalse();
});

it('ignores a duplicate delivery webhook idempotently', function () {
    $shipment = Shipment::factory()->shipped()->create();

    $payload = [
        'shipment_id' => $shipment->id,
        'tracking_number' => $shipment->tracking_number,
        'status' => 'delivered',
    ];

    $this->postJson('/api/webhooks/shipping/delivery', $payload)->assertSuccessful();

    $this->postJson('/api/webhooks/shipping/delivery', $payload)
        ->assertSuccessful()
        ->assertJsonPath('message', 'Duplicate webhook received. Shipment was already marked as delivered.');

    expect($shipment->fresh()->status)->toBe('delivered');
});

it('returns a 404 when the tracking number does not match the shipment', function () {
    $shipment = Shipment::factory()->shipped()->create();

    $this->postJson('/api/webhooks/shipping/delivery', [
        'shipment_id' => $shipment->id,
        'tracking_number' => 'TRK-DOES-NOT-MATCH',
        'status' => 'delivered',
    ])->assertNotFound()->assertJsonPath('message', 'Shipment not found');

    expect($shipment->fresh()->status)->toBe('shipped');
});

it('returns a 404 for an unknown shipment', function () {
    $this->postJson('/api/webhooks/shipping/delivery', [
        'shipment_id' => 99999,
        'tracking_number' => 'TRK-12345678-AB',
        'status' => 'delivered',
    ])->assertNotFound();
});

it('validates the webhook payload', function (array $payload, string $invalidField) {
    $this->postJson('/api/webhooks/shipping/delivery', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($invalidField);
})->with([
    'missing shipment id' => [['tracking_number' => 'TRK-1', 'status' => 'delivered'], 'shipment_id'],
    'missing tracking number' => [['shipment_id' => 1, 'status' => 'delivered'], 'tracking_number'],
    'missing status' => [['shipment_id' => 1, 'tracking_number' => 'TRK-1'], 'status'],
]);

it('does not require authentication', function () {
    $shipment = Shipment::factory()->shipped()->create();

    $this->assertGuest();

    $this->postJson('/api/webhooks/shipping/delivery', [
        'shipment_id' => $shipment->id,
        'tracking_number' => $shipment->tracking_number,
        'status' => 'delivered',
    ])->assertSuccessful();
});
