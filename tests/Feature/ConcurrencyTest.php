<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ParkingSpace;
use App\Models\Vehicle;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ConcurrencyTest extends TestCase
{
    public function test_two_simultaneous_requests_cannot_reserve_the_same_space(): void
    {
        $space = ParkingSpace::factory()->create();
        $vehicles = Vehicle::factory()->count(2)->create();
        $others = ParkingSpace::factory()->count(2)->for($space->parking)->create();
        $directory = sys_get_temp_dir().'/parking-race-'.bin2hex(random_bytes(8));
        mkdir($directory, 0700);
        $processes = [];
        $database = config('database.connections.pgsql');
        $environment = [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'pgsql',
            'DB_DATABASE' => 'parking_test',
            'DB_URL' => '',
            'DB_HOST' => $database['host'],
            'DB_PORT' => (string) $database['port'],
            'DB_USERNAME' => $database['username'],
            'DB_PASSWORD' => $database['password'],
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
        ];
        try {
            foreach ($vehicles as $i => $vehicle) {
                file_put_contents(
                    $directory.'/'.$i.'.json',
                    json_encode([
                        'user_id' => $vehicle->user_id,
                        'booking' => $this->bookingData($space, $vehicle) + [
                            'spaces' => [$others[$i]->id, $space->id],
                        ],
                    ]),
                );
                $process = new Process(
                    [
                        PHP_BINARY,
                        base_path('tests/Support/booking-worker.php'),
                        $directory.'/'.$i.'.json',
                        $directory.'/'.$i.'.ready',
                        $directory.'/start',
                    ],
                    base_path(),
                    $environment,
                );
                $process->setTimeout(15);
                $process->start();
                $processes[] = $process;
            }
            $deadline = microtime(true) + 10;
            while (! file_exists($directory.'/0.ready') || ! file_exists($directory.'/1.ready')) {
                if (microtime(true) > $deadline) {
                    $this->fail(
                        'Workers не запустились: '.
                            implode(' ', array_map(fn ($process) => $process->getErrorOutput(), $processes)),
                    );
                }
                usleep(10000);
            }
            file_put_contents($directory.'/start', 'go');
            $outcomes = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
                $outcomes[] = trim($process->getOutput());
            }
            sort($outcomes);
            $this->assertSame(['held', 'rejected'], $outcomes);
            $this->assertDatabaseCount('reservations', 1);
            $this->assertDatabaseCount('bookings', 2);
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
            File::deleteDirectory($directory);
        }
    }

    public function test_database_itself_rejects_space_overlap_even_without_service(): void
    {
        $booking = Booking::factory()->create();
        try {
            Booking::factory()->create(['parking_space_id' => $booking->parking_space_id]);
            $this->fail('База разрешила пересекающиеся брони места');
        } catch (QueryException $error) {
            $this->assertSame('23P01', $error->getCode());
        }
        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_database_itself_rejects_vehicle_overlap_even_on_another_parking(): void
    {
        $booking = Booking::factory()->create();
        try {
            Booking::factory()->create(['vehicle_id' => $booking->vehicle_id]);
            $this->fail('База разрешила пересекающиеся брони автомобиля');
        } catch (QueryException $error) {
            $this->assertSame('23P01', $error->getCode());
        }
        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_database_rejects_mismatched_vehicle_owner_and_short_duration(): void
    {
        $vehicle = Vehicle::factory()->create();
        $other = Vehicle::factory()->create();
        try {
            Booking::factory()->create(['vehicle_id' => $vehicle->id, 'user_id' => $other->user_id]);
            $this->fail('База разрешила подмену владельца');
        } catch (QueryException $error) {
            $this->assertSame('23503', $error->getCode());
        }
        try {
            Booking::factory()->create(['starts_at' => now(), 'ends_at' => now()->addMinutes(29)]);
            $this->fail('База разрешила слишком короткую бронь');
        } catch (QueryException $error) {
            $this->assertSame('23514', $error->getCode());
        }
    }
}
