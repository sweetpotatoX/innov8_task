<?php

namespace App\Actions;

use App\Models\Shipment;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Marks a shipment as delivered idempotently.
 *
 * The shipment row is locked for the duration of the transaction so concurrent
 * duplicate callbacks cannot both apply the transition.
 *
 * @phpstan-type DeliveryResult array{shipment: ?Shipment, duplicate: bool}
 */
class MarkShipmentDeliveredAction
{
    /**
     * @return array{shipment: ?Shipment, duplicate: bool}
     */
    public function execute(int $shipmentId, ?string $trackingNumber = null): array
    {
        return DB::transaction(function () use ($shipmentId, $trackingNumber): array {
            $shipment = Shipment::where('id', $shipmentId)
                ->when($trackingNumber !== null, fn ($query) => $query->where('tracking_number', $trackingNumber))
                ->lockForUpdate()
                ->first();

            if (! $shipment) {
                return ['shipment' => null, 'duplicate' => false];
            }

            if ($shipment->status === 'delivered') {
                Log::info("Duplicate delivery confirmation for shipment {$shipment->id}. Safely ignored.");

                return ['shipment' => $shipment, 'duplicate' => true];
            }

            $shipment->update(['status' => 'delivered']);

            Cache::forget('dashboard.data');

            Log::info("Shipment {$shipment->id} marked as delivered.");

            return ['shipment' => $shipment, 'duplicate' => false];
        });
    }
}
