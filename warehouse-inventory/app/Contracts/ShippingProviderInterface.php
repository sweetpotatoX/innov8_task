<?php

namespace App\Contracts;

use App\Models\Shipment;

/**
 * Defines the contract for all external shipping provider integrations.
 */
interface ShippingProviderInterface
{
    /**
     * Request shipment creation from the shipping carrier.
     *
     * @param Shipment $shipment
     * @return array Contains 'tracking_number' and 'carrier'
     *
     * @throws \App\Exceptions\PermanentShippingFailureException
     * @throws \App\Exceptions\ShippingTimeoutException
     */
    public function createShipment(Shipment $shipment): array;

    /**
     * Query the status of an existing shipment from the carrier.
     *
     * @param string $trackingNumber
     * @return array
     */
    public function trackShipment(string $trackingNumber): array;
}
