<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\InventoryService;
use Illuminate\Http\Request;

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

        $reservation = $this->inventoryService->reserveInventory(
            $request->product_id,
            $request->warehouse_id,
            $request->quantity,
            $order->id
        );

        return response()->json([
            'message' => 'Inventory reserved successfully',
            'reservation' => $reservation,
        ]);
    }

    public function destroy($id)
    {
        $this->inventoryService->releaseReservation($id);

        return response()->json(['message' => 'Reservation released successfully']);
    }

    public function partialShip(Request $request, $id)
    {
        $request->validate([
            'quantity' => 'required|integer|min:1',
        ]);

        $this->inventoryService->partialShipment($id, $request->quantity);

        return response()->json(['message' => 'Partial shipment processed successfully.']);
    }
}
