<?php

namespace App\Http\Controllers;

use App\Models\AdditionalService;
use App\Models\Booking;
use App\Models\Parking;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ServiceOrder;
use App\Models\Shift;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\DashboardPeriod;
use App\Services\ReservationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, ReservationService $reservations): View
    {
        $user = $request->user();
        $data = $request->validate([
            'period' => ['sometimes', Rule::in(array_keys(DashboardPeriod::LABELS))],
        ]);
        $period = new DashboardPeriod($data['period'] ?? 'month');
        if ($user->role === 'manager') {
            $reservations->expire();
        }

        $dashboard = match ($user->role) {
            'admin' => $this->admin($period),
            'manager' => $this->parking($period) + $this->orders($period),
            'employee' => $this->orders($period, $user) + $this->shiftSummary($user),
            default => abort(403),
        };

        return view(
            'operations.dashboard',
            $dashboard + [
                'period' => $period,
                'labels' => $period->labels(),
                'role' => $user->role,
                'title' => match ($user->role) {
                    'manager' => 'Обзор парковок',
                    'employee' => 'Моя смена',
                    'admin' => 'Администрирование',
                },
            ],
        );
    }

    private function shiftSummary(User $employee): array
    {
        $shift = Shift::where('employee_id', $employee->id)
            ->where('ends_at', '>', now())
            ->orderBy('starts_at')
            ->first();

        $task = ServiceOrder::active()
            ->where('employee_id', $employee->id)
            ->with('service', 'booking.parkingSpace.parking')
            ->orderByRaw('started_at DESC NULLS LAST')
            ->orderBy('planned_at')
            ->first();

        return compact('shift', 'task');
    }

    private function admin(DashboardPeriod $period): array
    {
        $roles = User::selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role');

        return [
            'metrics' => [
                'Аккаунты' => $roles->sum(),
                'Сотрудники услуг' => $roles->get('employee', 0),
                'Менеджеры' => $roles->get('manager', 0),
                'Виды услуг' => AdditionalService::count(),
            ],
            'registrations' => $period->counts(User::query()),
        ];
    }

    private function parking(DashboardPeriod $period): array
    {
        $occupancy = $period->occupancy();
        $bookings = $period->counts(Reservation::query());
        $standalone = $period->counts(Booking::whereNull('reservation_id'));
        foreach ($standalone as $index => $count) {
            $bookings[$index] += $count;
        }

        $active = Booking::where('status', 'confirmed')
            ->where('starts_at', '<=', $period->end)
            ->where('ends_at', '>', $period->end);
        $activeCount =
            (clone $active)->whereNull('reservation_id')->count() +
            $active->distinct()->count('reservation_id');

        $revenue = Payment::where('status', 'paid')
            ->where('completed_at', '>', $period->start)
            ->where('completed_at', '<=', $period->end)
            ->sum('amount');

        return [
            'bookings' => $bookings,
            'occupancy' => $occupancy,
            'metrics' => [
                'Свободно сейчас' => last($occupancy['Свободно']),
                'Занято и в резерве' => last($occupancy['Занято']),
                'Недоступно' => last($occupancy['Недоступно']),
                'Активные брони' => $activeCount,
            ],
            'parkings' => Parking::count(),
            'revenue' => number_format($revenue, 2, ',', ' '),
            'awaitingPayment' => Reservation::where('state', 'payment')->count(),
            'awaitingConfirmation' => Reservation::where('state', 'confirmation')->count(),
            'vehicles' => Vehicle::where('accessibility_status', 'pending')->count(),
            'residents' => User::where('role', 'client')->where('resident_status', 'pending')->count(),
        ];
    }

    private function orders(DashboardPeriod $period, ?User $employee = null): array
    {
        $orders = ServiceOrder::query();
        if ($employee) {
            $orders->where('employee_id', $employee->id);
        }

        $done = $period->counts((clone $orders)->where('status', 'done'), 'finished_at');
        $active = $orders
            ->active()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        if ($employee) {
            $workload = ['Ожидают принятия' => $active->get('assigned', 0)];
        } else {
            $waiting = ServiceOrder::where('status', 'waiting')
                ->whereHas(
                    'booking',
                    fn ($query) => $query->where('status', 'confirmed')->where('ends_at', '>', $period->end),
                )
                ->count();
            $workload = ['Без исполнителя' => $waiting, 'Назначены' => $active->get('assigned', 0)];
        }
        $workload['Приняты'] = $active->get('accepted', 0);
        $workload['Выполняются'] = $active->get('working', 0);

        return ['done' => $done, 'workload' => $workload];
    }
}
