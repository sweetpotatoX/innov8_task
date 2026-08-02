<?php

use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\Shipment;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    Cache::forget('dashboard.data');
    $this->actingAs(User::factory()->create());
});

it('returns products with their inventories, active reservations and shipments', function () {
    $product = Product::factory()->create();
    $warehouse = Warehouse::factory()->create();
    Inventory::factory()->create([
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
        'total_quantity' => 200,
        'reserved_quantity' => 20,
    ]);
    $order = Order::factory()->create();
    Reservation::factory()->create([
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
        'order_id' => $order->id,
        'status' => 'active',
    ]);
    Reservation::factory()->released()->create([
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
        'order_id' => $order->id,
    ]);
    $shipment = Shipment::factory()->create(['order_id' => $order->id]);

    $response = $this->getJson('/api/dashboard')->assertSuccessful();

    expect($response->json('products.0.id'))->toBe($product->id)
        ->and($response->json('products.0.inventories.0.warehouse.id'))->toBe($warehouse->id)
        ->and($response->json('products.0.reservations'))->toHaveCount(1)
        ->and($response->json('shipments.0.id'))->toBe($shipment->id);
});

it('reports product, active reservation and low stock counts as kpis', function () {
    $lowStockProduct = Product::factory()->create();
    $healthyProduct = Product::factory()->create();
    $warehouse = Warehouse::factory()->create();

    // available = 10 → counted as low stock (< 50)
    Inventory::factory()->create([
        'product_id' => $lowStockProduct->id,
        'warehouse_id' => $warehouse->id,
        'total_quantity' => 40,
        'reserved_quantity' => 30,
    ]);
    // available = 100 → healthy
    Inventory::factory()->create([
        'product_id' => $healthyProduct->id,
        'warehouse_id' => $warehouse->id,
        'total_quantity' => 100,
        'reserved_quantity' => 0,
    ]);

    Reservation::factory()->create([
        'product_id' => $lowStockProduct->id,
        'warehouse_id' => $warehouse->id,
        'status' => 'active',
    ]);
    Reservation::factory()->expired()->create([
        'product_id' => $lowStockProduct->id,
        'warehouse_id' => $warehouse->id,
    ]);

    $this->getJson('/api/dashboard')
        ->assertSuccessful()
        ->assertJsonPath('kpis.total_products', 2)
        ->assertJsonPath('kpis.active_reservations', 1)
        ->assertJsonPath('kpis.low_stock_alerts', 1);
});

it('serves the cached payload on subsequent requests', function () {
    Product::factory()->create();

    $this->getJson('/api/dashboard')->assertSuccessful()->assertJsonPath('kpis.total_products', 1);

    Product::factory()->create();

    $this->getJson('/api/dashboard')->assertSuccessful()->assertJsonPath('kpis.total_products', 1);

    Cache::forget('dashboard.data');

    $this->getJson('/api/dashboard')->assertSuccessful()->assertJsonPath('kpis.total_products', 2);
});
