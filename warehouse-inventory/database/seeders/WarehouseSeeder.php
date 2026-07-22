<?php

namespace Database\Seeders;

use App\Models\Warehouse;
use Illuminate\Database\Seeder;

class WarehouseSeeder extends Seeder
{
    /**
     * Seed 3 warehouses for testing.
     */
    public function run(): void
    {
        Warehouse::factory(3)->create();
    }
}
