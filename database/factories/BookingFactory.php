<?php

namespace Database\Factories;

use App\Models\Booking;
use App\Models\ParkingSpace;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Booking> */
class BookingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'user_id' => fn (array $data) => Vehicle::findOrFail($data['vehicle_id'])->user_id,
            'plate_snapshot' => fn (array $data) => Vehicle::findOrFail($data['vehicle_id'])->plate,
            'parking_space_id' => ParkingSpace::factory(),
            'starts_at' => now()->addDay()->startOfHour(), 'ends_at' => now()->addDay()->startOfHour()->addHour(),
            'hourly_rate' => '120.00', 'total_price' => '120.00', 'status' => 'confirmed',
            'request_token' => (string) Str::uuid(), 'request_fingerprint' => hash('sha256', Str::random()), 'version' => 1,
        ];
    }
}
