<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ServiceOrder;
use App\Models\Shift;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ServiceDispatcher
{
    public function lockSchedule(): int
    {
        return DB::table('parking_settings')->where('id', 1)->lockForUpdate()->value('max_wait_minutes');
    }

    public function dispatchWaiting(): void
    {
        ServiceOrder::where('status', 'waiting')
            ->whereHas(
                'booking',
                fn ($query) => $query->where('status', 'confirmed')->where('ends_at', '>', now()),
            )
            ->orderBy('desired_at')
            ->orderBy('id')
            ->pluck('id')
            ->each(fn ($id) => $this->dispatch($id));
    }

    public function dispatch(int $id): void
    {
        DB::transaction(function () use ($id) {
            $wait = $this->lockSchedule();
            $order = ServiceOrder::lockForUpdate()->find($id);
            if ($order?->status !== 'waiting' || $order->booking->status !== 'confirmed') {
                return;
            }
            if ($this->assign($order, $wait)) {
                $order->status = 'assigned';
                $order->save();
                AuditLog::record('Автоназначение услуги', $order, null, $order->employee->name);
            }
        }, 3);
    }

    public function assign(ServiceOrder $order, int $wait, ?int $employeeId = null): bool
    {
        $now = CarbonImmutable::now()->startOfMinute();
        $desired = $order->desired_at->max($now)->max($order->booking->starts_at);
        $deadline = ($employeeId ? $desired : $order->desired_at)->addMinutes($wait);
        if ($deadline->lt($now)) {
            return false;
        }
        $shifts = Shift::where('starts_at', '<=', $employeeId ? $desired : $now)
            ->where('ends_at', '>', $desired)
            ->when($employeeId, fn ($q) => $q->where('employee_id', $employeeId))
            ->get()
            ->keyBy('employee_id');

        if ($shifts->isEmpty()) {
            return false;
        }

        $people = User::where('role', 'employee')
            ->whereKey($shifts->keys())
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        $busy = ServiceOrder::active()
            ->whereIn('employee_id', $people->modelKeys())
            ->orderBy('planned_at')
            ->get()
            ->groupBy('employee_id');
        $last = ServiceOrder::whereIn('employee_id', $people->modelKeys())
            ->whereNotNull('assigned_at')
            ->distinct('employee_id')
            ->orderBy('employee_id')
            ->orderByDesc('assigned_at')
            ->orderByDesc('id')
            ->get(['employee_id', 'assigned_at', 'id'])
            ->keyBy('employee_id');

        $best = null;
        foreach ($people as $person) {
            $tasks = $busy->get($person->id, collect());
            $slot = $this->nextSlot($tasks, $now, $desired, $order->duration_minutes);
            if (! $slot || $slot->gt($deadline)) {
                continue;
            }
            $end = $slot->addMinutes($order->duration_minutes);
            if ($end->gt($order->booking->ends_at) || $end->gt($shifts[$person->id]->ends_at)) {
                continue;
            }
            $recent = $last->get($person->id);
            $priority = [$slot, $tasks->count(), $recent?->assigned_at, $recent?->id];
            if ($best === null || $priority < $best) {
                $best = $priority;
                $order->employee_id = $person->id;
                $order->planned_at = $slot;
                $order->assigned_at = now();
            }
        }

        return $best !== null;
    }

    private function nextSlot(
        Collection $tasks,
        CarbonImmutable $now,
        CarbonImmutable $desired,
        int $minutes,
    ): ?CarbonImmutable {
        $free = $now;
        foreach ($tasks->sortBy(fn ($task) => $task->status !== 'working') as $task) {
            if ($task->status === 'working') {
                $free = $task->expectedEnd();
                if ($free->lte($now)) {
                    return null;
                }

                continue;
            }
            $start = $task->planned_at->max($free);
            if ($desired->max($free)->addMinutes($minutes)->lte($start)) {
                break;
            }
            $free = $start->addMinutes($task->duration_minutes);
        }

        return $desired->max($free);
    }

    public function start(ServiceOrder $order): void
    {
        $now = CarbonImmutable::now()->startOfMinute();
        $end = $now->addMinutes($order->duration_minutes);
        $onShift = Shift::where('employee_id', $order->employee_id)
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>=', $end)
            ->exists();
        if (
            ! $onShift ||
            $now->lt($order->planned_at) ||
            $now->lt($order->booking->starts_at) ||
            $end->gt($order->booking->ends_at)
        ) {
            throw ValidationException::withMessages([
                'status' => 'Начать можно с планового времени в пределах смены и брони',
            ]);
        }
        if (
            ServiceOrder::active()
                ->where('employee_id', $order->employee_id)
                ->where('status', 'working')
                ->exists()
        ) {
            throw ValidationException::withMessages(['status' => 'Сначала завершите текущую услугу']);
        }
        $conflict = ServiceOrder::active()
            ->where('employee_id', $order->employee_id)
            ->whereKeyNot($order->id)
            ->where('planned_at', '<', $end)
            ->whereRaw("planned_at + duration_minutes * interval '1 minute' > ?", [$now])
            ->first();
        if ($conflict) {
            throw ValidationException::withMessages([
                'status' => "Время пересекается с заданием №{$conflict->id}. Обратитесь к менеджеру для переназначения",
            ]);
        }

        $order->started_at = $now;
    }
}
