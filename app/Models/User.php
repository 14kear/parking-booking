<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $attributes = ['resident_status' => 'none'];

    public const ROLES = [
        'admin' => 'Администратор',
        'manager' => 'Менеджер',
        'client' => 'Клиент',
        'employee' => 'Сотрудник услуг',
    ];

    public const VERIFICATIONS = [
        'none' => 'Не запрошен',
        'pending' => 'Ожидает проверки',
        'approved' => 'Подтверждён',
        'rejected' => 'Отклонён',
    ];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed'];
    }

    public function discountFor(object $settings): int
    {
        if ($this->role !== 'client') {
            return 0;
        }
        $resident =
            $this->resident_status === 'approved' &&
            mb_strtolower((string) $this->city) === mb_strtolower($settings->city) &&
            mb_strtolower((string) $this->country) === mb_strtolower($settings->country);

        return max((int) $this->personal_discount, $resident ? $settings->discount : 0);
    }

    public function isManager(): bool
    {
        return $this->role === 'manager';
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
