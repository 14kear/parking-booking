<?php

namespace App\Http\Controllers;

use App\Models\AdditionalService;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Reservation;
use App\Models\ServiceOrder;
use App\Models\User;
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
        $orders = ServiceOrder::with('service', 'booking.user', 'booking.reservation', 'booking.vehicle', 'booking.parkingSpace.parking', 'employee');
        if ($user->role === 'employee') {
            $orders->where('employee_id', $user->id);
        } elseif (! $user->isStaff()) {
            $orders->whereHas('booking', fn ($q) => $q->where('user_id', $user->id));
        }

        $services = AdditionalService::orderBy('name');
        if (! $user->isStaff()) {
            $services->where('active', true);
        }

        return view('services.index', [
            'orders' => $orders->latest('id')->paginate(20),
            'services' => $services->get(),
            'employees' => $user->isStaff() ? User::where('role', 'employee')->orderBy('name')->get() : collect(),
        ]);
    }

    public function catalog(Request $request, ?AdditionalService $service = null): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('additional_services')->ignore($service?->id)], 'price' => 'required|numeric|decimal:0,2|min:0|max:100000', 'active' => 'required|boolean']);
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
        $data = $request->validate(['service_id' => 'required|integer', 'desired_at' => 'required|date_format:Y-m-d\TH:i', 'comment' => 'nullable|string|max:500']);
        DB::transaction(function () use ($booking, $data) {
            if ($booking->reservation_id) {
                Reservation::lockForUpdate()->findOrFail($booking->reservation_id);
            }
            $booking = Booking::lockForUpdate()->findOrFail($booking->id);
            $desired = CarbonImmutable::parse($data['desired_at'], config('parking.timezone'))->utc();
            if ($booking->status !== 'confirmed' || $desired < now() || $desired < $booking->starts_at || $desired >= $booking->ends_at) {
                throw ValidationException::withMessages(['desired_at' => 'Выберите время в пределах подтверждённой брони']);
            }
            $service = AdditionalService::where('active', true)->lockForUpdate()->findOrFail($data['service_id']);
            $order = ServiceOrder::create(['booking_id' => $booking->id, 'additional_service_id' => $service->id, 'price' => $service->price, 'desired_at' => $desired, 'status' => 'waiting', 'prepaid' => false, 'comment' => $data['comment'] ?? null]);
            AuditLog::record('Заказ услуги', $order, null, 'waiting');
        });

        return back()->with('success', 'Услуга заказана. Оплата на месте');
    }

    public function change(Request $request, ServiceOrder $order): RedirectResponse
    {
        $data = $request->validate(['status' => 'required|in:assigned,accepted,working,done,cancelled', 'employee_id' => 'nullable|integer', 'comment' => 'nullable|string|max:500']);
        DB::transaction(function () use ($request, $order, $data) {
            $order = ServiceOrder::lockForUpdate()->findOrFail($order->id);
            $user = $request->user();
            $status = $data['status'];
            abort_unless($user->isStaff() || ($user->role === 'employee' && $order->employee_id === $user->id), 403);
            $old = $order->status;
            $allowed = [
                'waiting' => ['assigned', 'cancelled'],
                'assigned' => ['assigned', 'accepted', 'cancelled'],
                'accepted' => ['working', 'cancelled'],
                'working' => ['done', 'cancelled'],
            ];
            if (! in_array($status, $allowed[$old] ?? [], true) || $order->booking->status !== 'confirmed') {
                throw ValidationException::withMessages(['status' => 'Этот переход сейчас недоступен']);
            }
            if ($status === 'assigned') {
                abort_unless($user->isStaff(), 403);
                $employee = User::where('role', 'employee')->lockForUpdate()->find($data['employee_id'] ?? 0);
                if (! $employee) {
                    throw ValidationException::withMessages(['employee_id' => 'Выберите сотрудника услуг']);
                }
                $order->employee_id = $employee->id;
            }
            if ($order->prepaid && $status === 'cancelled') {
                throw ValidationException::withMessages(['status' => 'Предоплаченную услугу можно отменить вместе с бронью']);
            }
            $order->status = $status;
            $order->employee_comment = $data['comment'] ?? $order->employee_comment;
            $order->save();
            AuditLog::record('Статус услуги', $order, $old, $status);
        });

        return back()->with('success', 'Заявка обновлена');
    }
}
