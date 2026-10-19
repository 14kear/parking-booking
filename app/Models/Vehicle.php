<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['plate', 'brand', 'model'])]
class Vehicle extends Model
{
    use HasFactory;

    public const ACCESSIBILITY_STATUSES = [
        'none' => 'Допуск не запрошен',
        'pending' => 'Ожидает подтверждения',
        'approved' => 'Допуск подтверждён',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
