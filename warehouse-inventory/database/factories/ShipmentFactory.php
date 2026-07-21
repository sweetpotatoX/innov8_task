<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\Shipment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Shipment>
 */
class ShipmentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'tracking_number' => null,
            'carrier' => null,
            'status' => 'pending',
            'shipped_at' => null,
            'delivered_at' => null,
        ];
    }

    /**
     * Mark the shipment as shipped with tracking info.
     */
    public function shipped(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'shipped',
            'tracking_number' => strtoupper(fake()->bothify('TRK-########-??')),
            'carrier' => fake()->randomElement(['FedEx', 'UPS', 'DHL', 'USPS']),
            'shipped_at' => now(),
        ]);
    }

    /**
     * Mark the shipment as delivered.
     */
    public function delivered(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'delivered',
            'tracking_number' => strtoupper(fake()->bothify('TRK-########-??')),
            'carrier' => fake()->randomElement(['FedEx', 'UPS', 'DHL', 'USPS']),
            'shipped_at' => now()->subDays(3),
            'delivered_at' => now(),
        ]);
    }
}
