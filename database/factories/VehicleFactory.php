<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Vehicle> */
class VehicleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(), 'plate' => fake()->unique()->numerify('A###AA###'),
            'brand' => 'Toyota', 'model' => 'Corolla', 'accessibility_status' => 'none',
        ];
    }
}
