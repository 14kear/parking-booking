<?php

namespace Database\Factories;

use App\Models\Parking;
use Illuminate\Database\Eloquent\Factories\Factory;

class ParkingSpaceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'parking_id' => Parking::factory(), 'number' => fake()->unique()->numerify('A-####'),
            'floor' => 0, 'hourly_rate' => '120.00', 'is_active' => true, 'is_accessible' => false,
        ];
    }
}
