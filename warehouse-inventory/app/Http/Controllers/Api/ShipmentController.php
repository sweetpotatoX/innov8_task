<?php

namespace App\Http\Controllers\Api;

use App\Actions\MarkShipmentDeliveredAction;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Shipment;
use App\Jobs\ProcessShipment;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class ShipmentController extends Controller
{
    public function store(Request $request)
    {
        $request->validate([
            'order_id' => 'required|exists:orders,id'
        ]);

        $order = Order::findOrFail($request->order_id);

        if ($order->user_id !== $request->user()->id) {
            throw new AccessDeniedHttpException('This order does not belong to you.');
        }

        // Check if there is already a pending shipment for this order
        $existing = Shipment::where('order_id', $order->id)
            ->whereIn('status', ['pending', 'processing'])
            ->first();

        if ($existing) {
            return response()->json([
                'message' => 'A shipment is already in progress or completed for this order.',
                'shipment' => $existing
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
        \Illuminate\Support\Facades\Cache::forget('dashboard.data');

        return response()->json([
            'message' => 'Shipment queued successfully.',
            'shipment' => $shipment
        ]);
    }

    /**
     * Mark one of the authenticated user's own shipments as delivered (delivery simulation for the UI).
     */
    public function markDelivered(Request $request, int $id, MarkShipmentDeliveredAction $markDelivered)
    {
        $shipment = Shipment::with('order')->findOrFail($id);

        if (! $shipment->order || $shipment->order->user_id !== $request->user()->id) {
            throw new AccessDeniedHttpException('This shipment does not belong to you.');
        }

        $result = $markDelivered->execute($shipment->id);

        return response()->json([
            'message' => $result['duplicate']
                ? 'Duplicate delivery confirmation. Shipment was already marked as delivered.'
                : 'Shipment successfully marked as delivered.',
            'shipment' => $result['shipment'],
        ]);
    }

    public function shipAll(Request $request)
    {
        // Find all active reservations
        $activeReservations = \App\Models\Reservation::where('status', 'active')
            ->whereHas('order', fn ($query) => $query->where('user_id', $request->user()->id))
            ->with('order')
            ->get();
        
        $queuedCount = 0;
        foreach ($activeReservations as $reservation) {
            if ($reservation->order) {
                // Ensure we don't have a pending shipment for this order already
                $existing = Shipment::where('order_id', $reservation->order->id)
                    ->whereIn('status', ['pending', 'processing'])
                    ->first();
                    
                if (!$existing) {
                    $shipment = Shipment::create([
                        'order_id' => $reservation->order->id,
                        'status' => 'pending',
                        'carrier' => 'MockFedEx',
                    ]);

                    ProcessShipment::dispatch($shipment->id);
                    $queuedCount++;
                }
            }
        }

        \Illuminate\Support\Facades\Cache::forget('dashboard.data');

        return response()->json([
            'message' => "Successfully queued $queuedCount shipments."
        ]);
    }
}
