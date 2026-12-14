<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Parking;
use App\Models\ParkingSpace;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\DemoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccessAndCrudTest extends TestCase
{
    public function test_registration_normalizes_email_and_ignores_admin_role(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Клиент',
            'email' => '  Client@Example.test ',
            'password' => 'test-password',
            'password_confirmation' => 'test-password',
            'role' => 'admin',
        ])
            ->assertSessionHasNoErrors()
            ->assertRedirectToRoute('parkings.index');
        $user = User::firstOrFail();
        $this->assertSame('client@example.test', $user->email);
        $this->assertSame('client', $user->role);
        $this->assertAuthenticatedAs($user);
        $this->post(route('logout'))->assertRedirectToRoute('login');
        $this->assertGuest();
        $this->post(route('login.store'), [
            'email' => 'CLIENT@example.test',
            'password' => 'test-password',
        ])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }

    public function test_bad_login_is_rejected_and_rate_limited(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->post(route('login.store'), [
                'email' => 'nobody@example.test',
                'password' => 'wrong',
            ])->assertSessionHasErrors('email');
        }
        $this->post(route('login.store'), [
            'email' => 'nobody@example.test',
            'password' => 'wrong',
        ])->assertStatus(429);
        $this->assertGuest();
    }

    public function test_long_multibyte_password_returns_validation_error(): void
    {
        $password = str_repeat('я', 40);
        $this->post(route('register.store'), [
            'name' => 'Клиент',
            'email' => 'test@example.test',
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertSessionHasErrors('password');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_client_cannot_manage_parkings_spaces_or_users_even_with_direct_requests(): void
    {
        $space = ParkingSpace::factory()->create();
        $this->actingAs(User::factory()->create());
        $this->get(route('parkings.index'))
            ->assertOk()
            ->assertDontSee('Добавить парковку')
            ->assertDontSee('Удалить');
        $this->get(route('parkings.create'))->assertForbidden();
        $this->post(route('parkings.store'), [])->assertForbidden();
        $this->put(route('parkings.update', $space->parking), [])->assertForbidden();
        $this->delete(route('parkings.destroy', $space->parking))->assertForbidden();
        $this->post(route('parkings.spaces.store', $space->parking), [])->assertForbidden();
        $this->put(route('parkings.spaces.update', [$space->parking, $space]), [])->assertForbidden();
        $this->delete(route('parkings.spaces.destroy', [$space->parking, $space]))->assertForbidden();
        $this->get(route('users.index'))->assertForbidden();
        $this->post(route('users.store'), [])->assertForbidden();
    }

    public function test_manager_can_manage_parking_and_spaces_but_not_users(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'manager']));
        $this->get(route('parkings.create'))->assertOk();
        $data = [
            'name' => 'Подземная',
            'address' => 'Тестовая, 10',
            'type' => 'underground',
            'is_active' => 1,
        ];
        $this->post(route('parkings.store'), $data)->assertSessionHasNoErrors();
        $parking = Parking::firstOrFail();
        $this->get(route('parkings.edit', $parking))->assertOk();
        $this->put(
            route('parkings.update', $parking),
            array_replace($data, ['name' => 'Новая']),
        )->assertSessionHasNoErrors();
        $this->get(route('parkings.spaces.create', $parking))->assertOk();
        $place = [
            'number' => 'a1',
            'floor' => -1,
            'hourly_rate' => '99.50',
            'is_accessible' => 1,
            'is_active' => 1,
        ];
        $this->post(route('parkings.spaces.store', $parking), $place)->assertSessionHasNoErrors();
        $space = ParkingSpace::firstOrFail();
        $this->assertSame('A1', $space->number);
        $this->get(route('parkings.spaces.edit', [$parking, $space]))->assertOk();
        $this->put(
            route('parkings.spaces.update', [$parking, $space]),
            array_replace($place, ['hourly_rate' => '100.00']),
        )->assertSessionHasNoErrors();
        $this->get(route('parkings.spaces.index', $parking))->assertOk()->assertSee('100.00');
        $this->delete(route('parkings.spaces.destroy', [$parking, $space]))->assertSessionHasNoErrors();
        $this->assertModelMissing($space);
        $this->delete(route('parkings.destroy', $parking))->assertSessionHasNoErrors();
        $this->assertModelMissing($parking);
        $this->get(route('users.index'))->assertForbidden();
    }

    public function test_space_numbers_are_unique_within_parking_and_nested_binding_blocks_wrong_parent(): void
    {
        $space = ParkingSpace::factory()->create(['number' => 'A1']);
        $other = Parking::factory()->create();
        $this->actingAs(User::factory()->create(['role' => 'manager']));
        $data = ['number' => 'A1', 'floor' => 0, 'hourly_rate' => 10, 'is_accessible' => 0, 'is_active' => 1];
        $this->post(route('parkings.spaces.store', $space->parking), $data)->assertSessionHasErrors('number');
        $this->post(route('parkings.spaces.store', $other), $data)->assertSessionHasNoErrors();
        $this->put(route('parkings.spaces.update', [$other, $space]), $data)->assertNotFound();
        $this->delete(route('parkings.spaces.destroy', [$other, $space]))->assertNotFound();
        $this->get(route('parkings.spaces.edit', [$other, $space]))->assertNotFound();
        $this->post(
            route('parkings.spaces.store', $other),
            array_replace($data, ['floor' => -1]),
        )->assertSessionHasErrors('floor');
    }

    public function test_vehicles_belong_to_account_and_client_cannot_self_approve_accessibility(): void
    {
        $user = User::factory()->create();
        $other = Vehicle::factory()->create();
        $this->actingAs($user);
        $this->get(route('vehicles.create'))->assertOk();
        $this->get(route('vehicles.index'))->assertOk()->assertDontSee($other->plate);
        $data = [
            'plate' => 'а 123 аа-777',
            'brand' => 'Lada',
            'model' => 'Vesta',
            'accessibility_requested' => 1,
            'accessibility_status' => 'approved',
            'user_id' => $other->user_id,
        ];
        Storage::fake('local');
        $data['proof'] = UploadedFile::fake()->image('car.jpg');
        $this->post(route('vehicles.store'), $data)->assertSessionHasNoErrors();
        $vehicle = $user->vehicles()->firstOrFail();
        $this->assertSame('A123AA777', $vehicle->plate);
        $this->assertSame('pending', $vehicle->accessibility_status);
        $this->get(route('vehicles.edit', $vehicle))->assertOk();
        $this->put(
            route('vehicles.update', $vehicle),
            array_replace($data, ['model' => 'Granta']),
        )->assertSessionHasNoErrors();
        $this->patch(route('vehicles.review', $vehicle), [
            'accessibility_status' => 'approved',
        ])->assertForbidden();
        $this->get(route('vehicles.edit', $other))->assertForbidden();
        $this->put(route('vehicles.update', $other), $data)->assertForbidden();
        $this->delete(route('vehicles.destroy', $other))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'manager']))
            ->patch(route('vehicles.review', $vehicle), ['accessibility_status' => 'approved'])
            ->assertSessionHasNoErrors();
        $this->assertSame('approved', $vehicle->fresh()->accessibility_status);
        $this->actingAs($user)->delete(route('vehicles.destroy', $vehicle))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('vehicles', ['id' => $vehicle->id]);
    }

    public function test_history_protects_deletion_and_existing_bookings_survive_closure(): void
    {
        $booking = Booking::factory()->create();
        $space = $booking->parkingSpace;
        $this->actingAs(User::factory()->create(['role' => 'manager']));
        $this->delete(route('parkings.destroy', $space->parking))->assertSessionHasErrors('parking');
        $this->delete(route('parkings.spaces.destroy', [$space->parking, $space]))->assertSessionHasErrors(
            'space',
        );
        $this->delete(route('vehicles.destroy', $booking->vehicle))->assertSessionHasErrors('vehicle');
        $this->delete(route('users.destroy', $booking->user))->assertForbidden();
        $this->put(route('parkings.spaces.update', [$space->parking, $space]), [
            'number' => $space->number,
            'floor' => 0,
            'hourly_rate' => 250,
            'is_accessible' => 0,
            'is_active' => 0,
        ])->assertSessionHasErrors('is_active');
        $this->assertSame('confirmed', $booking->fresh()->status);
        $this->assertSame('120.00', $booking->fresh()->hourly_rate);
        $empty = ParkingSpace::factory()->create();
        $this->delete(
            route('parkings.spaces.destroy', [$empty->parking, $empty]),
        )->assertSessionHasNoErrors();
        $this->delete(route('parkings.destroy', $empty->parking))->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->delete(route('users.destroy', $booking->user))
            ->assertSessionHasErrors('user');
    }

    public function test_active_bookings_protect_vehicle_plate_and_accessibility_changes(): void
    {
        $vehicle = Vehicle::factory()->create(['accessibility_status' => 'approved']);
        $space = ParkingSpace::factory()->create(['is_accessible' => true]);
        Booking::factory()->create(['vehicle_id' => $vehicle->id, 'parking_space_id' => $space->id]);
        $this->actingAs(User::factory()->create(['role' => 'manager']));
        $this->patch(route('vehicles.review', $vehicle), [
            'accessibility_status' => 'none',
        ])->assertSessionHasErrors('vehicle');
        $this->put(route('vehicles.update', $vehicle), [
            'plate' => 'B111BB',
            'brand' => 'Toyota',
            'model' => 'Corolla',
            'accessibility_requested' => 1,
        ])->assertSessionHasErrors('plate');
        $this->put(route('parkings.spaces.update', [$space->parking, $space]), [
            'number' => $space->number,
            'floor' => 0,
            'hourly_rate' => 120,
            'is_accessible' => 0,
            'is_active' => 1,
        ])->assertSessionHasErrors('is_accessible');
    }

    public function test_admin_user_crud_and_last_admin_protection(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);
        $this->get(route('users.index'))->assertOk();
        $this->get(route('users.create'))->assertOk();
        $data = [
            'name' => 'Менеджер',
            'email' => 'manager@example.test',
            'role' => 'manager',
            'password' => 'test-password',
            'password_confirmation' => 'test-password',
        ];
        $this->post(route('users.store'), $data)->assertSessionHasNoErrors();
        $manager = User::where('email', $data['email'])->firstOrFail();
        $this->get(route('users.edit', $manager))->assertOk();
        $this->put(
            route('users.update', $manager),
            array_replace($data, ['name' => 'Новое имя', 'password' => '', 'password_confirmation' => '']),
        )->assertSessionHasNoErrors();
        $this->delete(route('users.destroy', $manager))->assertSessionHasNoErrors();
        $this->delete(route('users.destroy', $admin))->assertSessionHasErrors('user');
        $this->put(route('users.update', $admin), [
            'name' => $admin->name,
            'email' => $admin->email,
            'role' => 'client',
        ])->assertSessionHasErrors('role');
        $this->assertSame('admin', $admin->fresh()->role);
    }

    public function test_demo_seed_is_repeatable_and_has_three_parking_types(): void
    {
        $this->seed(DemoSeeder::class);
        $this->seed(DemoSeeder::class);
        $this->assertDatabaseCount('parkings', 3);
        $this->assertDatabaseCount('parking_spaces', 36);
        $this->assertSame(6, ParkingSpace::where('is_accessible', true)->count());
        $this->assertSame(3, Parking::distinct()->count('type'));
    }

    public function test_admin_command_creates_account_without_overwriting_existing_one(): void
    {
        $this->artisan('parking:admin', [
            'email' => 'admin@example.test',
            '--generate' => true,
        ])->assertSuccessful();
        $admin = User::where('email', 'admin@example.test')->firstOrFail();
        $this->assertSame('admin', $admin->role);
        $password = $admin->password;
        $this->artisan('parking:admin', [
            'email' => 'admin@example.test',
            '--generate' => true,
        ])->assertFailed();
        $this->assertSame($password, $admin->fresh()->password);
    }
}
