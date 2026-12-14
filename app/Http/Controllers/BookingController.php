<?php

namespace App\Http\Controllers;

use App\Http\Requests\BookingRequest;
use App\Models\AdditionalService;
use App\Models\Booking;
use App\Services\BookingService;
use App\Services\ReservationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BookingController extends Controller
{
    public function index(Request $request): View
    {
        app(ReservationService::class)->expire();
        $request->validate([
            'status' => ['nullable', Rule::in(['upcoming', 'current', 'completed', 'cancelled'])],
        ]);

        $user = $request->user();
        $query = Booking::with(['user', 'parkingSpace.parking', 'reservation.items']);

        if (! $user->isManager()) {
            $query->where('user_id', $user->id);
        }

        $now = now();

        switch ($request->input('status')) {
            case 'upcoming':
                $query->where('status', 'confirmed')->where('starts_at', '>', $now);
                break;

            case 'current':
                $query
                    ->where('status', 'confirmed')
                    ->where('starts_at', '<=', $now)
                    ->where('ends_at', '>', $now);
                break;

            case 'completed':
                $query->where('status', 'confirmed')->where('ends_at', '<=', $now);
                break;

            case 'cancelled':
                $query->where('status', 'cancelled');
                break;
        }

        $bookings = $query->orderByDesc('starts_at')->orderByDesc('id')->paginate(15)->withQueryString();

        return view('bookings.index', ['bookings' => $bookings]);
    }

    public function show(Booking $booking): View
    {
        Gate::authorize('manage-booking', $booking);

        return view('bookings.show', [
            'booking' => $booking->load(['user', 'vehicle', 'parkingSpace.parking', 'reservation']),
            'services' => AdditionalService::where('active', true)->get(),
        ]);
    }

    public function edit(Booking $booking): View|RedirectResponse
    {
        Gate::authorize('manage-booking', $booking);
        if ($booking->reservation_id) {
            return to_route('reservations.show', $booking->reservation->number);
        }
        if ($booking->status !== 'confirmed' || $booking->starts_at->lte(now())) {
            throw ValidationException::withMessages([
                'booking' => 'Изменить можно только будущую подтверждённую бронь',
            ]);
        }

        return view('bookings.form', compact('booking'));
    }

    public function update(
        BookingRequest $request,
        Booking $booking,
        BookingService $service,
    ): RedirectResponse {
        $service->update($request->user(), $booking, $request->validated());

        return to_route('bookings.show', $booking)->with('success', 'Бронь обновлена');
    }

    public function cancel(Request $request, Booking $booking, BookingService $service): RedirectResponse
    {
        if ($booking->reservation_id) {
            Gate::authorize('manage-booking', $booking);
            app(ReservationService::class)->cancel($booking->reservation, $request->user());
        } else {
            $service->cancel($request->user(), $booking);
        }

        return to_route('bookings.show', $booking)->with('success', 'Бронь отменена');
    }

    public function destroy(Booking $booking): RedirectResponse
    {
        DB::transaction(function () use ($booking) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if ($booking->reservation_id || $booking->orders()->exists()) {
                throw ValidationException::withMessages([
                    'booking' => 'Запись связана с заявкой или услугой и сохраняется в истории',
                ]);
            }
            if ($booking->status !== 'cancelled') {
                throw ValidationException::withMessages([
                    'booking' => 'Удалять можно только отменённые брони',
                ]);
            }
            $booking->delete();
        });

        return to_route('bookings.index')->with('success', 'Запись удалена');
    }
}
