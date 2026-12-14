<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'action',
        'subject_type',
        'subject_id',
        'old_value',
        'new_value',
        'created_at',
    ];

    public const SUBJECTS = [
        'User' => 'Пользователь',
        'Vehicle' => 'Автомобиль',
        'Booking' => 'Бронь места',
        'Reservation' => 'Заявка',
        'Payment' => 'Платёж',
        'ServiceOrder' => 'Заказ услуги',
        'Shift' => 'Смена',
        'ParkingSpace' => 'Место',
        'SpaceBlock' => 'Ограничение',
    ];

    public function displayValue(?string $value): string
    {
        $labels = match ($this->subject_type) {
            'ServiceOrder' => ServiceOrder::LABELS,
            'User' => User::VERIFICATIONS,
            'Vehicle' => Vehicle::ACCESSIBILITY_STATUSES,
            'Booking' => ['confirmed' => 'Подтверждена', 'cancelled' => 'Отменена'],
            default => [],
        };

        return $labels[$value] ?? ($value ?? '—');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public static function record(
        string $action,
        Model $object,
        ?string $old = null,
        ?string $new = null,
    ): void {
        self::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'subject_type' => class_basename($object),
            'subject_id' => $object->getKey(),
            'old_value' => $old,
            'new_value' => $new,
            'created_at' => now(),
        ]);
    }
}
