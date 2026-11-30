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
        $this->selected = array_values((array) old('spaces', []));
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
        $states = [];
        $prices = [];
        $message = null;
        $blocks = collect();
        $busy = collect();
        try {
            [$start, $end] = $service->period($this->startsAt, $this->endsAt);
            $ids = $spaces->modelKeys();
            $blocks = SpaceBlock::overlapping($start, $end)->whereIn('parking_space_id', $ids)->get()->keyBy('parking_space_id');
            $busy = Booking::occupied($start, $end)->whereIn('parking_space_id', $ids)->orderBy('starts_at')->get()->groupBy('parking_space_id');
            foreach ($spaces as $space) {
                $overlaps = $busy->get($space->id, collect());
                $label = 'Свободно';
                if (! $parking->is_active || ! $space->is_active || $blocks->has($space->id)) {
                    $label = 'Недоступно';
                } elseif ($overlaps->contains(fn ($b) => $b->status === 'confirmed' && $b->starts_at <= now() && $b->ends_at > now())) {
                    $label = 'Занято';
                } elseif ($overlaps->contains('status', 'confirmed')) {
                    $label = 'Забронировано';
                } elseif ($overlaps->isNotEmpty()) {
                    $label = 'Временный резерв';
                } elseif (in_array($space->id, $this->selected)) {
                    $label = 'Выбрано';
                }
                $states[$space->id] = $label;
                $prices[$space->id] = $service->price($space->hourly_rate, $start, $end);
            }
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first();
        }
        $services = AdditionalService::where('active', true)->get();
        $settings = DB::table('parking_settings')->find(1);
        $user = auth()->user();
        $discount = $user?->discountFor($settings) ?? 0;
        $base = 0;
        foreach ($spaces as $space) {
            if (($states[$space->id] ?? null) === 'Выбрано') {
                $base += BookingService::cents($prices[$space->id]);
            }
        }
        $sum = $base - intdiv($base * $discount + 50, 100);
        foreach ($services->whereIn('id', $this->extras) as $extra) {
            $sum += BookingService::cents($extra->price);
        }
        $total = BookingService::money($sum);

        $selectionChanged = count($this->selected) !== count(array_keys($states, 'Выбрано'));
        $chosen = $spaces->whereIn('id', $this->selected)->sortBy('id');
        $primary = $chosen->firstWhere('is_accessible', true) ?? $chosen->first();

        return view('livewire.parking-map', compact('parking', 'spaces', 'states', 'prices', 'blocks', 'message', 'services', 'discount', 'total', 'selectionChanged', 'chosen', 'primary') + ['vehicles' => $user?->vehicles()->orderBy('plate')->get() ?? collect()]);
    }
}
