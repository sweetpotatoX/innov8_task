<?php

namespace Database\Seeders;

use App\Models\Inventory;
use App\Models\Order;
use App\Models\Reservation;
use Illuminate\Database\Seeder;

class ReservationSeeder extends Seeder
{
    /**
     * Seed active reservations for the first 3 orders.
     * Each reservation atomically updates inventory.reserved_quantity
     * to keep the seeded data consistent.
     */
    public function run(): void
    {
        $orders = Order::take(3)->get();
        $inventories = Inventory::all();

        foreach ($orders as $order) {
            // Each order gets 1–2 reservations against random inventory records
            $count = fake()->numberBetween(1, 2);

            for ($i = 0; $i < $count; $i++) {
                $inventory = $inventories->random();
                $available = $inventory->total_quantity - $inventory->reserved_quantity;

                // Only reserve if enough stock is available
                $maxReserve = min($available, 20);
                if ($maxReserve < 1) {
                    continue;
                }

                $quantity = fake()->numberBetween(1, $maxReserve);

                Reservation::factory()->create([
                    'product_id' => $inventory->product_id,
                    'warehouse_id' => $inventory->warehouse_id,
                    'order_id' => $order->id,
                    'quantity' => $quantity,
                    'status' => 'active',
                    'expires_at' => now()->addHours(fake()->numberBetween(1, 24)),
                ]);

                // Keep inventory.reserved_quantity consistent
                $inventory->increment('reserved_quantity', $quantity);
            }
        }
    }
}
