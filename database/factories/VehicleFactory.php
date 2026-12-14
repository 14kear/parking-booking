<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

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
