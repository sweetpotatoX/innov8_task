<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Seeder;

class OrderSeeder extends Seeder
{
    /**
     * Seed 5 orders: 3 with registered users, 2 guest orders.
     */
    public function run(): void
    {
        $users = User::all();

        // 3 orders with existing users (cycle through available users)
        for ($i = 0; $i < 3; $i++) {
            Order::factory()->create([
                'user_id' => $users[$i % $users->count()]->id,
            ]);
        }

        // 2 guest orders
        Order::factory(2)->guest()->create();
    }
}
