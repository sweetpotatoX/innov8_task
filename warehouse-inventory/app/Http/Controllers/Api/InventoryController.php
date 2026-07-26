<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Contracts\InventoryServiceInterface;

class InventoryController extends Controller
{
    public function transfer(Request $request, InventoryServiceInterface $inventoryService)
    {
        $request->validate([
            'product_id' => 'required|integer',
            'from_warehouse_id' => 'required|integer',
            'to_warehouse_id' => 'required|integer',
            'quantity' => 'required|integer|min:1'
        ]);

        try {
            $inventoryService->transferInventory(
                $request->product_id,
                $request->from_warehouse_id,
                $request->to_warehouse_id,
                $request->quantity
            );

            return response()->json([
                'message' => 'Inventory transferred successfully.'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => $e->getMessage()
            ], 400);
        }
    }
}
