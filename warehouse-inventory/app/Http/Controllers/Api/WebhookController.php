<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    /**
     * Handle incoming delivery confirmations from the carrier (e.g. FedEx / DHL webhook).
     * This endpoint is built to safely handle duplicate webhooks by being idempotent.
     */
    public function handleDelivery(Request $request)
    {
        $request->validate([
            'shipment_id' => 'required|integer',
            'tracking_number' => 'required|string',
            'status' => 'required|string',
        ]);

        $shipmentId = $request->input('shipment_id');
        $trackingNumber = $request->input('tracking_number');

        try {
            return DB::transaction(function () use ($shipmentId, $trackingNumber, $request) {
                // Find and lock the shipment to prevent race conditions if duplicate webhooks arrive exactly at the same time
                $shipment = Shipment::where('id', $shipmentId)
                    ->where('tracking_number', $trackingNumber)
                    ->lockForUpdate()
                    ->first();

                if (!$shipment) {
                    return response()->json(['message' => 'Shipment not found'], 404);
                }

                // IDEMPOTENCY CHECK: If it's already delivered, safely ignore the duplicate!
                if ($shipment->status === 'delivered') {
                    Log::info("Duplicate delivery webhook received for tracking: {$trackingNumber}. Safely ignored.");
                    return response()->json([
                        'message' => 'Duplicate webhook received. Shipment was already marked as delivered.',
                        'shipment' => $shipment
                    ], 200); // Return 200 so the carrier doesn't retry
                }

                // Update to delivered
                $shipment->update([
                    'status' => 'delivered',
                ]);

                \Illuminate\Support\Facades\Cache::forget('dashboard.data');

                Log::info("Shipment marked as delivered via webhook: {$trackingNumber}");

                return response()->json([
                    'message' => 'Shipment successfully marked as delivered.',
                    'shipment' => $shipment
                ], 200);
            });
        } catch (\Exception $e) {
            Log::error("Webhook error: " . $e->getMessage());
            return response()->json(['message' => 'Internal Server Error'], 500);
        }
    }
}
