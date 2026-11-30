<?php

namespace App\Providers;

use App\Livewire\BookingForm;
use App\Livewire\ParkingMap;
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
        Gate::define('use-booking', fn (User $user): bool => $user->role !== 'employee');
        Gate::define('manage-parkings', fn (User $user): bool => $user->isStaff());
        Gate::define('delete-parkings', fn (User $user): bool => $user->role === 'admin');
        Gate::define('manage-users', fn (User $user): bool => $user->role === 'admin');
        Gate::define('review-accessibility', fn (User $user): bool => $user->isStaff());
        Gate::define('manage-vehicle', fn (User $user, Vehicle $vehicle): bool => $user->isStaff() || $vehicle->user_id === $user->id);
        Gate::define('manage-booking', fn (User $user, Booking $booking): bool => $user->isStaff() || ($user->role !== 'employee' && $booking->user_id === $user->id));
        Gate::define('access-reservation', function (?User $user, Reservation $reservation): bool {
            if ($user?->role === 'employee') {
                return false;
            }
            if ($user?->isStaff()) {
                return true;
            }
            if ($reservation->user_id) {
                return $reservation->user_id === $user?->id;
            }

            return session()->has('guest_access.'.$reservation->id);
        });
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(6)->by($request->ip().'|'.mb_strtolower((string) $request->string('email'))));
        RateLimiter::for('register', fn (Request $request) => Limit::perMinute(6)->by($request->ip()));
        Livewire::component('parking-map', ParkingMap::class);
        Livewire::component('booking-form', BookingForm::class);
    }
}
