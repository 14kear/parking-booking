<?php

namespace App\Livewire;

use App\Models\Booking;
use App\Models\Parking;
use App\Models\SpaceBlock;
use App\Services\BookingService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class BookingForm extends Component
{
    #[Locked]
    public ?int $bookingId = null;

    #[Locked]
    public string $requestToken;

    #[Locked]
    public int $version = 1;

    public string $parkingId = '';

    public string $vehicleId = '';

    public string $parkingSpaceId = '';

    public string $startsAt = '';

    public string $endsAt = '';

    public bool $accessibleOnly = false;

    public function mount(?Booking $booking = null): void
    {
        if ($booking?->exists) {
            Gate::authorize('manage-booking', $booking);
            $this->bookingId = $booking->id;
            $this->version = (int) old('version', $booking->version);
        }
        $start = now(config('parking.timezone'))->addHour()->startOfHour();
        $this->startsAt = old(
            'starts_at',
            $booking?->starts_at?->setTimezone(config('parking.timezone'))->format('Y-m-d\TH:i') ??
                $start->format('Y-m-d\TH:i'),
        );
        $this->endsAt = old(
            'ends_at',
            $booking?->ends_at?->setTimezone(config('parking.timezone'))->format('Y-m-d\TH:i') ??
                $start->addHour()->format('Y-m-d\TH:i'),
        );
        $this->parkingId = (string) old(
            'parking_id',
            $booking?->parkingSpace?->parking_id ?? request('parking', ''),
        );
        $this->vehicleId = (string) old('vehicle_id', $booking?->vehicle_id ?? '');
        $this->parkingSpaceId = (string) old('parking_space_id', $booking?->parking_space_id ?? '');
        $this->requestToken = old('request_token', (string) Str::uuid());
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['parkingId', 'vehicleId', 'startsAt', 'endsAt', 'accessibleOnly'], true)) {
            $this->parkingSpaceId = '';
        }
    }

    public function render(BookingService $service): View
    {
        abort_unless(auth()->check(), 403);
        $booking = $this->bookingId ? Booking::findOrFail($this->bookingId) : null;
        if ($booking) {
            Gate::authorize('manage-booking', $booking);
        }
        $owner = $booking?->user ?? auth()->user();
        $vehicles = $owner->vehicles()->orderBy('plate')->get();
        $vehicle = $vehicles->firstWhere('id', $this->vehicleId);
        $parkings = Parking::where('is_active', true)->orderBy('name')->get();
        $parking = $parkings->firstWhere('id', $this->parkingId);
        $spaces = collect();
        $periodError = null;
        $total = null;
        try {
            [$start, $end] = $service->period($this->startsAt, $this->endsAt);
            if ($parking && $vehicle) {
                $vehicleBusy = $vehicle
                    ->bookings()
                    ->occupied($start, $end)
                    ->when($booking, fn ($query) => $query->where('id', '!=', $booking->id))
                    ->exists();
                if ($vehicleBusy) {
                    $periodError = 'У автомобиля уже есть бронь на это время';
                } else {
                    $spaces = $parking
                        ->spaces()
                        ->where('is_active', true)
                        ->when(
                            $vehicle->accessibility_status !== 'approved',
                            fn ($query) => $query->where('is_accessible', false),
                        )
                        ->whereNotIn(
                            'parking_spaces.id',
                            SpaceBlock::overlapping($start, $end)->select('parking_space_id'),
                        )
                        ->when($this->accessibleOnly, fn ($query) => $query->where('is_accessible', true))
                        ->whereDoesntHave(
                            'bookings',
                            fn ($query) => $query
                                ->occupied($start, $end)
                                ->when($booking, fn ($query) => $query->where('id', '!=', $booking->id)),
                        )
                        ->orderBy('floor')
                        ->orderBy('number')
                        ->get();
                    if ($selected = $spaces->firstWhere('id', $this->parkingSpaceId)) {
                        $total = $service->price($selected->hourly_rate, $start, $end);
                    }
                }
            }
        } catch (ValidationException $error) {
            $periodError = collect($error->errors())->flatten()->first();
        }

        return view(
            'livewire.booking-form',
            compact('booking', 'owner', 'vehicles', 'vehicle', 'parkings', 'spaces', 'periodError', 'total'),
        );
    }
}
