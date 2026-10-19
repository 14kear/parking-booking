<?php

namespace App\Http\Controllers;

use App\Http\Requests\BookingRequest;
use App\Models\Booking;
use App\Services\BookingService;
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
        $request->validate(['status' => ['nullable', Rule::in(['upcoming', 'current', 'completed', 'cancelled'])]]);
        $bookings = Booking::with(['user', 'parkingSpace.parking'])
            ->when(! $request->user()->isStaff(), fn ($query) => $query->where('user_id', $request->user()->id))
            ->when($request->status === 'upcoming', fn ($query) => $query->where('status', 'confirmed')->where('starts_at', '>', now()))
            ->when($request->status === 'current', fn ($query) => $query->where('status', 'confirmed')->where('starts_at', '<=', now())->where('ends_at', '>', now()))
            ->when($request->status === 'completed', fn ($query) => $query->where('status', 'confirmed')->where('ends_at', '<=', now()))
            ->when($request->status === 'cancelled', fn ($query) => $query->where('status', 'cancelled'))
            ->orderByDesc('starts_at')->orderByDesc('id')->paginate(15)->withQueryString();

        return view('bookings.index', compact('bookings'));
    }

    public function create(): View
    {
        return view('bookings.form', ['booking' => null]);
    }

    public function store(BookingRequest $request, BookingService $service): RedirectResponse
    {
        $booking = $service->save($request->user(), $request->validated());

        return to_route('bookings.show', $booking)->with('success', 'Бронь подтверждена');
    }

    public function show(Booking $booking): View
    {
        Gate::authorize('manage-booking', $booking);

        return view('bookings.show', ['booking' => $booking->load(['user', 'vehicle', 'parkingSpace.parking'])]);
    }

    public function edit(Booking $booking): View
    {
        Gate::authorize('manage-booking', $booking);
        if ($booking->status !== 'confirmed' || $booking->starts_at->lte(now())) {
            throw ValidationException::withMessages(['booking' => 'Изменить можно только будущую подтверждённую бронь']);
        }

        return view('bookings.form', compact('booking'));
    }

    public function update(BookingRequest $request, Booking $booking, BookingService $service): RedirectResponse
    {
        $service->save($request->user(), $request->validated(), $booking);

        return to_route('bookings.show', $booking)->with('success', 'Бронь обновлена');
    }

    public function cancel(Request $request, Booking $booking, BookingService $service): RedirectResponse
    {
        $service->cancel($request->user(), $booking);

        return to_route('bookings.show', $booking)->with('success', 'Бронь отменена');
    }

    public function destroy(Booking $booking): RedirectResponse
    {
        DB::transaction(function () use ($booking) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if ($booking->status !== 'cancelled') {
                throw ValidationException::withMessages(['booking' => 'Удалять можно только отменённые брони']);
            }
            $booking->delete();
        });

        return to_route('bookings.index')->with('success', 'Запись удалена');
    }
}
