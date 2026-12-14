<?php

namespace App\Http\Controllers;

use App\Models\AdditionalService;
use App\Models\AuditLog;
use App\Models\ServiceOrder;
use App\Models\Shift;
use App\Models\User;
use App\Services\ServiceDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ShiftController extends Controller
{
    public function __construct(private ServiceDispatcher $dispatcher) {}

    public function index(Request $request): View
    {
        $manager = $request->user()->isManager();
        abort_unless($manager || $request->user()->role === 'employee', 403);
        $request->validate(['week' => 'nullable|date_format:Y-m-d']);
        $tz = config('parking.timezone');
        $week = CarbonImmutable::parse($request->input('week'), $tz)->startOfWeek();
        $employees = User::where('role', 'employee')
            ->when(! $manager, fn ($q) => $q->whereKey($request->user()->id))
            ->orderBy('name')
            ->get();
        $shifts = Shift::whereIn('employee_id', $employees->modelKeys())
            ->where('starts_at', '<', $week->addWeek()->utc())
            ->where('ends_at', '>', $week->utc())
            ->orderBy('starts_at')
            ->get()
            ->groupBy('employee_id');
        $onDuty = Shift::whereIn('employee_id', $employees->modelKeys())
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>', now())
            ->get()
            ->keyBy('employee_id');
        $orders = ServiceOrder::active()
            ->whereIn('employee_id', $employees->modelKeys())
            ->orderBy('planned_at')
            ->get()
            ->groupBy('employee_id');
        $services = $manager ? AdditionalService::orderBy('name')->get() : [];
        $wait = DB::table('parking_settings')->value('max_wait_minutes');

        return view(
            'services.shifts',
            compact('manager', 'tz', 'week', 'employees', 'shifts', 'onDuty', 'orders', 'services', 'wait'),
        );
    }

    public function save(Request $request, ?Shift $shift = null): RedirectResponse
    {
        $data = $request->validate([
            'employee_id' => 'required|integer',
            'starts_at' => 'required|date_format:Y-m-d\\TH:i',
            'ends_at' => 'required|date_format:Y-m-d\\TH:i|after:starts_at',
        ]);
        $start = CarbonImmutable::parse($data['starts_at'], config('parking.timezone'));
        $end = CarbonImmutable::parse($data['ends_at'], config('parking.timezone'));
        if ($end->gt($start->addDay())) {
            throw ValidationException::withMessages(['ends_at' => 'Смена не может длиться больше суток']);
        }
        DB::transaction(function () use ($shift, $data, $start, $end) {
            $this->dispatcher->lockSchedule();
            $person = User::where('role', 'employee')->lockForUpdate()->findOrFail($data['employee_id']);
            $shift = $shift ? Shift::lockForUpdate()->findOrFail($shift->id) : new Shift;
            if ($shift->exists) {
                $this->checkOrders($shift, $person->id, $start, $end);
            }
            if (
                Shift::where('employee_id', $person->id)
                    ->when($shift->exists, fn ($query) => $query->whereKeyNot($shift->id))
                    ->where('starts_at', '<', $end->utc())
                    ->where('ends_at', '>', $start->utc())
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'starts_at' => 'У сотрудника уже есть смена в это время',
                ]);
            }
            $shift
                ->fill(['employee_id' => $person->id, 'starts_at' => $start->utc(), 'ends_at' => $end->utc()])
                ->save();
            AuditLog::record('Сохранение смены', $shift, null, $person->name);
        }, 3);
        $this->dispatcher->dispatchWaiting();

        return to_route('shifts.index', ['week' => $start->toDateString()])->with(
            'success',
            'Смена сохранена',
        );
    }

    public function destroy(Shift $shift): RedirectResponse
    {
        DB::transaction(function () use ($shift) {
            $this->dispatcher->lockSchedule();
            $shift = Shift::lockForUpdate()->findOrFail($shift->id);
            $this->checkOrders($shift);
            AuditLog::record('Удаление смены', $shift, $shift->employee->name);
            $shift->delete();
        }, 3);

        return back()->with('success', 'Смена удалена');
    }

    private function checkOrders(
        Shift $shift,
        ?int $employee = null,
        ?CarbonImmutable $start = null,
        ?CarbonImmutable $end = null,
    ): void {
        $tasks = ServiceOrder::active()
            ->where('employee_id', $shift->employee_id)
            ->where('planned_at', '>=', $shift->starts_at)
            ->where('planned_at', '<', $shift->ends_at)
            ->get();
        foreach ($tasks as $task) {
            if (
                $employee !== $shift->employee_id ||
                ! $start || ! $end ||
                $start->gt($task->planned_at) ||
                $end->lt($task->expectedEnd())
            ) {
                throw ValidationException::withMessages([
                    'shift' => "На эту смену назначена услуга №{$task->id}. Сначала переназначьте или завершите её",
                ]);
            }
        }
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'max_wait_minutes' => 'required|integer|between:0,240',
            'duration' => 'sometimes|array',
            'duration.*' => 'required|integer|between:1,480',
        ]);
        DB::transaction(function () use ($data) {
            foreach ($data['duration'] ?? [] as $id => $minutes) {
                abort_unless(is_int($id), 422);
                AdditionalService::whereKey($id)->update(['duration_minutes' => $minutes]);
            }
            DB::table('parking_settings')
                ->where('id', 1)
                ->update(['max_wait_minutes' => $data['max_wait_minutes']]);
        }, 3);
        $this->dispatcher->dispatchWaiting();

        return back()->with('success', 'Условия назначения обновлены');
    }
}
