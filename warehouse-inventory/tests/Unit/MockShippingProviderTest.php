<?php

use App\Exceptions\PermanentShippingFailureException;
use App\Exceptions\ShippingTimeoutException;
use App\Models\Shipment;
use App\Services\MockShippingProvider;
use Tests\Support\MockShippingRandomness;
use Tests\TestCase;

require_once __DIR__.'/../Support/MockShippingRandomness.php';

uses(TestCase::class);

beforeEach(function () {
    MockShippingRandomness::reset();
});

afterEach(function () {
    MockShippingRandomness::reset();
});

it('returns a tracking number and carrier on a successful shipment creation', function () {
    MockShippingRandomness::$roll = 1;

    $result = (new MockShippingProvider)->createShipment(new Shipment);

    expect($result['carrier'])->toBe('MockFedEx')
        ->and($result['tracking_number'])->toStartWith('TRACK-')
        ->and($result['tracking_number'])->toHaveLength(16)
        ->and(MockShippingRandomness::$sleptSeconds)->toBe(0);
});

it('throws a permanent failure when the carrier rejects the destination', function () {
    MockShippingRandomness::$roll = 8;

    (new MockShippingProvider)->createShipment(new Shipment);
})->throws(PermanentShippingFailureException::class, 'Mock Carrier: Invalid destination address.');

it('throws a timeout after hanging when the carrier does not respond', function () {
    MockShippingRandomness::$roll = 9;

    try {
        (new MockShippingProvider)->createShipment(new Shipment);
        $thrown = null;
    } catch (ShippingTimeoutException $e) {
        $thrown = $e;
    }

    expect($thrown)->toBeInstanceOf(ShippingTimeoutException::class)
        ->and(MockShippingRandomness::$sleptSeconds)->toBe(3);
});

it('returns the duplicate-confirmation tracking number that exercises idempotency checks', function () {
    MockShippingRandomness::$roll = 10;

    $result = (new MockShippingProvider)->createShipment(new Shipment);

    expect($result)->toBe([
        'tracking_number' => 'TRACK-DUP-999999',
        'carrier' => 'MockDHL',
    ]);
});

it('delays before reporting success on a slow carrier response', function (int $roll) {
    MockShippingRandomness::$roll = $roll;

    $result = (new MockShippingProvider)->createShipment(new Shipment);

    expect($result['carrier'])->toBe('MockFedEx')
        ->and(MockShippingRandomness::$sleptSeconds)->toBe(2);
})->with([6, 7]);

it('reports an in-transit status with an estimated delivery date when tracking', function () {
    $result = (new MockShippingProvider)->trackShipment('TRACK-ABC123');

    expect($result)->toBe([
        'tracking_number' => 'TRACK-ABC123',
        'status' => 'in_transit',
        'carrier' => 'MockFedEx',
        'estimated_delivery' => now()->addDays(3)->toDateString(),
    ]);
});
