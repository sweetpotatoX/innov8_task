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

        if ($roll === 8) {
            throw new PermanentShippingFailureException('Mock Carrier: Invalid destination address.');
        }

        if ($roll === 9) {
            throw new ShippingTimeoutException('Mock Carrier: API request timed out (transient error).');
        }

        if ($roll === 10) {
            // Return duplicate tracking code
            return [
                'tracking_number' => 'TRACK-DUP-999999',
                'carrier' => 'MockDHL',
            ];
        }

        // 70% Success case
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
