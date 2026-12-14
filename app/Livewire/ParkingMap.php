<?php

namespace App\Livewire;

use App\Models\AdditionalService;
use App\Models\Booking;
use App\Models\Parking;
use App\Models\SpaceBlock;
use App\Services\BookingService;
use App\Services\ReservationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ParkingMap extends Component
{
    #[Locked]
    public int $parkingId;

    #[Locked]
    public string $token;

    public string $startsAt = '';

    public string $endsAt = '';

    public array $selected = [];

    public array $extras = [];

    public function mount(Parking $parking): void
    {
        $this->parkingId = $parking->id;
        $this->token = (string) Str::uuid();
        $start = now(config('parking.timezone'))->addHour()->startOfHour();
        $this->startsAt = old('starts_at', $start->format('Y-m-d\TH:i'));
        $this->endsAt = old('ends_at', $start->addHour()->format('Y-m-d\TH:i'));
        $this->selected = array_values(array_filter((array) old('spaces', []), 'is_numeric'));
        $this->extras = array_values(array_filter((array) old('services', []), 'is_numeric'));
    }

    public function updatedStartsAt(): void
    {
        $this->selected = [];
    }

    public function updatedEndsAt(): void
    {
        $this->selected = [];
    }

    public function render(BookingService $service, ReservationService $workflow): View
    {
        $workflow->expire();
        $parking = Parking::findOrFail($this->parkingId);
        $spaces = $parking->spaces()->orderBy('floor')->orderBy('map_row')->orderBy('map_col')->get();
        $user = auth()->user();
        $detailed = $user?->can('view-dashboard') ?? false;
        $canBook = ! $user || $user->can('use-booking');
        $states = [];
        $prices = [];
        $message = null;
        $blocks = collect();
        try {
            [$start, $end] = $service->period($this->startsAt, $this->endsAt);
            if ($detailed) {
                $ids = $spaces->modelKeys();
                $blocks = SpaceBlock::overlapping($start, $end)
                    ->whereIn('parking_space_id', $ids)
                    ->get()
                    ->keyBy('parking_space_id');
                $busy = Booking::occupied($start, $end)
                    ->whereIn('parking_space_id', $ids)
                    ->get(['parking_space_id', 'status', 'starts_at', 'ends_at'])
                    ->groupBy('parking_space_id');
            } else {
                $free = $parking
                    ->spaces()
                    ->availableDuring($start, $end, ! $user)
                    ->pluck('id')
                    ->flip();
            }

            foreach ($spaces as $space) {
                $prices[$space->id] = $service->price($space->hourly_rate, $start, $end);
                if (! $detailed) {
                    $states[$space->id] =
                        $parking->is_active && $free->has($space->id) ? 'Свободно' : 'Занято';

                    continue;
                }
                $overlaps = $busy->get($space->id, collect());
                $states[$space->id] = match (true) {
                    ! $parking->is_active, ! $space->is_active, $blocks->has($space->id) => 'Недоступно',
                    $overlaps->contains(
                        fn ($b) => $b->status === 'confirmed' && $b->starts_at <= now() && $b->ends_at > now(),
                    ) => 'Занято',
                    $overlaps->contains('status', 'confirmed') => 'Забронировано',
                    $overlaps->isNotEmpty() => 'Временный резерв',
                    default => 'Свободно',
                };
            }
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first();
        }

        $chosen = $spaces->whereIn('id', $this->selected)->sortBy('id');
        $primary = $chosen->firstWhere('is_accessible', true) ?? $chosen->first();
        $selectionChanged =
            count($this->selected) !== $chosen->count() ||
            $chosen->contains(fn ($space) => ($states[$space->id] ?? null) !== 'Свободно');
        $services = $canBook ? AdditionalService::where('active', true)->orderBy('name')->get() : collect();
        $vehicles = $canBook && $user ? $user->vehicles()->orderBy('plate')->get() : collect();
        $discount = $user?->discountFor(DB::table('parking_settings')->find(1)) ?? 0;
        $base = $chosen->sum(fn ($space) => BookingService::cents($prices[$space->id] ?? '0'));
        $sum = $base - intdiv($base * $discount + 50, 100);
        foreach ($services->whereIn('id', $this->extras) as $extra) {
            $sum += BookingService::cents($extra->price);
        }
        $total = BookingService::money($sum);

        return view(
            'livewire.parking-map',
            compact(
                'parking',
                'spaces',
                'states',
                'prices',
                'blocks',
                'message',
                'services',
                'discount',
                'total',
                'selectionChanged',
                'chosen',
                'primary',
                'vehicles',
                'detailed',
                'canBook',
            ),
        );
    }
}
