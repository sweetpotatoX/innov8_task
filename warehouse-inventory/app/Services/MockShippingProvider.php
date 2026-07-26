<?php

namespace App\Services;

use App\Contracts\ShippingProviderInterface;
use App\Exceptions\PermanentShippingFailureException;
use App\Exceptions\ShippingTimeoutException;
use App\Models\Shipment;
use Illuminate\Support\Str;

class MockShippingProvider implements ShippingProviderInterface
{
    /**
     * {@inheritDoc}
     */
    public function createShipment(Shipment $shipment): array
    {
        $roll = random_int(1, 10);

        // 1. Fails permanently (10% chance)
        if ($roll === 8) {
            throw new PermanentShippingFailureException('Mock Carrier: Invalid destination address.');
        }

        // 2. Times out (10% chance)
        if ($roll === 9) {
            sleep(3); // Simulate actual network hang
            throw new ShippingTimeoutException('Mock Carrier: API request timed out (transient error).');
        }

        // 3. Sends duplicate delivery confirmations (10% chance)
        // Simulated by returning a tracking code that might trigger our idempotency checks if processed twice
        if ($roll === 10) {
            return [
                'tracking_number' => 'TRACK-DUP-999999',
                'carrier' => 'MockDHL',
            ];
        }

        // 4. Delays confirmation before reporting success (20% chance)
        if ($roll >= 6 && $roll <= 7) {
            sleep(2); // Simulate a slow response before success
        }

        // 5. Succeeds normally (50% chance)
        return [
            'tracking_number' => 'TRACK-' . strtoupper(Str::random(10)),
            'carrier' => 'MockFedEx',
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function trackShipment(string $trackingNumber): array
    {
        return [
            'tracking_number' => $trackingNumber,
            'status' => 'in_transit',
            'carrier' => 'MockFedEx',
            'estimated_delivery' => now()->addDays(3)->toDateString(),
        ];
    }
}
