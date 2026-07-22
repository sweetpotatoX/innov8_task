<?php

namespace Database\Factories;

use App\Models\Inventory;
use App\Models\InventoryMovement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InventoryMovement>
 */
class InventoryMovementFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'inventory_id' => Inventory::factory(),
            'movement_type' => 'adjust',
            'quantity' => fake()->numberBetween(1, 50),
            'reference_type' => null,
            'reference_id' => null,
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
