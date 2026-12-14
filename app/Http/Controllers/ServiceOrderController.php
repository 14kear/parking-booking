<?php

namespace App\Http\Controllers;

use App\Models\AdditionalService;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Reservation;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\ServiceDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ServiceOrderController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $services = AdditionalService::orderBy('name');
        if ($user->role === 'admin') {
            return view('services.index', ['services' => $services->get(), 'orders' => null]);
        }

        $orders = ServiceOrder::with([
            'service',
            'booking.user',
            'booking.reservation',
            'booking.vehicle',
            'booking.parkingSpace.parking',
            'employee',
        ]);
        if ($user->role === 'employee') {
            $orders->where('employee_id', $user->id);
        } elseif (! $user->isManager()) {
            $orders->whereHas('booking', fn ($q) => $q->where('user_id', $user->id));
        }

        $waiting = $user->isManager() && $request->boolean('waiting');
        if ($waiting) {
            $orders
                ->where('service_orders.status', 'waiting')
                ->whereHas(
                    'booking',
                    fn ($q) => $q->where('status', 'confirmed')->where('ends_at', '>', now()),
                );
        }

        $orders
            ->join('bookings', 'bookings.id', '=', 'service_orders.booking_id')
            ->select('service_orders.*')
            ->orderByRaw(
                "CASE
                WHEN service_orders.status = 'working' THEN 0
                WHEN service_orders.status IN ('done','cancelled') THEN 2
                WHEN bookings.ends_at <= ? THEN 3
                ELSE 1 END",
                [now()],
            )
            ->orderByRaw('COALESCE(planned_at, desired_at)')
            ->latest('service_orders.id');

        return view('services.index', [
            'orders' => $orders->paginate(20)->withQueryString(),
            'waiting' => $waiting,
            'services' => $services->where('active', true)->get(),
            'employees' => $user->isManager()
                ? User::where('role', 'employee')->orderBy('name')->pluck('name', 'id')->all()
                : [],
        ]);
    }

    public function catalog(Request $request, ?AdditionalService $service = null): RedirectResponse
    {
        Gate::authorize('manage-users');
        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('additional_services')->ignore($service?->id),
            ],
            'price' => 'required|numeric|decimal:0,2|min:0|max:100000',
            'active' => 'required|boolean',
        ]);
        ($service ?? new AdditionalService)->fill($data)->save();

        return back()->with('success', 'Услуга сохранена');
    }

    public function order(Request $request, Booking $booking): RedirectResponse
    {
        if ($booking->reservation_id) {
            Gate::authorize('access-reservation', $booking->reservation);
        } else {
            Gate::authorize('manage-booking', $booking);
        }
        $data = $request->validate([
            'service_id' => 'required|integer',
            'desired_at' => 'required|date_format:Y-m-d\TH:i',
            'comment' => 'nullable|string|max:500',
        ]);
        DB::transaction(function () use ($booking, $data) {
            if ($booking->reservation_id) {
                Reservation::lockForUpdate()->findOrFail($booking->reservation_id);
            }
            $booking = Booking::lockForUpdate()->findOrFail($booking->id);
            $desired = CarbonImmutable::parse($data['desired_at'], config('parking.timezone'))->utc();
            if (
                $booking->status !== 'confirmed' ||
                $desired < now()->startOfMinute() ||
                $desired < $booking->starts_at ||
                $desired >= $booking->ends_at
            ) {
                throw ValidationException::withMessages([
                    'desired_at' => 'Выберите время в пределах подтверждённой брони',
                ]);
            }
            $service = AdditionalService::where('active', true)
                ->lockForUpdate()
                ->findOrFail($data['service_id']);
            if ($desired->addMinutes($service->duration_minutes)->gt($booking->ends_at)) {
                throw ValidationException::withMessages([
                    'desired_at' => "Для услуги нужно {$service->duration_minutes} мин. до конца брони",
                ]);
            }
            $order = ServiceOrder::create([
                'booking_id' => $booking->id,
                'additional_service_id' => $service->id,
                'price' => $service->price,
                'duration_minutes' => $service->duration_minutes,
                'desired_at' => $desired,
                'status' => 'waiting',
                'prepaid' => false,
                'comment' => $data['comment'] ?? null,
            ]);
            AuditLog::record('Заказ услуги', $order, null, 'waiting');
            app(ServiceDispatcher::class)->dispatch($order->id);
        }, 3);

        return back()->with('success', 'Услуга заказана. Оплата на месте');
    }

    public function change(Request $request, ServiceOrder $order): RedirectResponse
    {
        $order->changeStatus($request->user(), $request->only('status', 'employee_id', 'comment'));

        return back()->with('success', 'Заявка обновлена');
    }
}
