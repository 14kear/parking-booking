<?php

namespace Tests;

use App\Models\ParkingSpace;
use App\Models\Vehicle;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // createApplication() уже проверил имя отдельной тестовой базы.
        $this->artisan('migrate:fresh')->assertSuccessful();
    }

    public function createApplication(): Application
    {
        $app = parent::createApplication();
        if (! $app->environment('testing') || config('database.default') !== 'pgsql'
            || $app['db']->connection()->getDatabaseName() !== 'parking_test') {
            throw new \RuntimeException('Тесты разрешены только в отдельной базе parking_test');
        }

        return $app;
    }

    protected function bookingData(ParkingSpace $space, Vehicle $vehicle, int $minutes = 60): array
    {
        $start = now(config('parking.timezone'))->addDay()->startOfHour();

        return [
            'parking_space_id' => $space->id, 'vehicle_id' => $vehicle->id,
            'starts_at' => $start->format('Y-m-d\TH:i'),
            'ends_at' => $start->copy()->addMinutes($minutes)->format('Y-m-d\TH:i'),
            'request_token' => (string) Str::uuid(),
        ];
    }
}
