<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'address', 'type', 'is_active'])]
class Parking extends Model
{
    use HasFactory;

    public const TYPES = [
        'outdoor' => 'Уличная',
        'underground' => 'Подземная',
        'multilevel' => 'Наземная многоуровневая',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function spaces(): HasMany
    {
        return $this->hasMany(ParkingSpace::class);
    }
}
