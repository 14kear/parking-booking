<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['number', 'floor', 'hourly_rate', 'is_accessible', 'is_active'])]
class ParkingSpace extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['floor' => 'integer', 'hourly_rate' => 'decimal:2', 'is_accessible' => 'boolean', 'is_active' => 'boolean'];
    }

    public function parking(): BelongsTo
    {
        return $this->belongsTo(Parking::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
