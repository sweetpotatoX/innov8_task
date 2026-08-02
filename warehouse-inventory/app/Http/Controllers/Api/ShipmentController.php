<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessShipment;
use App\Models\Order;
use App\Models\Reservation;
use App\Models\Shipment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ShipmentController extends Controller
{
    public function store(Request $request)
    {
        $request->validate([
            'order_id' => 'required|exists:orders,id',
        ]);

        $order = Order::findOrFail($request->order_id);

        // Check if there is already a pending shipment for this order
        $existing = Shipment::where('order_id', $order->id)
            ->whereIn('status', ['pending', 'processing'])
            ->first();

        if ($existing) {
            return response()->json([
                'message' => 'A shipment is already in progress or completed for this order.',
                'shipment' => $existing,
            ], 422);
        }

        // Create a pending shipment for this order
        $shipment = Shipment::create([
            'order_id' => $order->id,
            'status' => 'pending',
            'carrier' => 'MockFedEx',
        ]);

        // Dispatch to background queue worker for automatic retries and resilient processing
        ProcessShipment::dispatch($shipment->id);
        Cache::forget('dashboard.data');

        return response()->json([
            'message' => 'Shipment queued successfully.',
            'shipment' => $shipment,
        ]);
    }

    public function shipAll(Request $request)
    {
        // Find all active reservations
        $activeReservations = Reservation::where('status', 'active')->with('order')->get();

        $queuedCount = 0;
        $skippedCount = 0;
        foreach ($activeReservations as $reservation) {
            if (! $reservation->order) {
                $skippedCount++;
                Log::warning("Active reservation #{$reservation->id} has no order; cannot queue a shipment for it.");
            } else {
                // Ensure we don't have a pending shipment for this order already
                $existing = Shipment::where('order_id', $reservation->order->id)
                    ->whereIn('status', ['pending', 'processing'])
                    ->first();

                if (! $existing) {
                    $shipment = Shipment::create([
                        'order_id' => $reservation->order->id,
                        'status' => 'pending',
                        'carrier' => 'MockFedEx',
                    ]);

                    ProcessShipment::dispatch($shipment->id);
                    $queuedCount++;
                } else {
                    $skippedCount++;
                }
            }
        }

        Cache::forget('dashboard.data');

        return response()->json([
            'message' => "Successfully queued $queuedCount shipments.",
            'queued' => $queuedCount,
            'skipped' => $skippedCount,
        ]);
    }
}
