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

    public const ROLES = ['admin' => 'Администратор', 'manager' => 'Менеджер', 'client' => 'Клиент', 'employee' => 'Сотрудник услуг'];

    public const VERIFICATIONS = ['none' => 'Не запрошен', 'pending' => 'Ожидает проверки', 'approved' => 'Подтверждён', 'rejected' => 'Отклонён'];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed'];
    }

    public function discountFor(object $settings): int
    {
        if ($this->resident_status !== 'approved') {
            return 0;
        }
        $sameCity = mb_strtolower($this->city) === mb_strtolower($settings->city);
        $sameCountry = mb_strtolower($this->country) === mb_strtolower($settings->country);

        return $sameCity && $sameCountry ? $settings->discount : 0;
    }

    public function isStaff(): bool
    {
        return in_array($this->role, ['admin', 'manager'], true);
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
