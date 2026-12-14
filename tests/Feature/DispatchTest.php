<?php

namespace Tests\Feature;

use App\Models\AdditionalService;
use App\Models\Booking;
use App\Models\ServiceOrder;
use App\Models\Shift;
use App\Models\User;
use App\Services\ServiceDispatcher;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DispatchTest extends TestCase
{
    private function roster(int $offset = -60): User
    {
        $employee = User::factory()->create(['role' => 'employee']);
        Shift::create([
            'employee_id' => $employee->id,
            'starts_at' => now()->addMinutes($offset),
            'ends_at' => now()->addHours(4),
        ]);

        return $employee;
    }

    private function order(Booking $booking, ?AdditionalService $service = null): ServiceOrder
    {
        $this->actingAs($booking->user)
            ->post(route('services.order', $booking), [
                'service_id' => $service?->id ?? AdditionalService::firstOrFail()->id,
                'desired_at' => now(config('parking.timezone'))->addMinute()->format('Y-m-d\TH:i'),
            ])
            ->assertSessionHasNoErrors();

        return ServiceOrder::latest('id')->firstOrFail();
    }

    public function test_auto_dispatch_checks_shift_rotation_and_max_wait(): void
    {
        $this->travelTo(now()->startOfMinute());
        $booking = Booking::factory()->create(['starts_at' => now(), 'ends_at' => now()->addHours(2)]);
        $this->roster(1);
        $a = $this->roster();
        $b = $this->roster();
        $first = $this->order($booking);
        $second = $this->order($booking);
        $this->assertSame($a->id, $first->employee_id);
        $this->assertSame($b->id, $second->employee_id);
        $third = $this->order($booking);
        $this->assertSame($a->id, $third->employee_id);
        $this->assertTrue($first->expectedEnd()->equalTo($third->planned_at));

        DB::table('parking_settings')->update(['max_wait_minutes' => 14]);
        $fourth = $this->order($booking);
        $this->assertNull($fourth->employee_id);
        $this->assertSame('waiting', $fourth->status);
        $this->travel(1)->minute();
        app(ServiceDispatcher::class)->dispatchWaiting();
        $this->assertSame('assigned', $fourth->fresh()->status);
    }

    public function test_work_timing_and_repeated_assignments(): void
    {
        $this->travelTo(now()->startOfMinute());
        $booking = Booking::factory()->create(['starts_at' => now(), 'ends_at' => now()->addHours(2)]);
        $first = $this->roster();
        $second = $this->roster();
        $order = $this->order($booking);
        $order->changeStatus($first, ['status' => 'accepted']);
        $this->actingAs($first)
            ->patch(route('services.change', $order), ['status' => 'working'])
            ->assertSessionHasErrors('status');
        $this->travel(1)->minute();
        $order->changeStatus($first, ['status' => 'working']);
        $this->travel(4)->minutes();
        $order->changeStatus($first, ['status' => 'done']);
        $order->refresh();
        $this->assertEquals(4, $order->started_at->diffInMinutes($order->finished_at));
        $this->assertSame($second->id, $this->order($booking)->employee_id);
    }

    public function test_late_start_cannot_overlap_next_order_but_seconds_do_not_block_the_last_minute(): void
    {
        $this->travelTo(now()->startOfMinute());
        $booking = Booking::factory()->create(['starts_at' => now(), 'ends_at' => now()->addMinutes(31)]);
        $employee = $this->roster();
        $first = $this->order($booking);
        $last = $this->order($booking);
        $first->changeStatus($employee, ['status' => 'accepted']);
        $last->changeStatus($employee, ['status' => 'accepted']);
        $this->travel(2)->minutes();
        $this->actingAs($employee)
            ->patch(route('services.change', $first), ['status' => 'working'])
            ->assertSessionHasErrors('status');
        $this->travelTo($last->planned_at->addSecond());
        $last->changeStatus($employee, ['status' => 'working']);
        $this->assertTrue($last->fresh()->expectedEnd()->eq($booking->ends_at));
    }

    public function test_concurrent_assignments_cannot_book_the_same_time(): void
    {
        $this->roster();
        DB::table('parking_settings')->update(['max_wait_minutes' => 0]);
        $booking = Booking::factory()->create(['starts_at' => now(), 'ends_at' => now()->addHours(2)]);
        $requests = [];
        foreach ([1, 2] as $index) {
            $order = ServiceOrder::create([
                'booking_id' => $booking->id,
                'additional_service_id' => AdditionalService::firstOrFail()->id,
                'price' => 100,
                'desired_at' => now()->addMinutes(5)->startOfMinute(),
                'status' => 'waiting',
                'prepaid' => false,
            ]);
            $id = $order->id;
            $requests[] = static function () use ($id) {
                if (
                    ! app()->environment('testing') ||
                    DB::connection()->getDatabaseName() !== 'parking_test'
                ) {
                    throw new \RuntimeException('Нужна тестовая база');
                }
                app(ServiceDispatcher::class)->dispatch($id);
            };
        }

        Concurrency::driver('process')->run($requests);
        $this->assertSame(1, ServiceOrder::where('status', 'assigned')->count());
        $this->assertSame(1, ServiceOrder::where('status', 'waiting')->count());
    }

    public function test_shift_access_overlap_and_editing(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $employee = User::factory()->create(['role' => 'employee']);
        $other = $this->roster();
        $admin = User::factory()->create(['role' => 'admin']);
        $payload = [
            'employee_id' => $employee->id,
            'starts_at' => now(config('parking.timezone'))->subHour()->format('Y-m-d\TH:i'),
            'ends_at' => now(config('parking.timezone'))->addHour()->format('Y-m-d\TH:i'),
        ];
        $this->actingAs($employee)->post(route('shifts.store'), $payload)->assertForbidden();
        $this->actingAs($admin)->get(route('shifts.index'))->assertForbidden();
        $this->actingAs($manager)->post(route('shifts.store'), $payload)->assertSessionHasNoErrors();
        $this->post(route('shifts.store'), $payload)->assertSessionHasErrors('starts_at');
        $shift = Shift::where('employee_id', $employee->id)->firstOrFail();
        $this->get(route('shifts.index'))->assertOk()->assertSee($other->email);
        $this->actingAs($employee)
            ->get(route('shifts.index'))
            ->assertOk()
            ->assertSee('На смене')
            ->assertDontSee($other->name);
        $payload['ends_at'] = now(config('parking.timezone'))->addHours(2)->format('Y-m-d\TH:i');
        $this->actingAs($manager)->put(route('shifts.update', $shift), $payload)->assertSessionHasNoErrors();
        $this->delete(route('shifts.destroy', $shift))->assertSessionHasNoErrors();
        $this->assertModelMissing($shift);
    }

    public function test_only_manager_can_change_wait_and_duration_for_new_orders(): void
    {
        $service = AdditionalService::firstOrFail();
        $booking = Booking::factory()->create(['starts_at' => now(), 'ends_at' => now()->addHours(2)]);
        $previous = $this->order($booking, $service);
        $data = ['max_wait_minutes' => 5, 'duration' => [$service->id => 25]];
        $url = route('shifts.settings');

        foreach (['client', 'admin', 'employee'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->put($url, $data)->assertForbidden();
        }

        $this->actingAs(User::factory()->create(['role' => 'manager']));
        $this->put($url, ['max_wait_minutes' => -1])->assertSessionHasErrors('max_wait_minutes');
        $this->put($url, $data)->assertSessionHasNoErrors();

        $this->assertDatabaseHas('parking_settings', ['max_wait_minutes' => 5]);
        $this->assertSame(15, $previous->fresh()->duration_minutes);
        $this->assertSame(25, $this->order($booking, $service)->duration_minutes);
    }
}
