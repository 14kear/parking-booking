<?php

namespace Tests\Feature;

use App\Models\AdditionalService;
use App\Models\Booking;
use App\Models\ParkingSpace;
use App\Models\Reservation;
use App\Models\ServiceOrder;
use App\Models\SpaceBlock;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    public function test_group_counts_once_but_occupies_two_spaces_and_closed_spaces_are_not_free(): void
    {
        $this->freezeSecond();
        $group = Reservation::create([
            'number' => Str::uuid(),
            'request_key' => Str::random(),
            'fingerprint' => Str::random(),
            'state' => 'paid',
            'base' => 200,
            'total' => 200,
            'discount_percent' => 0,
            'discount_amount' => 0,
        ]);
        Booking::factory()
            ->count(2)
            ->create([
                'reservation_id' => $group->id,
                'starts_at' => now()->subHour(),
                'ends_at' => now()->addHour(),
            ]);
        Booking::factory()->create(['created_at' => now()->subDays(3)]);
        SpaceBlock::create([
            'parking_space_id' => ParkingSpace::factory()->create()->id,
            'reason' => 'Ремонт',
            'starts_at' => now(),
        ]);
        $this->actingAs(User::factory()->create(['role' => 'manager']));
        foreach (['day' => 24, 'week' => 7, 'month' => 30] as $period => $steps) {
            $response = $this->get(route('dashboard', compact('period')))->assertOk();
            $this->assertCount($steps, $response->viewData('labels'));
            $this->assertSame($period === 'day' ? 1 : 2, array_sum($response->viewData('bookings')));
            $this->assertSame([1, 2, 1, 1], array_values($response->viewData('metrics')));
        }
        $this->get(route('dashboard', ['period' => 'bad']))->assertSessionHasErrors('period');
    }

    public function test_each_role_receives_only_its_own_statistics(): void
    {
        $this->freezeSecond();
        $helper = User::factory()->create(['role' => 'employee']);
        $details = [
            'booking_id' => Booking::factory()->create()->id,
            'additional_service_id' => AdditionalService::firstOrFail()->id,
            'price' => 100,
            'prepaid' => false,
            'desired_at' => now(),
        ];
        foreach ([$helper, User::factory()->create(['role' => 'employee'])] as $person) {
            ServiceOrder::forceCreate(
                $details + ['employee_id' => $person->id, 'status' => 'done', 'finished_at' => now()],
            );
            ServiceOrder::create($details + ['employee_id' => $person->id, 'status' => 'assigned']);
        }
        ServiceOrder::create($details + ['status' => 'waiting']);
        $this->actingAs($helper)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertViewMissing('bookings')
            ->assertViewMissing('revenue')
            ->assertViewHas('done', fn ($series) => array_sum($series) === 1)
            ->assertViewHas('workload', fn ($counts) => array_sum($counts) === 1);
        $this->actingAs(User::factory()->create(['role' => 'manager']))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('done', fn ($series) => array_sum($series) === 2)
            ->assertViewHas(
                'workload',
                fn ($counts) => $counts['Без исполнителя'] === 1 && $counts['Назначены'] === 2,
            );
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertViewMissing('done')
            ->assertViewMissing('bookings')
            ->assertViewHas('registrations');
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertForbidden();
    }
}
