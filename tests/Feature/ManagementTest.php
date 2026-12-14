<?php

namespace Tests\Feature;

use App\Models\AdditionalService;
use App\Models\Booking;
use App\Models\ParkingSpace;
use App\Models\Reservation;
use App\Models\ServiceOrder;
use App\Models\Shift;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Str;
use Tests\TestCase;

class ManagementTest extends TestCase
{
    public function test_business_and_technical_operations_have_separate_permissions(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $manager = User::factory()->create(['role' => 'manager']);
        $booking = Booking::factory()->create();
        $service = ['name' => 'Мойка', 'price' => 400, 'active' => 1];

        $this->actingAs($admin)->post(route('services.add'), $service)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('additional_services', ['name' => 'Мойка']);
        $this->get(route('users.index'))->assertOk();
        $this->get(route('ops.settings'))->assertForbidden();
        $this->put(route('ops.settings'), [])->assertForbidden();
        $this->post(route('shifts.store'), [])->assertForbidden();
        $this->post(route('bookings.store'), [])->assertForbidden();
        $this->patch(route('bookings.cancel', $booking))->assertForbidden();
        $this->get(route('vehicles.proof', $booking->vehicle))->assertForbidden();
        $this->delete(route('parkings.destroy', $booking->parkingSpace->parking))->assertForbidden();

        $this->actingAs($manager)->get(route('ops.settings'))->assertOk();
        $this->post(route('services.add'), $service)->assertForbidden();
        $this->post(route('users.store'), [])->assertForbidden();
        $this->patch(route('ops.discount', $admin), ['personal_discount' => 5])->assertNotFound();
    }

    public function test_personal_discount_applies_to_parking_only_and_does_not_stack(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $client = User::factory()->create([
            'country' => 'Россия',
            'city' => 'Москва',
            'resident_status' => 'approved',
        ]);
        $car = Vehicle::factory()->for($client)->create();
        $space = ParkingSpace::factory()->create();
        $url = route('ops.discount', $client);
        $this->actingAs($client)
            ->patch($url, ['personal_discount' => 80])
            ->assertForbidden();
        $this->actingAs($manager)
            ->patch($url, ['personal_discount' => 101])
            ->assertSessionHasErrors('personal_discount');
        $this->patch($url, ['personal_discount' => 25])->assertSessionHasNoErrors();
        $this->actingAs($client->fresh())->get(route('profile'))->assertSee('25%');

        $data = $this->bookingData($space, $car);
        $data['services'] = [AdditionalService::firstOrFail()->id];
        $this->post(route('bookings.store'), $data)->assertSessionHasNoErrors();
        $reservation = Reservation::firstOrFail();
        $this->assertEquals(25, $reservation->discount_percent);
        $this->assertEquals(90 + AdditionalService::firstOrFail()->price, $reservation->total);

        $this->actingAs($manager)
            ->patch($url, ['personal_discount' => 0])
            ->assertSessionHasNoErrors();
        $this->assertEquals(25, $reservation->fresh()->discount_percent);
        $this->actingAs($client->fresh())->get(route('profile'))->assertSee('10%');
    }

    public function test_revising_one_space_in_a_large_parking_ignores_unchecked_cars(): void
    {
        $car = Vehicle::factory()->create();
        $space = ParkingSpace::factory()->create();
        $others = ParkingSpace::factory()->count(30)->for($space->parking)->create();
        $data = $this->bookingData($space, $car);
        $this->actingAs($car->user)->post(route('bookings.store'), $data)->assertSessionHasNoErrors();
        $reservation = Reservation::firstOrFail();
        unset($data['parking_space_id'], $data['vehicle_id']);
        $data['request_token'] = (string) Str::uuid();
        $data['spaces'] = [$space->id];
        $data['vehicles'] = [$space->id => $car->id] + array_fill_keys($others->modelKeys(), null);
        $this->patch(route('reservations.revise', $reservation->number), $data)->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $reservation->fresh()->state);
        $this->assertDatabaseCount('reservations', 2);
    }

    public function test_prepaid_service_is_assigned_once_after_payment(): void
    {
        $employee = User::factory()->create(['role' => 'employee']);
        Shift::create([
            'employee_id' => $employee->id,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHours(4),
        ]);
        $car = Vehicle::factory()->create();
        $start = now(config('parking.timezone'))->addHour()->startOfMinute();
        $data = $this->bookingData(ParkingSpace::factory()->create(), $car);
        $data['starts_at'] = $start->format('Y-m-d\TH:i');
        $data['ends_at'] = $start->addHour()->format('Y-m-d\TH:i');
        $data['services'] = [AdditionalService::firstOrFail()->id];

        $this->actingAs($car->user)->post(route('bookings.store'), $data)->assertSessionHasNoErrors();
        $order = ServiceOrder::firstOrFail();
        $this->assertNull($order->employee_id);
        $pay = route('reservations.pay', Reservation::firstOrFail()->number);
        $this->post($pay, ['result' => 'success'])->assertSessionHasNoErrors();
        $this->post($pay, ['result' => 'success'])->assertSessionHasNoErrors();
        $this->assertSame($employee->id, $order->fresh()->employee_id);
        $this->assertDatabaseCount('service_orders', 1);
        $this->actingAs($employee)->get(route('dashboard'))->assertSee($order->service->name);
    }

    public function test_standalone_booking_with_open_order_cannot_be_moved(): void
    {
        $booking = Booking::factory()->create();
        $this->actingAs($booking->user)
            ->post(route('services.order', $booking), [
                'service_id' => AdditionalService::firstOrFail()->id,
                'desired_at' => $booking->starts_at->tz(config('parking.timezone'))->format('Y-m-d\TH:i'),
            ])
            ->assertSessionHasNoErrors();

        $data = $this->bookingData($booking->parkingSpace, $booking->vehicle, 90);
        $data['version'] = $booking->version;
        $this->put(route('bookings.update', $booking), $data)->assertSessionHasErrors('booking');
        $this->assertEquals($booking->ends_at, $booking->fresh()->ends_at);
    }
}
