<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SpaceBlock extends Model
{
    protected $fillable = ['parking_space_id', 'user_id', 'starts_at', 'ends_at', 'reason', 'released_at'];

    public const REASONS = [
        'Ремонт',
        'Техническая неисправность',
        'Уборка',
        'Временное ограничение',
        'Использование администрацией',
        'Другая причина',
    ];

    public static function overlapping($start, $end)
    {
        return self::whereNull('released_at')
            ->where('starts_at', '<', $end)
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $start));
    }
}
