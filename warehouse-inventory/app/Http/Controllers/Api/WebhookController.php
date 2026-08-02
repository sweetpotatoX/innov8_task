<?php

namespace App\Http\Controllers\Api;

use App\Actions\MarkShipmentDeliveredAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    /**
     * Handle incoming delivery confirmations from the carrier (e.g. FedEx / DHL webhook).
     *
     * The request is authenticated with an HMAC-SHA256 signature over the raw body and
     * processed idempotently so duplicate callbacks are safe.
     */
    public function handleDelivery(Request $request, MarkShipmentDeliveredAction $markDelivered)
    {
        if (! $this->hasValidSignature($request)) {
            Log::warning('Rejected shipping webhook with invalid or missing signature.');

            return response()->json(['message' => 'Invalid signature'], 401);
        }

        $request->validate([
            'shipment_id' => 'required|integer',
            'tracking_number' => 'required|string',
            'status' => 'required|string',
        ]);

        try {
            $result = $markDelivered->execute(
                (int) $request->input('shipment_id'),
                $request->input('tracking_number'),
            );
        } catch (\Exception $e) {
            Log::error('Webhook error: '.$e->getMessage());

            return response()->json(['message' => 'Internal Server Error'], 500);
        }

        if (! $result['shipment']) {
            return response()->json(['message' => 'Shipment not found'], 404);
        }

        if ($result['duplicate']) {
            // Return 200 so the carrier doesn't retry
            return response()->json([
                'message' => 'Duplicate webhook received. Shipment was already marked as delivered.',
                'shipment' => $result['shipment'],
            ]);
        }

        return response()->json([
            'message' => 'Shipment successfully marked as delivered.',
            'shipment' => $result['shipment'],
        ]);
    }

    /**
     * Verify the HMAC-SHA256 signature the carrier sends over the raw request body.
     */
    private function hasValidSignature(Request $request): bool
    {
        $secret = config('services.shipping.webhook_secret');

        if (blank($secret)) {
            Log::error('SHIPPING_WEBHOOK_SECRET is not configured; rejecting webhook.');

            return false;
        }

        $provided = (string) $request->header('X-Signature');

        if ($provided === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $request->getContent(), $secret), $provided);
    }
}
