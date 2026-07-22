<?php

namespace App\Jobs;

use App\Contracts\InventoryServiceInterface;
use App\Contracts\ShippingProviderInterface;
use App\Exceptions\PermanentShippingFailureException;
use App\Exceptions\ShippingTimeoutException;
use App\Models\Shipment;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProcessShipment implements ShouldQueue
{
    use Queueable;

    /**
     * The number of times the job may be attempted.
     *
     * @var int
     */
    public int $tries = 3;

    /**
     * The number of seconds to wait before retrying the job (exponential backoff).
     *
     * @var array
     */
    public array $backoff = [30, 120, 600];

    /**
     * Create a new job instance.
     */
    public function __construct(
        protected int $shipmentId
    ) {}

    /**
     * Execute the job.
     */
    public function handle(
        ShippingProviderInterface $shippingProvider,
        InventoryServiceInterface $inventoryService
    ): void {
        Log::info("Starting shipment processing job for Shipment ID: {$this->shipmentId}");

        // 1. Fetch shipment record
        $shipment = Shipment::find($this->shipmentId);
        if (!$shipment) {
            Log::warning("Shipment ID: {$this->shipmentId} not found. Skipping.");
            return;
        }

        // 2. Idempotency check
        if ($shipment->status !== 'pending') {
            Log::info("Shipment ID: {$this->shipmentId} is already processed (Status: {$shipment->status}). Skipping.");
            return;
        }

        try {
            // 3. Request shipment creation from the carrier
            $result = $shippingProvider->createShipment($shipment);
            
            // 4. Atomically confirm shipment and update shipment record in a transaction
            DB::transaction(function () use ($shipment, $result, $inventoryService) {
                // Eager lock shipment to prevent concurrent processing
                $lockedShipment = Shipment::where('id', $shipment->id)->lockForUpdate()->firstOrFail();
                
                // Re-verify status under lock
                if ($lockedShipment->status !== 'pending') {
                    return;
                }

                // Call core InventoryService to deduct stock and fulfill reservations
                $inventoryService->confirmShipment($lockedShipment->id);

                // Update shipment details
                $lockedShipment->update([
                    'tracking_number' => $result['tracking_number'],
                    'carrier' => $result['carrier'],
                    'status' => 'shipped',
                    'shipped_at' => now(),
                ]);
            });

            Log::info("Successfully processed Shipment ID: {$this->shipmentId} (Tracking: {$result['tracking_number']})");

        } catch (PermanentShippingFailureException $e) {
            Log::error("Permanent shipping failure for Shipment ID: {$this->shipmentId}. Error: " . $e->getMessage());
            
            // Mark shipment as failed
            $shipment->update([
                'status' => 'failed',
                'tracking_number' => null,
                'carrier' => null,
            ]);

            // Mark job as failed permanently (does not retry)
            $this->fail($e);

        } catch (ShippingTimeoutException $e) {
            Log::warning("Transient shipping timeout for Shipment ID: {$this->shipmentId}. Retrying soon. Error: " . $e->getMessage());
            
            // Let it bubble up to trigger retry with backoff
            throw $e;
        }
    }
}
