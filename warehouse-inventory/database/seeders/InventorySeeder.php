<?php

namespace Database\Seeders;

use App\Models\Inventory;
use App\Models\Product;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;

class InventorySeeder extends Seeder
{
    /**
     * Seed inventory records: one per product per warehouse (30 total).
     * Each record gets a random total_quantity with zero reserved.
     */
    public function run(): void
    {
        $products = Product::all();
        $warehouses = Warehouse::all();

        foreach ($warehouses as $warehouse) {
            foreach ($products as $product) {
                Inventory::factory()->create([
                    'product_id' => $product->id,
                    'warehouse_id' => $warehouse->id,
                    'total_quantity' => fake()->numberBetween(50, 500),
                    'reserved_quantity' => 0,
                ]);
            }
        }
    }
}
