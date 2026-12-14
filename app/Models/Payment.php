<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = ['reservation_id', 'amount', 'status', 'completed_at'];

    public const LABELS = [
        'pending' => 'Ожидает оплаты',
        'failed' => 'Неуспешная попытка',
        'paid' => 'Оплачен',
        'cancelled' => 'Отменён',
        'refunded' => 'Возвращён',
    ];

    protected function casts(): array
    {
        return ['completed_at' => 'immutable_datetime'];
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }
}
