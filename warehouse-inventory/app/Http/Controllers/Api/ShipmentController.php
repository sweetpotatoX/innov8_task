<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessShipment;
use App\Models\Order;
use App\Models\Reservation;
use App\Models\Shipment;
use App\Support\DashboardCache;
use Illuminate\Http\Request;

class ShipmentController extends Controller
{
    public function store(Request $request)
    {
        $request->validate([
            'order_id' => 'required|exists:orders,id'
        ]);

        $order = Order::findOrFail($request->order_id);

        $shipment = $this->queueShipmentForOrder($order->id);

        if ($shipment === null) {
            return response()->json([
                'message' => 'A shipment is already in progress or completed for this order.',
                'shipment' => Shipment::pendingForOrder($order->id)->first(),
            ], 422);
        }

        DashboardCache::flush();

        return response()->json([
            'message' => 'Shipment queued successfully.',
            'shipment' => $shipment
        ]);
    }

    public function shipAll(Request $request)
    {
        // Find all active reservations
        $activeReservations = Reservation::where('status', 'active')->with('order')->get();

        $queuedCount = 0;
        foreach ($activeReservations as $reservation) {
            if ($reservation->order && $this->queueShipmentForOrder($reservation->order->id) !== null) {
                $queuedCount++;
            }
        }

        DashboardCache::flush();

        return response()->json([
            'message' => "Successfully queued $queuedCount shipments."
        ]);
    }

    /**
     * Create and dispatch a pending shipment for an order, unless one is already in flight.
     *
     * Returns the newly created shipment, or null when a pending/processing shipment already exists.
     */
    private function queueShipmentForOrder(int $orderId): ?Shipment
    {
        if (Shipment::pendingForOrder($orderId)->exists()) {
            return null;
        }

        $shipment = Shipment::create([
            'order_id' => $orderId,
            'status' => 'pending',
            'carrier' => 'MockFedEx',
        ]);

        // Dispatch to background queue worker for automatic retries and resilient processing
        ProcessShipment::dispatch($shipment->id);

        return $shipment;
    }
}
