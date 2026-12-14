<?php

namespace Tests\Feature;

use App\Livewire\BookingForm;
use App\Livewire\ParkingMap;
use App\Models\Booking;
use App\Models\ParkingSpace;
use App\Models\User;
use App\Models\Vehicle;
use Livewire\Livewire;
use Tests\TestCase;

class BookingFormTest extends TestCase
{
    public function test_form_reacts_to_dates_and_hides_occupied_and_restricted_spaces(): void
    {
        $vehicle = Vehicle::factory()->create();
        $space = ParkingSpace::factory()->create(['number' => 'FREE']);
        $accessible = ParkingSpace::factory()->create([
            'parking_id' => $space->parking_id,
            'number' => 'ACCESS',
            'is_accessible' => true,
        ]);
        $busy = ParkingSpace::factory()->create(['parking_id' => $space->parking_id, 'number' => 'BUSY']);
        $otherVehicle = Vehicle::factory()->create();
        Booking::factory()->create(['parking_space_id' => $busy->id, 'vehicle_id' => $otherVehicle->id]);
        $data = $this->bookingData($space, $vehicle);
        $this->actingAs($vehicle->user);
        $this->get(route('map', $space->parking))->assertOk()->assertSeeLivewire(ParkingMap::class);
        $form = Livewire::test(BookingForm::class)
            ->set('parkingId', (string) $space->parking_id)
            ->set('vehicleId', (string) $vehicle->id)
            ->set('startsAt', $data['starts_at'])
            ->set('endsAt', $data['ends_at'])
            ->assertSee('Место FREE')
            ->assertDontSee('Место BUSY')
            ->assertDontSee('Место ACCESS')
            ->set('parkingSpaceId', (string) $space->id)
            ->assertSee('Итого: 120.00 ₽');
        $form
            ->set('startsAt', now(config('parking.timezone'))->addDays(2)->format('Y-m-d\TH:i'))
            ->assertSet('parkingSpaceId', '')
            ->set('endsAt', now(config('parking.timezone'))->addDays(2)->addHour()->format('Y-m-d\TH:i'))
            ->assertSee('Место BUSY');
        $vehicle->accessibility_status = 'approved';
        $vehicle->save();
        $form->set('accessibleOnly', true)->assertSee('Место ACCESS')->assertDontSee('Место FREE');
    }

    public function test_form_requires_own_vehicle_and_handles_no_vehicles(): void
    {
        $space = ParkingSpace::factory()->create();
        $other = Vehicle::factory()->create();
        $this->actingAs(User::factory()->create());
        Livewire::test(BookingForm::class)->assertSee('Сначала добавьте автомобиль');
        $own = Vehicle::factory()->create(['user_id' => auth()->id()]);
        Livewire::test(BookingForm::class)
            ->set('parkingId', (string) $space->parking_id)
            ->set('vehicleId', (string) $other->id)
            ->assertDontSee('Место '.$space->number)
            ->assertDontSee($other->plate);
    }

    public function test_livewire_edit_rechecks_booking_owner(): void
    {
        $booking = Booking::factory()->create();
        $this->actingAs(User::factory()->create());
        Livewire::test(BookingForm::class, ['booking' => $booking])->assertForbidden();
    }
}
