<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

#[Fillable(['plate', 'brand', 'model'])]
class Vehicle extends Model
{
    use HasFactory;

    public const ACCESSIBILITY_STATUSES = [
        'rejected' => 'Допуск отклонён',
        'none' => 'Допуск не запрошен',
        'pending' => 'Ожидает подтверждения',
        'approved' => 'Допуск подтверждён',
    ];

    public function saveProof(UploadedFile $image): void
    {
        $path = $image->store('verification', 'local');
        if (! $path) {
            throw ValidationException::withMessages(['proof' => 'Не удалось сохранить изображение']);
        }
        DB::afterRollBack(fn () => Storage::disk('local')->delete($path));
        $previous = $this->proof_path;
        if ($previous) {
            DB::afterCommit(fn () => Storage::disk('local')->delete($previous));
        }
        $this->proof_path = $path;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
