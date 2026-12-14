<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ParkingSpace;
use App\Models\User;
use App\Models\Vehicle;
use Tests\TestCase;

class BookingTest extends TestCase
{
    public function test_booking_uses_server_price_owner_and_time_zone(): void
    {
        $space = ParkingSpace::factory()->create(['hourly_rate' => '101.01']);
        $vehicle = Vehicle::factory()->create();
        $data = $this->bookingData($space, $vehicle, 31);
        $this->actingAs($vehicle->user)
            ->post(
                route('bookings.store'),
                $data + [
                    'user_id' => 999,
                    'hourly_rate' => 1,
                    'total_price' => 1,
                    'status' => 'cancelled',
                ],
            )
            ->assertSessionHasNoErrors()
            ->assertRedirect();
        $booking = Booking::firstOrFail();
        $this->assertSame($vehicle->user_id, $booking->user_id);
        $this->assertSame('101.01', $booking->hourly_rate);
        $this->assertSame('52.19', $booking->total_price);
        $this->assertSame('held', $booking->status);
        $this->assertSame('payment', $booking->reservation->state);
        $this->assertSame(
            $data['starts_at'],
            $booking->starts_at->setTimezone(config('parking.timezone'))->format('Y-m-d\TH:i'),
        );
        $this->get(route('bookings.show', $booking))->assertOk()->assertSee('52.19');
    }

    public function test_overlapping_booking_is_rejected_but_adjacent_period_is_allowed(): void
    {
        $space = ParkingSpace::factory()->create();
        $first = Vehicle::factory()->create();
        $second = Vehicle::factory()->create();
        Booking::factory()->create(['parking_space_id' => $space->id, 'vehicle_id' => $first->id]);
        $data = $this->bookingData($space, $second);
        $this->actingAs($second->user)
            ->post(route('bookings.store'), $data)
            ->assertSessionHasErrors('parking_space_id');
        $data['starts_at'] = $data['ends_at'];
        $data['ends_at'] = now(config('parking.timezone'))
            ->addDay()
            ->startOfHour()
            ->addHours(2)
            ->format('Y-m-d\TH:i');
        $this->post(route('bookings.store'), $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('bookings', 2);
    }

    public function test_same_vehicle_cannot_book_different_spaces_at_the_same_time(): void
    {
        $vehicle = Vehicle::factory()->create();
        Booking::factory()->create(['vehicle_id' => $vehicle->id]);
        $this->actingAs($vehicle->user)
            ->post(route('bookings.store'), $this->bookingData(ParkingSpace::factory()->create(), $vehicle))
            ->assertSessionHasErrors('vehicle_id');
        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_client_cannot_book_another_accounts_vehicle(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(
                route('bookings.store'),
                $this->bookingData(ParkingSpace::factory()->create(), Vehicle::factory()->create()),
            )
            ->assertSessionHasErrors('vehicle_id');
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_accessible_space_requires_approved_vehicle(): void
    {
        $space = ParkingSpace::factory()->create(['is_accessible' => true]);
        $vehicle = Vehicle::factory()->create(['accessibility_status' => 'pending']);
        $this->actingAs($vehicle->user)
            ->post(route('bookings.store'), $this->bookingData($space, $vehicle))
            ->assertSessionHasErrors('parking_space_id');
        $vehicle->accessibility_status = 'approved';
        $vehicle->save();
        $this->post(
            route('bookings.store'),
            $this->bookingData($space, $vehicle),
        )->assertSessionHasNoErrors();
        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_closed_parking_and_closed_space_are_rejected(): void
    {
        $space = ParkingSpace::factory()->create(['is_active' => false]);
        $vehicle = Vehicle::factory()->create();
        $this->actingAs($vehicle->user)
            ->post(route('bookings.store'), $this->bookingData($space, $vehicle))
            ->assertSessionHasErrors('parking_space_id');
        $space->update(['is_active' => true]);
        $space->parking->update(['is_active' => false]);
        $this->post(route('bookings.store'), $this->bookingData($space, $vehicle))->assertSessionHasErrors(
            'parking_space_id',
        );
    }

    public function test_invalid_duration_past_and_missing_records_return_validation_errors(): void
    {
        $space = ParkingSpace::factory()->create();
        $vehicle = Vehicle::factory()->create();
        $this->actingAs($vehicle->user);
        foreach ([0, -30, 29, 43201] as $minutes) {
            $this->post(
                route('bookings.store'),
                $this->bookingData($space, $vehicle, $minutes),
            )->assertSessionHasErrors('ends_at');
        }
        $data = $this->bookingData($space, $vehicle);
        $data['starts_at'] = now(config('parking.timezone'))->subDay()->format('Y-m-d\TH:i');
        $this->post(route('bookings.store'), $data)->assertSessionHasErrors('starts_at');
        $data = $this->bookingData($space, $vehicle);
        $data['parking_space_id'] = 99999;
        $this->post(route('bookings.store'), $data)->assertSessionHasErrors('parking_space_id');
        $this->post(
            route('bookings.store'),
            $this->bookingData($space, $vehicle, 30),
        )->assertSessionHasNoErrors();
    }

    public function test_repeated_submission_is_idempotent_and_token_cannot_be_reused_for_new_data(): void
    {
        $vehicle = Vehicle::factory()->create();
        $data = $this->bookingData(ParkingSpace::factory()->create(), $vehicle);
        $this->actingAs($vehicle->user)->post(route('bookings.store'), $data)->assertSessionHasNoErrors();
        $this->post(route('bookings.store'), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('bookings', 1);
        $data['parking_space_id'] = ParkingSpace::factory()->create()->id;
        $this->post(route('bookings.store'), $data)->assertSessionHasErrors('request_token');
    }

    public function test_booking_can_be_edited_and_stale_edits_cannot_overwrite_it(): void
    {
        $vehicle = Vehicle::factory()->create();
        $space = ParkingSpace::factory()->create();
        $data = $this->bookingData($space, $vehicle);
        $booking = Booking::factory()->create([
            'parking_space_id' => $space->id,
            'vehicle_id' => $vehicle->id,
        ]);
        $data['version'] = 1;
        $this->actingAs($vehicle->user)
            ->put(route('bookings.update', $booking), $data)
            ->assertSessionHasNoErrors();
        $this->assertSame(2, $booking->fresh()->version);
        $this->put(route('bookings.update', $booking), $data)->assertSessionHasErrors('booking');
        $this->get(route('bookings.edit', $booking))->assertOk();
    }

    public function test_cancellation_releases_space_and_is_idempotent(): void
    {
        $vehicle = Vehicle::factory()->create();
        $space = ParkingSpace::factory()->create();
        $booking = Booking::factory()->create([
            'parking_space_id' => $space->id,
            'vehicle_id' => $vehicle->id,
        ]);
        $this->actingAs($vehicle->user)
            ->patch(route('bookings.cancel', $booking))
            ->assertSessionHasNoErrors();
        $this->patch(route('bookings.cancel', $booking))->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->post(
            route('bookings.store'),
            $this->bookingData($space, $vehicle),
        )->assertSessionHasNoErrors();
        $this->assertDatabaseCount('bookings', 2);
    }

    public function test_client_cannot_view_edit_or_cancel_someone_elses_booking(): void
    {
        $booking = Booking::factory()->create();
        $this->actingAs(User::factory()->create());
        $this->get(route('bookings.show', $booking))->assertForbidden();
        $this->get(route('bookings.edit', $booking))->assertForbidden();
        $this->put(route('bookings.update', $booking), [])->assertForbidden();
        $this->patch(route('bookings.cancel', $booking))->assertForbidden();
        $this->delete(route('bookings.destroy', $booking))->assertForbidden();
        $this->get(route('bookings.index'))->assertOk()->assertDontSee($booking->plate_snapshot);
    }

    public function test_only_staff_can_cancel_a_started_booking_and_completed_booking_is_immutable(): void
    {
        $booking = Booking::factory()->create([
            'starts_at' => now()->subMinutes(10),
            'ends_at' => now()->addHour(),
        ]);
        $this->actingAs($booking->user)
            ->patch(route('bookings.cancel', $booking))
            ->assertSessionHasErrors('booking');
        $manager = User::factory()->create(['role' => 'manager']);
        $this->actingAs($manager)->patch(route('bookings.cancel', $booking))->assertSessionHasNoErrors();
        $completed = Booking::factory()->create([
            'starts_at' => now()->subHours(2),
            'ends_at' => now()->subHour(),
        ]);
        $this->patch(route('bookings.cancel', $completed))->assertSessionHasErrors('booking');
    }

    public function test_manager_can_delete_cancelled_booking_only(): void
    {
        $booking = Booking::factory()->create();
        $this->actingAs(User::factory()->create(['role' => 'manager']));
        $this->delete(route('bookings.destroy', $booking))->assertSessionHasErrors('booking');
        $this->patch(route('bookings.cancel', $booking))->assertSessionHasNoErrors();
        $this->delete(route('bookings.destroy', $booking))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('bookings', ['id' => $booking->id]);
    }
}
