<?php

namespace Database\Seeders;

use App\Models\Parking;
use Illuminate\Database\Seeder;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $examples = [
            ['name' => 'У парка', 'address' => 'ул. Парковая, 10', 'type' => 'outdoor', 'rate' => '80.00'],
            ['name' => 'Подземная Центральная', 'address' => 'Центральная площадь, 1', 'type' => 'underground', 'rate' => '150.00'],
            ['name' => 'Многоуровневая Северная', 'address' => 'Северный проспект, 25', 'type' => 'multilevel', 'rate' => '100.00'],
        ];
        foreach ($examples as $example) {
            $parking = Parking::firstOrCreate(
                ['name' => $example['name'], 'address' => $example['address']],
                ['type' => $example['type'], 'is_active' => true],
            );
            for ($number = 1; $number <= 12; $number++) {
                $floor = match ($parking->type) {
                    'underground' => -1, 'multilevel' => $number <= 6 ? 1 : 2, default => 0,
                };
                $parking->spaces()->firstOrCreate(['number' => sprintf('A%02d', $number)], [
                    'floor' => $floor, 'hourly_rate' => $example['rate'],
                    'is_accessible' => $number <= 2, 'is_active' => true,
                ]);
            }
        }
    }
}
