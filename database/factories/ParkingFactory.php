<?php

namespace Database\Factories;

use App\Models\Parking;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Parking> */
class ParkingFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => fake()->company(), 'address' => fake()->address(), 'type' => 'outdoor', 'is_active' => true];
    }
}
