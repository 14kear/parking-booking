<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Booking extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'hourly_rate' => 'decimal:2',
            'total_price' => 'decimal:2',
            'version' => 'integer',
        ];
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(ServiceOrder::class);
    }

    public function scopeOccupied($query, $start, $end)
    {
        return $query
            ->whereIn('status', ['confirmed', 'held'])
            ->where('starts_at', '<', $end)
            ->where('ends_at', '>', $start);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function parkingSpace(): BelongsTo
    {
        return $this->belongsTo(ParkingSpace::class);
    }

    public function statusLabel(): string
    {
        if ($this->reservation_id) {
            return $this->reservation->label();
        }
        if ($this->status === 'cancelled') {
            return 'Отменена';
        }
        if ($this->ends_at->isPast()) {
            return 'Завершена';
        }

        return $this->starts_at->isPast() ? 'Идёт сейчас' : 'Подтверждена';
    }
}
