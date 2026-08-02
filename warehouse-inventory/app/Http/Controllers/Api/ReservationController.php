<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use App\Models\Order;
use App\Models\Reservation;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class ReservationController extends Controller
{
    protected InventoryService $inventoryService;

    public function __construct(InventoryService $inventoryService)
    {
        $this->inventoryService = $inventoryService;
    }

    public function store(Request $request)
    {
        $request->validate([
            'product_id' => 'required|exists:products,id',
            'warehouse_id' => 'required|exists:warehouses,id',
            'quantity' => 'required|integer|min:1',
        ]);

        // For demonstration, create a dummy order or use an existing one
        // In a real scenario, the user would check out a cart.
        $order = Order::create([
            'user_id' => $request->user()->id,
            'status' => 'pending',
        ]);

        try {
            $reservation = $this->inventoryService->reserveInventory(
                $request->product_id,
                $request->warehouse_id,
                $request->quantity,
                $order->id
            );

            return response()->json([
                'message' => 'Inventory reserved successfully',
                'reservation' => $reservation
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => $e->getMessage()
            ], 400);
        }
    }

    public function destroy(Request $request, $id)
    {
        $this->authorizeReservation($request, $id);

        try {
            $this->inventoryService->releaseReservation($id);
            return response()->json(['message' => 'Reservation released successfully']);
        } catch (\Exception $e) {
            return response()->json([
                'message' => $e->getMessage()
            ], 400);
        }
    }

    public function partialShip(Request $request, $id)
    {
        $request->validate([
            'quantity' => 'required|integer|min:1',
        ]);

        $this->authorizeReservation($request, $id);

        try {
            $this->inventoryService->partialShipment($id, $request->quantity);
            return response()->json(['message' => 'Partial shipment processed successfully.']);
        } catch (\Exception $e) {
            return response()->json([
                'message' => $e->getMessage()
            ], 400);
        }
    }

    /**
     * Ensure the reservation belongs to an order owned by the authenticated user.
     */
    private function authorizeReservation(Request $request, int|string $reservationId): void
    {
        $reservation = Reservation::with('order')->findOrFail($reservationId);

        if (! $reservation->order || $reservation->order->user_id !== $request->user()->id) {
            throw new AccessDeniedHttpException('This reservation does not belong to you.');
        }
    }
}
