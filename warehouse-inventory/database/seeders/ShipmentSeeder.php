<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\Shipment;
use Illuminate\Database\Seeder;

class ShipmentSeeder extends Seeder
{
    /**
     * Seed 2 shipments for testing (1 pending, 1 shipped).
     */
    public function run(): void
    {
        // Get orders that don't have shipments yet
        $orders = Order::doesntHave('shipments')->take(2)->get();

        if ($orders->count() > 0) {
            Shipment::factory()->create([
                'order_id' => $orders->first()->id,
            ]);
        }

        if ($orders->count() > 1) {
            Shipment::factory()->shipped()->create([
                'order_id' => $orders->last()->id,
            ]);
        }
    }
}
