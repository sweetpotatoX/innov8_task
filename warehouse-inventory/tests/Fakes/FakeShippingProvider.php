<?php

namespace Tests\Fakes;

use App\Contracts\ShippingProviderInterface;
use App\Models\Shipment;

class FakeShippingProvider implements ShippingProviderInterface
{
    public function __construct(
        public string $trackingNumber = 'FAKE-TRACKING-12345',
        public string $carrier = 'FakeCarrier'
    ) {}

    public function createShipment(Shipment $shipment): array
    {
        return [
            'tracking_number' => $this->trackingNumber,
            'carrier'         => $this->carrier,
        ];
    }

    public function trackShipment(string $trackingNumber): array
    {
        return [
            'tracking_number'    => $trackingNumber,
            'status'             => 'in_transit',
            'carrier'            => $this->carrier,
            'estimated_delivery' => now()->addDays(3)->toDateString(),
        ];
    }
}
