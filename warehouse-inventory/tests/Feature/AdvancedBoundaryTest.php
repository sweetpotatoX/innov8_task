<?php

use App\Actions\ReserveInventoryAction;
use App\Exceptions\InsufficientInventoryException;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\Warehouse;

// ──────────────────────────────────────────────
//  HELPERS
// ──────────────────────────────────────────────

function makeInventoryForBoundary(int $total = 100, int $reserved = 0): array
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
//  TESTS (INV-NEG-001 & INV-NEG-002)
// ──────────────────────────────────────────────

it('INV-NEG-001: fails to reserve zero or negative quantities', function () {
    ['inventory' => $inventory, 'order' => $order] = makeInventoryForBoundary(100, 0);
    
    $action = app(ReserveInventoryAction::class);
    
    // Attempting to pass negative quantity
    expect(fn() => $action->execute($inventory->product_id, $inventory->warehouse_id, -5, $order->id))
        ->toThrow(\InvalidArgumentException::class, 'Quantity must be greater than zero.');
        
    // Attempting to pass zero
    expect(fn() => $action->execute($inventory->product_id, $inventory->warehouse_id, 0, $order->id))
        ->toThrow(\InvalidArgumentException::class, 'Quantity must be greater than zero.');
});

it('INV-NEG-002: rolls back completely when reserving more than available stock', function () {
    // Setup 50 available stock
    ['inventory' => $inventory, 'order' => $order] = makeInventoryForBoundary(50, 0);
    
    $action = app(ReserveInventoryAction::class);
    
    // Input Data: Request 5000 (exceeds ATS of 50)
    expect(fn() => $action->execute($inventory->product_id, $inventory->warehouse_id, 5000, $order->id))
        ->toThrow(InsufficientInventoryException::class);
        
    // Verify State: Stock was not deducted
    $inventory->refresh();
    expect($inventory->reserved_quantity)->toBe(0);
});
