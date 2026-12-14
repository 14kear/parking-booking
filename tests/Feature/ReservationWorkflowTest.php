<?php

namespace Tests\Feature;

use App\Livewire\ParkingMap;
use App\Livewire\ServiceOrderCard;
use App\Models\AdditionalService;
use App\Models\Booking;
use App\Models\ParkingSpace;
use App\Models\Reservation;
use App\Models\ServiceOrder;
use App\Models\Shift;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ReservationWorkflowTest extends TestCase
{
    private function periodData(array $spaces): array
    {
        $start = now(config('parking.timezone'))->addDay()->startOfHour();

        return [
            'request_token' => (string) Str::uuid(),
            'spaces' => $spaces,
            'starts_at' => $start->format('Y-m-d\TH:i'),
            'ends_at' => $start->addHour()->format('Y-m-d\TH:i'),
        ];
    }

    public function test_guest_can_reserve_group_retry_payment_and_recover_access(): void
    {
        $a = ParkingSpace::factory()->create();
        $b = ParkingSpace::factory()->for($a->parking)->create();
        $data = $this->periodData([$a->id, $b->id]) + [
            'guest_name' => 'Гость',
            'guest_phone' => '+79001234567',
            'services' => [AdditionalService::firstOrFail()->id],
        ];
        $response = $this->post(route('bookings.store'), $data)->assertSessionHasNoErrors();
        $r = Reservation::firstOrFail();
        $url = route('reservations.show', $r->number);
        $response->assertRedirect($url);
        $code = session('guest_code');
        $this->assertNotEmpty($code);
        $this->assertNull($r->user_id);
        $this->assertCount(2, $r->items);
        $this->assertSame('990.00', $r->total);
        $this->get($url)->assertOk()->assertSee('990.00')->assertSee($code);
        $this->post(route('reservations.pay', $r->number), ['result' => 'fail'])->assertSessionHasNoErrors();
        $this->assertSame('payment', $r->fresh()->state);
        $this->assertSame('failed', $r->payment()->firstOrFail()->status);
        foreach ([1, 2] as $i) {
            $this->post(route('reservations.pay', $r->number), [
                'result' => 'success',
            ])->assertSessionHasNoErrors();
        }
        $this->assertDatabaseCount('payment_attempts', 2);
        $this->assertSame('paid', $r->fresh()->state);
        $this->assertSame(2, $r->items()->where('status', 'confirmed')->count());
        session()->flush();
        $this->get($url)->assertForbidden();
        $this->post(route('guest.lookup'), [
            'code' => 'incorrect',
            'number' => $r->number,
        ])->assertSessionHasErrors('code');
        $this->post(route('guest.lookup'), ['code' => $code, 'number' => $r->number])->assertRedirect($url);
        $this->get($url)->assertOk();
        $this->post(route('reservations.cancel', $r->number))->assertSessionHasNoErrors();
        $this->assertSame('refunded', $r->payment->status);
        $this->assertSame(2, $r->items()->where('status', 'cancelled')->count());
    }

    public function test_occupied_item_rolls_back_group_and_expired_hold_can_be_rebooked(): void
    {
        $a = ParkingSpace::factory()->create();
        $b = ParkingSpace::factory()->for($a->parking)->create();
        $guest = ['guest_name' => 'Иван', 'guest_phone' => '89001112233'];
        $this->post(
            route('bookings.store'),
            $guest + $this->periodData([$b->id]),
        )->assertSessionHasNoErrors();
        $r = Reservation::firstOrFail();
        $group = $guest + $this->periodData([$a->id, $b->id]);
        $this->post(route('bookings.store'), $group)->assertSessionHasErrors('parking_space_id');
        $this->assertDatabaseCount('bookings', 1);
        $this->travel(16)->minutes();
        $this->post(route('reservations.pay', $r->number), ['result' => 'success'])->assertSessionHasErrors(
            'payment',
        );
        $this->post(route('bookings.store'), $group)->assertSessionHasNoErrors();
        $this->assertSame('expired', $r->fresh()->state);
        $this->assertSame(2, Booking::where('status', 'held')->count());
    }

    public function test_resident_review_and_discount_snapshot(): void
    {
        $v = Vehicle::factory()->create();
        $a = ParkingSpace::factory()->create();
        $staff = User::factory()->create(['role' => 'manager']);
        $profile = [
            'name' => 'Анна',
            'country' => 'Россия',
            'city' => 'Москва',
            'address' => 'Улица 1',
            'apply' => 1,
        ];
        $this->actingAs($v->user)->put(route('profile'), $profile)->assertSessionHasNoErrors();
        $this->assertSame('pending', $v->user->fresh()->resident_status);
        $this->patch(route('residents.review', $v->user), ['decision' => 'approved'])->assertForbidden();
        $this->actingAs($staff)
            ->patch(route('residents.review', $v->user), [
                'decision' => 'rejected',
                'reason' => 'Нужен точный адрес',
            ])
            ->assertSessionHasNoErrors();
        $this->actingAs($v->user)->put(route('profile'), $profile)->assertSessionHasNoErrors();
        $this->actingAs($staff)
            ->patch(route('residents.review', $v->user), ['decision' => 'approved'])
            ->assertSessionHasNoErrors();
        $this->actingAs($v->user)
            ->post(route('bookings.store'), $this->periodData([$a->id]) + ['vehicle_id' => $v->id])
            ->assertSessionHasNoErrors();
        $r = Reservation::firstOrFail();
        $this->assertSame('108.00', $r->total);
        $this->actingAs($staff)
            ->put(route('ops.settings'), [
                'discount' => 20,
                'hold_minutes' => 5,
                'country' => 'Россия',
                'city' => 'Москва',
            ])
            ->assertSessionHasNoErrors();
        $this->assertSame('108.00', $r->fresh()->total);
        $this->actingAs($v->user)
            ->put(route('profile'), array_replace($profile, ['city' => 'Другой город', 'apply' => 0]))
            ->assertSessionHasNoErrors();
        $this->assertSame('none', $v->user->fresh()->resident_status);
    }

    public function test_special_review_upload_is_private_and_rejection_releases_inventory(): void
    {
        Storage::fake('local');
        $v = Vehicle::factory()->create();
        $a = ParkingSpace::factory()->create(['is_accessible' => true]);
        $data = $this->periodData([$a->id]) + [
            'vehicle_id' => $v->id,
            'proof' => UploadedFile::fake()->image('proof.jpg'),
        ];
        $this->actingAs($v->user)->post(route('bookings.store'), $data)->assertSessionHasNoErrors();
        $r = Reservation::firstOrFail();
        $this->assertSame('review', $r->state);
        $this->assertNull($r->payment);
        $this->get(route('vehicles.proof', $v))->assertForbidden();
        $this->post(route('reservations.pay', $r->number), ['result' => 'success'])->assertSessionHasErrors(
            'payment',
        );
        $manager = User::factory()->create(['role' => 'manager']);
        $this->actingAs($manager)->get(route('vehicles.proof', $v))->assertOk();
        $this->patch(route('vehicles.review', $v), [
            'accessibility_status' => 'rejected',
            'reason' => 'Нечитаемое фото',
        ])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $r->fresh()->state);
        $this->assertSame('cancelled', $r->items()->first()->status);
        $data['request_token'] = (string) Str::uuid();
        $this->actingAs($v->user)->post(route('bookings.store'), $data)->assertSessionHasNoErrors();
        $r = Reservation::latest('id')->first();
        $this->actingAs($manager)
            ->patch(route('vehicles.review', $v), ['accessibility_status' => 'approved'])
            ->assertSessionHasNoErrors();
        $this->assertSame('confirmation', $r->fresh()->state);
        $this->post(route('ops.decision', $r->number), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame('payment', $r->fresh()->state);
    }

    public function test_service_assignment_role_boundaries_and_history(): void
    {
        $booking = Booking::factory()->create();
        $this->actingAs($booking->user)
            ->post(route('services.order', $booking), [
                'service_id' => AdditionalService::firstOrFail()->id,
                'desired_at' => $booking->starts_at->tz(config('parking.timezone'))->format('Y-m-d\TH:i'),
                'comment' => 'У въезда',
            ])
            ->assertSessionHasNoErrors();
        $o = ServiceOrder::firstOrFail();
        $emp = User::factory()->create(['role' => 'employee']);
        $manager = User::factory()->create(['role' => 'manager']);
        Shift::create([
            'employee_id' => $emp->id,
            'starts_at' => $booking->starts_at,
            'ends_at' => $booking->ends_at,
        ]);
        $this->actingAs($emp)->get(route('dashboard'))->assertOk();
        $this->get(route('ops.settings'))->assertForbidden();
        $this->get(route('services.index'))->assertDontSee('У въезда');
        $this->patch(route('services.change', $o), ['status' => 'accepted'])->assertForbidden();
        $this->actingAs($manager)
            ->patch(route('services.change', $o), ['status' => 'assigned', 'employee_id' => $emp->id])
            ->assertSessionHasNoErrors();
        $this->get(route('services.index'))->assertDontSeeText('Принять заявку');
        $this->patch(route('services.change', $o), ['status' => 'accepted'])->assertForbidden();
        $this->assertSame('assigned', $o->fresh()->status);
        $this->travelTo($booking->starts_at);
        $this->actingAs($emp)->get(route('services.index'))->assertSee('У въезда');
        $this->patch(route('services.change', $o), ['status' => 'done'])->assertSessionHasErrors('status');
        foreach (['accepted', 'working', 'done'] as $status) {
            $this->patch(route('services.change', $o), compact('status'))->assertSessionHasNoErrors();
        }
        $this->assertSame('done', $o->fresh()->status);
        $this->actingAs($manager)->get(route('ops.audit'))->assertSee('Статус услуги');
    }

    public function test_group_change_keeps_previous_payment_if_replacement_is_unavailable(): void
    {
        $car = Vehicle::factory()->create();
        $first = ParkingSpace::factory()->create();
        $second = ParkingSpace::factory()->for($first->parking)->create();
        $third = ParkingSpace::factory()->for($first->parking)->create();
        $this->actingAs($car->user)
            ->post(
                route('bookings.store'),
                $this->periodData([$first->id, $second->id]) + ['vehicle_id' => $car->id],
            )
            ->assertSessionHasNoErrors();
        $original = Reservation::firstOrFail();
        $this->post(route('reservations.pay', $original->number), [
            'result' => 'success',
        ])->assertSessionHasNoErrors();

        $otherCar = Vehicle::factory()->create();
        $this->actingAs($otherCar->user)
            ->post(route('bookings.store'), $this->periodData([$third->id]) + ['vehicle_id' => $otherCar->id])
            ->assertSessionHasNoErrors();
        $this->actingAs($car->user)
            ->patch(
                route('reservations.revise', $original->number),
                $this->periodData([$first->id, $third->id]) + ['vehicles' => [$first->id => $car->id]],
            )
            ->assertSessionHasErrors('parking_space_id');
        $this->assertSame('paid', $original->fresh()->state);
        $this->assertSame(2, $original->items()->where('status', 'confirmed')->count());

        $this->patch(
            route('reservations.revise', $original->number),
            $this->periodData([$second->id]) + [
                'vehicles' => [$first->id => $car->id, $second->id => $car->id],
            ],
        )->assertSessionHasNoErrors();
        $this->assertSame('refunded', $original->payment->status);
        $replacement = Reservation::latest('id')->firstOrFail();
        $this->assertSame('payment', $replacement->state);
        $this->assertSame($car->id, $replacement->items()->sole()->vehicle_id);
    }

    public function test_group_special_spaces_wait_for_all_vehicle_reviews(): void
    {
        Storage::fake('local');
        $firstCar = Vehicle::factory()->create();
        $secondCar = Vehicle::factory()
            ->for($firstCar->user)
            ->create(['accessibility_status' => 'pending', 'proof_path' => 'verification/second.jpg']);
        $first = ParkingSpace::factory()->create(['is_accessible' => true]);
        $second = ParkingSpace::factory()
            ->for($first->parking)
            ->create(['is_accessible' => true]);
        $this->actingAs($firstCar->user)
            ->post(
                route('bookings.store'),
                $this->periodData([$first->id, $second->id]) + [
                    'vehicle_id' => $firstCar->id,
                    'vehicles' => [$second->id => $secondCar->id],
                    'proof' => UploadedFile::fake()->image('first.jpg'),
                ],
            )
            ->assertSessionHasNoErrors();
        $reservation = Reservation::firstOrFail();
        $this->actingAs(User::factory()->create(['role' => 'manager']));
        $this->patch(route('vehicles.review', $firstCar), [
            'accessibility_status' => 'approved',
        ])->assertSessionHasNoErrors();
        $this->assertSame('review', $reservation->fresh()->state);
        $this->patch(route('vehicles.review', $secondCar), [
            'accessibility_status' => 'approved',
        ])->assertSessionHasNoErrors();
        $this->assertSame('confirmation', $reservation->fresh()->state);
    }

    public function test_service_card_keeps_assignment_and_execution_with_the_correct_users(): void
    {
        $booking = Booking::factory()->create();
        $order = ServiceOrder::create([
            'booking_id' => $booking->id,
            'additional_service_id' => AdditionalService::firstOrFail()->id,
            'price' => 100,
            'desired_at' => $booking->starts_at,
            'status' => 'waiting',
            'prepaid' => false,
        ]);
        $first = User::factory()->create(['role' => 'employee']);
        $second = User::factory()->create(['role' => 'employee']);
        $manager = User::factory()->create(['role' => 'manager']);
        foreach ([$first, $second] as $employee) {
            Shift::create([
                'employee_id' => $employee->id,
                'starts_at' => $booking->starts_at,
                'ends_at' => $booking->ends_at,
            ]);
        }

        $this->actingAs($manager);
        $card = Livewire::test(ServiceOrderCard::class, [
            'order' => $order,
            'employees' => [$first->id => $first->name, $second->id => $second->name],
        ]);
        $card->call('change', 'assigned')->assertHasErrors('employee_id');
        $card
            ->set('employeeId', (string) $first->id)
            ->call('change', 'assigned')
            ->assertHasNoErrors()
            ->assertSee('Ожидает принятия сотрудником')
            ->assertDontSee('Принять заявку');
        $card->set('employeeId', (string) $second->id)->call('change', 'assigned')->assertHasNoErrors();
        $this->assertSame($second->id, $order->fresh()->employee_id);
        $card->call('change', 'accepted')->assertForbidden();

        $this->actingAs($first)->get(route('services.index'))->assertSee('Вам пока не назначили заданий.');
        $this->patch(route('services.change', $order), ['status' => 'accepted'])->assertForbidden();
        $this->actingAs($second);
        $this->travelTo($booking->starts_at);
        $worker = Livewire::test(ServiceOrderCard::class, ['order' => $order->fresh()]);
        $worker
            ->assertSee('Принять заявку')
            ->assertDontSee('Сменить исполнителя')
            ->set('comment', 'Готов выехать')
            ->call('change', 'accepted')
            ->assertHasNoErrors()
            ->assertSee('Начать выполнение')
            ->assertDontSee('Принять заявку');
        $this->assertSame('Готов выехать', $order->fresh()->employee_comment);
        $this->actingAs($manager)
            ->patch(route('services.change', $order), ['status' => 'working'])
            ->assertForbidden();
        $this->actingAs($second);
        $worker->call('change', 'working')->assertSee('Завершить');
        $this->actingAs($manager)
            ->patch(route('services.change', $order), ['status' => 'done'])
            ->assertForbidden();
        $this->actingAs($second);
        $worker->call('change', 'done')->assertSee('Выполнена')->assertDontSee('Начать выполнение');
        $this->assertSame('done', $order->fresh()->status);
    }

    public function test_map_closure_and_staff_pages(): void
    {
        $a = ParkingSpace::factory()->create();
        $manager = User::factory()->create(['role' => 'manager']);
        $this->actingAs($manager)
            ->post(route('blocks.store', $a), ['reason' => 'Ремонт'])
            ->assertSessionHasNoErrors();
        Livewire::test(ParkingMap::class, ['parking' => $a->parking])->assertSee('Ремонт');
        $v = Vehicle::factory()->create();
        $this->actingAs($v->user)
            ->post(route('bookings.store'), $this->periodData([$a->id]) + ['vehicle_id' => $v->id])
            ->assertSessionHasErrors('parking_space_id');
        $this->actingAs($manager)
            ->delete(route('blocks.release', DB::table('space_blocks')->value('id')))
            ->assertSessionHasNoErrors();
        foreach (
            [
                'dashboard',
                'ops.spaces',
                'ops.reservations',
                'ops.audit',
                'payments',
                'services.index',
                'residents',
                'profile',
            ] as $name
        ) {
            $this->get(route($name))->assertOk();
        }
        $this->actingAs($v->user)
            ->post(route('bookings.store'), $this->periodData([$a->id]) + ['vehicle_id' => $v->id])
            ->assertSessionHasNoErrors();
        $this->actingAs($manager)->get(route('bookings.index'))->assertOk();
        $this->post(route('blocks.store', $a), ['reason' => 'Уборка'])->assertSessionHasErrors('period');
    }
}
