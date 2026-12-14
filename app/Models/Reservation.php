<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Reservation extends Model
{
    protected $fillable = [
        'number',
        'user_id',
        'guest_name',
        'guest_phone',
        'guest_secret',
        'request_key',
        'fingerprint',
        'state',
        'expires_at',
        'base',
        'discount_percent',
        'discount_amount',
        'total',
    ];

    protected $hidden = ['guest_secret', 'guest_phone', 'request_key', 'fingerprint'];

    protected function casts(): array
    {
        return ['expires_at' => 'immutable_datetime', 'guest_phone' => 'encrypted'];
    }

    public const LABELS = [
        'review' => 'Ожидает проверки',
        'confirmation' => 'Ожидает подтверждения',
        'payment' => 'Ожидает оплаты',
        'paid' => 'Оплачено',
        'cancelled' => 'Отменено',
        'expired' => 'Срок резерва истёк',
        'rejected' => 'Отклонено',
    ];

    public const WAITING = ['review', 'confirmation', 'payment'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }

    public function label(): string
    {
        $item = $this->items->first();
        if ($this->state === 'paid' && $item && $item->starts_at->lte(now())) {
            return $item->ends_at->lte(now()) ? 'Завершено' : 'Активно';
        }

        return self::LABELS[$this->state];
    }
}
