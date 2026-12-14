<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['number', 'floor', 'map_row', 'map_col', 'hourly_rate', 'is_accessible', 'is_active'])]
class ParkingSpace extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'floor' => 'integer',
            'hourly_rate' => 'decimal:2',
            'is_accessible' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ParkingSpace $space) {
            if ($space->map_row && $space->map_col) {
                return;
            }
            $last = self::where('parking_id', $space->parking_id)
                ->where('floor', $space->floor)
                ->orderByDesc('map_row')
                ->orderByDesc('map_col')
                ->first();
            $space->map_row = $last?->map_row ?? 1;
            $space->map_col = ($last?->map_col ?? 0) + 1;
            if ($space->map_col > 6) {
                $space->map_row++;
                $space->map_col = 1;
            }
        });
    }

    public function scopeAvailableDuring(
        Builder $query,
        CarbonImmutable $start,
        CarbonImmutable $end,
        bool $guest,
    ): Builder {
        return $query
            ->where('is_active', true)
            ->when($guest, fn ($q) => $q->where('is_accessible', false))
            ->whereDoesntHave('bookings', fn ($q) => $q->occupied($start, $end))
            ->whereNotIn(
                'parking_spaces.id',
                SpaceBlock::overlapping($start, $end)->select('parking_space_id'),
            );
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
