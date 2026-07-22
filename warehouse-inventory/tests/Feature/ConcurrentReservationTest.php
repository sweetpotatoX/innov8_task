<?php

use App\Actions\ReserveInventoryAction;
use App\Exceptions\InsufficientInventoryException;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\Warehouse;

/**
 * CONCURRENT RESERVATIONS TEST
 *
 * True multi-threaded concurrency is not possible in a single PHP PHPUnit process.
 * This test instead simulates the concurrency scenario in a controlled, sequential way
 * that validates the correctness guarantee: only one reservation succeeds when
 * multiple requests compete for the same limited stock.
 *
 * HOW TO VALIDATE REAL CONCURRENCY:
 * ----------------------------------
 * For a true concurrency stress test, you should run this via shell with parallel processes.
 * See the README section "Concurrency Stress Testing" for details.
 *
 * What these tests DO prove:
 * - The state machine is correct: you cannot over-reserve via sequential calls.
 * - The lock + transaction logic produces the correct final state.
 * - Rolling back on failure leaves the database clean.
 */

// ──────────────────────────────────────────────
//  SIMULATED CONCURRENCY
// ──────────────────────────────────────────────

it('prevents the second reservation from succeeding when stock is exhausted', function () {
    $product   = Product::factory()->create();
    $warehouse = Warehouse::factory()->create();
    $inventory = Inventory::factory()->create([
        'product_id'        => $product->id,
        'warehouse_id'      => $warehouse->id,
        'total_quantity'    => 10,
        'reserved_quantity' => 0,
    ]);
    $order1 = Order::factory()->create();
    $order2 = Order::factory()->create();

    $action = app(ReserveInventoryAction::class);

    // First request: reserves all 10 — should succeed
    $reservation1 = $action->execute($product->id, $warehouse->id, 10, $order1->id);
    expect($reservation1->status)->toBe('active');

    // Second request: tries to reserve 1 more — should fail since available=0 now
    $action->execute($product->id, $warehouse->id, 1, $order2->id);
})->throws(InsufficientInventoryException::class);

it('rolls back the transaction on failure — no reservation record created', function () {
    $product   = Product::factory()->create();
    $warehouse = Warehouse::factory()->create();
    Inventory::factory()->create([
        'product_id'        => $product->id,
        'warehouse_id'      => $warehouse->id,
        'total_quantity'    => 5,
        'reserved_quantity' => 5, // available=0
    ]);
    $order = Order::factory()->create();

    try {
        app(ReserveInventoryAction::class)->execute($product->id, $warehouse->id, 1, $order->id);
    } catch (InsufficientInventoryException) {
        // expected
    }

    // No reservation record should have been written to the DB
    expect(Reservation::count())->toBe(0);
});

it('two sequential requests for half the stock both succeed', function () {
    $product   = Product::factory()->create();
    $warehouse = Warehouse::factory()->create();
    $inventory = Inventory::factory()->create([
        'product_id'        => $product->id,
        'warehouse_id'      => $warehouse->id,
        'total_quantity'    => 100,
        'reserved_quantity' => 0,
    ]);
    $order1 = Order::factory()->create();
    $order2 = Order::factory()->create();

    $action = app(ReserveInventoryAction::class);

    // Both should succeed — each takes exactly half the available stock
    $r1 = $action->execute($product->id, $warehouse->id, 50, $order1->id);
    $r2 = $action->execute($product->id, $warehouse->id, 50, $order2->id);

    $inventory->refresh();

    expect($r1->status)->toBe('active')
        ->and($r2->status)->toBe('active')
        ->and($inventory->reserved_quantity)->toBe(100)
        ->and($inventory->availableQuantity)->toBe(0);
});

it('third request fails after two sequential requests exhaust available stock', function () {
    $product   = Product::factory()->create();
    $warehouse = Warehouse::factory()->create();
    Inventory::factory()->create([
        'product_id'        => $product->id,
        'warehouse_id'      => $warehouse->id,
        'total_quantity'    => 100,
        'reserved_quantity' => 0,
    ]);

    $action = app(ReserveInventoryAction::class);
    $order1 = Order::factory()->create();
    $order2 = Order::factory()->create();
    $order3 = Order::factory()->create();

    $action->execute($product->id, $warehouse->id, 60, $order1->id);
    $action->execute($product->id, $warehouse->id, 40, $order2->id); // uses last 40

    // Third attempt: 0 available, should throw
    $action->execute($product->id, $warehouse->id, 1, $order3->id);
})->throws(InsufficientInventoryException::class);

/**
 * NOTE: TRUE CONCURRENCY TESTING
 *
 * To genuinely test that the pessimistic lock prevents race conditions
 * under real concurrent load, run the following from your terminal:
 *
 *   php artisan tinker --execute="
 *       $ids = [];
 *       for (\$i = 0; \$i < 10; \$i++) {
 *           \$ids[] = dispatch(new App\Jobs\ReserveInventoryJob(productId: 1, warehouseId: 1, qty: 5, orderId: \$i));
 *       }
 *   "
 *
 * Or use a concurrent HTTP stress tool like Apache Bench against an API endpoint:
 *
 *   ab -n 50 -c 10 -T 'application/json' -p payload.json http://localhost/api/reservations
 *
 * The expected outcome: total reserved_quantity never exceeds total_quantity.
 * Any requests beyond available stock receive a 422 (InsufficientInventoryException).
 */
