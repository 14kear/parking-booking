<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceOrder extends Model
{
    public const LABELS = ['waiting' => 'Ожидает назначения', 'assigned' => 'Назначена', 'accepted' => 'Принята', 'working' => 'Выполняется', 'done' => 'Выполнена', 'cancelled' => 'Отменена'];

    protected $fillable = [
        'booking_id', 'additional_service_id', 'employee_id', 'status', 'price',
        'prepaid', 'desired_at', 'comment', 'employee_comment',
    ];

    protected function casts(): array
    {
        return ['desired_at' => 'immutable_datetime', 'prepaid' => 'boolean'];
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
}
