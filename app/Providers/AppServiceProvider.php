<?php

namespace App\Providers;

use App\Livewire\BookingForm;
use App\Livewire\ParkingMap;
use App\Livewire\ServiceOrderCard;
use App\Models\Booking;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::define(
            'use-booking',
            fn (User $user): bool => in_array($user->role, ['client', 'manager'], true),
        );
        Gate::define('manage-parkings', fn (User $user): bool => $user->isManager());
        Gate::define(
            'view-dashboard',
            fn (User $user): bool => in_array($user->role, ['manager', 'admin', 'employee'], true),
        );
        Gate::define('manage-users', fn (User $user): bool => $user->role === 'admin');
        Gate::define('review-accessibility', fn (User $user): bool => $user->isManager());
        Gate::define(
            'manage-vehicle',
            fn (User $user, Vehicle $vehicle): bool => $user->isManager() ||
                ($user->role === 'client' && $vehicle->user_id === $user->id),
        );
        Gate::define(
            'manage-booking',
            fn (User $user, Booking $booking): bool => $user->isManager() ||
                ($user->role === 'client' && $booking->user_id === $user->id),
        );
        Gate::define('access-reservation', function (?User $user, Reservation $reservation): bool {
            if (in_array($user?->role, ['admin', 'employee'], true)) {
                return false;
            }
            if ($user?->isManager()) {
                return true;
            }
            if ($reservation->user_id) {
                return $reservation->user_id === $user?->id;
            }

            return session()->has('guest_access.'.$reservation->id);
        });
        RateLimiter::for(
            'login',
            fn (Request $request) => Limit::perMinute(6)->by(
                $request->ip().'|'.mb_strtolower((string) $request->string('email')),
            ),
        );
        RateLimiter::for('register', fn (Request $request) => Limit::perMinute(6)->by($request->ip()));
        Livewire::component('service-order-card', ServiceOrderCard::class);
        Livewire::component('parking-map', ParkingMap::class);
        Livewire::component('booking-form', BookingForm::class);
    }
}
