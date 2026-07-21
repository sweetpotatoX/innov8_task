<?php

namespace Database\Factories;

use App\Models\Reservation;
use App\Models\ReservationHistory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReservationHistory>
 */
class ReservationHistoryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reservation_id' => Reservation::factory(),
            'old_status' => null,
            'new_status' => 'active',
            'changed_by' => null,
            'reason' => null,
            'changed_at' => now(),
        ];
    }
}
