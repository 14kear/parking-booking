<?php

namespace Tests\Feature;

use App\Livewire\ParkingMap;
use App\Models\Booking;
use App\Models\Parking;
use App\Models\ParkingSpace;
use App\Models\SpaceBlock;
use App\Models\User;
use App\Models\Vehicle;
use Livewire\Livewire;
use Tests\TestCase;

class ParkingVisibilityTest extends TestCase
{
    public function test_public_map_uses_only_two_labels_and_keeps_selection_separate(): void
    {
        $parking = Parking::factory()->create();
        $free = ParkingSpace::factory()->for($parking)->create();
        $special = ParkingSpace::factory()
            ->for($parking)
            ->create(['is_accessible' => true]);
        $blocked = ParkingSpace::factory()->for($parking)->create();
        $manager = User::factory()->create(['role' => 'manager']);
        SpaceBlock::create([
            'parking_space_id' => $blocked->id,
            'user_id' => $manager->id,
            'reason' => 'Ремонт',
            'starts_at' => now(),
        ]);
        foreach (['held', 'confirmed'] as $status) {
            Booking::factory()->create([
                'parking_space_id' => ParkingSpace::factory()->for($parking),
                'starts_at' => now()->addHour()->startOfHour(),
                'ends_at' => now()->addHours(2)->startOfHour(),
                'status' => $status,
            ]);
        }

        $map = Livewire::test(ParkingMap::class, compact('parking'));
        $map->assertViewHas(
            'states',
            fn ($states) => array_count_values($states) === ['Свободно' => 1, 'Занято' => 4],
        )
            ->assertDontSee('Ремонт')
            ->assertDontSee('Временный резерв')
            ->assertDontSee('Забронировано')
            ->assertDontSee('Недоступно')
            ->assertSee('Специальное место')
            ->set('selected', [(string) $free->id])
            ->assertSee('Итого 120.00 ₽')
            ->assertDontSee('Выбрано');

        $this->actingAs(Vehicle::factory()->create()->user);
        Livewire::test(ParkingMap::class, compact('parking'))
            ->assertViewHas('states', fn ($states) => $states[$special->id] === 'Свободно')
            ->set('selected', [(string) $special->id])
            ->assertSee('Подтверждение для специального места')
            ->assertDontSee('Ремонт')
            ->assertDontSee('Временный резерв')
            ->assertDontSee('Забронировано');
        $this->actingAs($manager);
        Livewire::test(ParkingMap::class, compact('parking'))
            ->assertSee('Ремонт')
            ->assertViewHas(
                'states',
                fn ($states) => in_array('Временный резерв', $states, true) &&
                    in_array('Забронировано', $states, true) &&
                    $states[$blocked->id] === 'Недоступно',
            );
    }

    public function test_catalog_and_list_reflect_actual_current_occupancy_and_search(): void
    {
        $parking = Parking::factory()->create(['address' => 'Лесная, 23']);
        Parking::factory()->create(['name' => 'Другая парковка', 'address' => 'Садовая, 20']);
        ParkingSpace::factory()->for($parking)->create();
        ParkingSpace::factory()
            ->for($parking)
            ->create(['is_active' => false]);
        Booking::factory()->create([
            'parking_space_id' => ParkingSpace::factory()->for($parking),
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
        ]);
        $this->get(route('parkings.index', ['q' => 'Лесная']))
            ->assertOk()
            ->assertSee('Свободно сейчас 1 из 3')
            ->assertDontSee('Другая парковка');
        $this->actingAs(User::factory()->create())
            ->get(route('parkings.spaces.index', $parking))
            ->assertOk()
            ->assertSee('Свободно')
            ->assertSee('Занято')
            ->assertDontSee('Закрыто для новых бронирований');
    }
}
