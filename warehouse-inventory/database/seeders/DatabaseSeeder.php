<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Product;
use App\Models\Warehouse;
use App\Models\Inventory;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Seed Admin User
        \App\Models\User::firstOrCreate(
            ['email' => 'admin@innov8.test'],
            [
                'name' => 'Admin User',
                'password' => \Illuminate\Support\Facades\Hash::make('password'),
            ]
        );

        $warehouse1 = Warehouse::create([
            'name' => 'Central Distribution Hub (New York)',
            'code' => 'WH-NYC'
        ]);

        $warehouse2 = Warehouse::create([
            'name' => 'West Coast Fulfillment (California)',
            'code' => 'WH-LAX'
        ]);

        $warehouse3 = Warehouse::create([
            'name' => 'Midwest Logistics Center (Chicago)',
            'code' => 'WH-ORD'
        ]);

        $productsData = [
            ['name' => 'Quantum Processor X1', 'sku' => 'QPX1-001', 'description' => 'Next-gen computing core.', 'price' => 499.99],
            ['name' => 'Neural Link Module', 'sku' => 'NLM-204', 'description' => 'Advanced neural interface.', 'price' => 1299.00],
            ['name' => 'Holographic Display', 'sku' => 'HD-1080', 'description' => '3D projection unit.', 'price' => 899.50],
            ['name' => 'Mecha Servo Actuator', 'sku' => 'MSA-99X', 'description' => 'High-torque robotic joint.', 'price' => 45.00],
            ['name' => 'Cybernetic Arm Joint', 'sku' => 'CAJ-770', 'description' => 'Titanium reinforced robotic limb component.', 'price' => 320.00],
            ['name' => 'Optic Fiber Sensor', 'sku' => 'OFS-500', 'description' => 'Ultra precision photonic sensor array.', 'price' => 150.00],
        ];

        $createdProducts = [];
        foreach ($productsData as $pData) {
            $product = Product::create($pData);
            $createdProducts[] = $product;

            Inventory::create([
                'product_id' => $product->id,
                'warehouse_id' => $warehouse1->id,
                'total_quantity' => rand(80, 200),
                'reserved_quantity' => 0,
            ]);

            Inventory::create([
                'product_id' => $product->id,
                'warehouse_id' => $warehouse2->id,
                'total_quantity' => rand(30, 100),
                'reserved_quantity' => 0,
            ]);

            Inventory::create([
                'product_id' => $product->id,
                'warehouse_id' => $warehouse3->id,
                'total_quantity' => rand(25, 80),
                'reserved_quantity' => 0,
            ]);
        }

        // Seed Orders & Reservations
        $reserveAction = app(\App\Actions\ReserveInventoryAction::class);
        
        $order1 = \App\Models\Order::create(['user_id' => 1, 'notes' => 'Order for TechCorp Global', 'status' => 'pending']);
        $reserveAction->execute($createdProducts[0]->id, $warehouse1->id, 5, $order1->id);

        $order2 = \App\Models\Order::create(['user_id' => 1, 'notes' => 'Order for AeroSpace Labs', 'status' => 'pending']);
        $reserveAction->execute($createdProducts[1]->id, $warehouse2->id, 2, $order2->id);

        $order3 = \App\Models\Order::create(['user_id' => 1, 'notes' => 'Order for Robotics Unlimited', 'status' => 'pending']);
        $reserveAction->execute($createdProducts[3]->id, $warehouse1->id, 10, $order3->id);

        // Seed a Processed Shipment
        $order4 = \App\Models\Order::create(['user_id' => 1, 'notes' => 'Order for CyberDyne Systems', 'status' => 'shipped']);
        \App\Models\Shipment::create([
            'order_id' => $order4->id,
            'status' => 'shipped',
            'carrier' => 'FedEx Express',
            'tracking_number' => 'FEDEX-TRK-' . rand(10000, 99999)
        ]);
    }
}
