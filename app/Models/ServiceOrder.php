<?php

namespace App\Models;

use App\Services\ServiceDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ServiceOrder extends Model
{
    public const LABELS = [
        'waiting' => 'Ожидает назначения',
        'assigned' => 'Назначена',
        'accepted' => 'Принята',
        'working' => 'Выполняется',
        'done' => 'Выполнена',
        'cancelled' => 'Отменена',
    ];

    public const WORK_STEPS = [
        'assigned' => ['status' => 'accepted', 'label' => 'Принять заявку'],
        'accepted' => ['status' => 'working', 'label' => 'Начать выполнение'],
        'working' => ['status' => 'done', 'label' => 'Завершить'],
    ];

    protected $fillable = [
        'booking_id',
        'additional_service_id',
        'employee_id',
        'status',
        'price',
        'prepaid',
        'desired_at',
        'comment',
        'employee_comment',
        'duration_minutes',
    ];

    protected function casts(): array
    {
        return [
            'prepaid' => 'boolean',
            'desired_at' => 'immutable_datetime',
            'assigned_at' => 'immutable_datetime',
            'planned_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query
            ->whereIn('status', ['assigned', 'accepted', 'working'])
            ->whereHas('booking', fn ($q) => $q->where('status', 'confirmed'))
            ->where(
                fn ($q) => $q
                    ->where('status', 'working')
                    ->orWhereHas('booking', fn ($booking) => $booking->where('ends_at', '>', now())),
            );
    }

    public function expectedEnd(): CarbonImmutable
    {
        $start = $this->started_at ?? $this->planned_at ?? $this->desired_at;

        return $start->addMinutes($this->duration_minutes);
    }

    public function expired(): bool
    {
        return in_array($this->status, ['waiting', 'assigned', 'accepted'], true) &&
            $this->booking->ends_at->lte(now());
    }

    public function label(): string
    {
        if ($this->booking->status === 'held') {
            return 'Ожидает подтверждения брони';
        }

        return $this->expired() ? 'Время брони истекло' : self::LABELS[$this->status];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(AdditionalService::class, 'additional_service_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_id');
    }

    public function isAssignedTo(User $user): bool
    {
        return $user->role === 'employee' && $this->employee_id === $user->id;
    }

    public function changeStatus(User $user, array $input): void
    {
        $data = Validator::make($input, [
            'status' => 'required|in:assigned,accepted,working,done,cancelled',
            'employee_id' => 'nullable|integer',
            'comment' => 'nullable|string|max:500',
        ])->validate();

        DB::transaction(function () use ($user, $data) {
            $dispatcher = app(ServiceDispatcher::class);
            $wait = $dispatcher->lockSchedule();
            $order = self::lockForUpdate()->findOrFail($this->id);
            $status = $data['status'];
            $old = $order->status;
            $authorized = match ($status) {
                'assigned' => $user->isManager(),
                'cancelled' => $user->isManager() || $order->isAssignedTo($user),
                default => $order->isAssignedTo($user),
            };
            abort_unless($authorized, 403);

            if (
                $order->booking->status !== 'confirmed' ||
                $order->expired() ||
                in_array($old, ['done', 'cancelled'], true)
            ) {
                throw ValidationException::withMessages(['status' => 'Этот заказ уже нельзя изменить']);
            }

            if ($status === 'assigned') {
                if (! in_array($old, ['waiting', 'assigned', 'accepted'], true)) {
                    throw ValidationException::withMessages(['status' => 'Сотрудник уже выполняет заказ']);
                }
                $employeeId = (int) ($data['employee_id'] ?? 0);
                if ($employeeId < 1 || $employeeId === $order->employee_id) {
                    throw ValidationException::withMessages(['employee_id' => 'Выберите нового исполнителя']);
                }
                if (! $dispatcher->assign($order, $wait, $employeeId)) {
                    throw ValidationException::withMessages([
                        'employee_id' => 'Нет подходящей смены или свободного времени в пределах брони',
                    ]);
                }
            } elseif ($status === 'cancelled') {
                if ($order->prepaid) {
                    throw ValidationException::withMessages([
                        'status' => 'Предоплаченную услугу можно отменить вместе с бронью',
                    ]);
                }
            } elseif ((self::WORK_STEPS[$old]['status'] ?? null) !== $status) {
                throw ValidationException::withMessages(['status' => 'Этот переход сейчас недоступен']);
            }

            if ($status === 'working') {
                $dispatcher->start($order);
            }
            if ($status === 'done') {
                $order->finished_at = now();
            }
            $order->status = $status;
            $order->employee_comment = $data['comment'] ?? $order->employee_comment;
            $order->save();
            AuditLog::record('Статус услуги', $order, $old, $status);
        }, 3);
    }
}
