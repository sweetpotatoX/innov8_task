<?php

namespace App\Http\Controllers\Api;

use App\Contracts\InventoryServiceInterface;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class InventoryController extends Controller
{
    public function transfer(Request $request, InventoryServiceInterface $inventoryService)
    {
        $request->validate([
            'product_id' => 'required|integer',
            'from_warehouse_id' => 'required|integer',
            'to_warehouse_id' => 'required|integer|different:from_warehouse_id',
            'quantity' => 'required|integer|min:1',
        ]);

        $inventoryService->transferInventory(
            $request->product_id,
            $request->from_warehouse_id,
            $request->to_warehouse_id,
            $request->quantity
        );

        return response()->json([
            'message' => 'Inventory transferred successfully.',
        ]);
    }
}
