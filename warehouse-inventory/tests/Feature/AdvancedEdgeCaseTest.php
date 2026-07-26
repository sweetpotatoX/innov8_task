<?php

use App\Actions\ReserveInventoryAction;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;

// ──────────────────────────────────────────────
//  HELPERS
// ──────────────────────────────────────────────

function makeInventoryForEdgeCase(int $total = 100, int $reserved = 0): array
{
    $product   = Product::factory()->create();
    $warehouse = Warehouse::factory()->create();
    $inventory = Inventory::factory()->create([
        'product_id'         => $product->id,
        'warehouse_id'       => $warehouse->id,
        'total_quantity'     => $total,
        'reserved_quantity'  => $reserved,
    ]);
    $order = Order::factory()->create();

    return compact('inventory', 'order', 'product', 'warehouse');
}

// ──────────────────────────────────────────────
//  TESTS (INV-EDG-002)
// ──────────────────────────────────────────────

it('INV-EDG-002: rolls back inventory reservation if a downstream process fails', function () {
    ['inventory' => $inventory, 'order' => $order] = makeInventoryForEdgeCase(100, 0);
    
    $action = app(ReserveInventoryAction::class);
    
    try {
        DB::transaction(function () use ($action, $inventory, $order) {
            // 1. Reserve inventory (simulate checkout step 1)
            $action->execute($inventory->product_id, $inventory->warehouse_id, 10, $order->id);
            
            // 2. Simulate payment gateway timeout (checkout step 2)
            throw new \Exception('Payment Gateway Timeout');
        });
    } catch (\Exception $e) {
        expect($e->getMessage())->toBe('Payment Gateway Timeout');
    }
        
    // Verify State: DB transaction rolled back, reservation does not exist
    $this->assertDatabaseCount('reservations', 0);
    
    // Verify State: Stock was returned (never committed)
    $inventory->refresh();
    expect($inventory->reserved_quantity)->toBe(0);
});
