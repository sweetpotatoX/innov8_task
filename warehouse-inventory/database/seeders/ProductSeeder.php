<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    /**
     * Seed 10 products for testing.
     */
    public function run(): void
    {
        Product::factory(10)->create();
    }
}
