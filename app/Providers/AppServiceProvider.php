<?php

namespace App\Providers;

use App\Livewire\BookingForm;
use App\Models\Booking;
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
        Gate::define('manage-parkings', fn (User $user): bool => $user->isStaff());
        Gate::define('delete-parkings', fn (User $user): bool => $user->role === 'admin');
        Gate::define('manage-users', fn (User $user): bool => $user->role === 'admin');
        Gate::define('review-accessibility', fn (User $user): bool => $user->isStaff());
        Gate::define('manage-vehicle', fn (User $user, Vehicle $vehicle): bool => $user->isStaff() || $vehicle->user_id === $user->id);
        Gate::define('manage-booking', fn (User $user, Booking $booking): bool => $user->isStaff() || $booking->user_id === $user->id);
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(6)->by($request->ip().'|'.mb_strtolower((string) $request->string('email'))));
        RateLimiter::for('register', fn (Request $request) => Limit::perMinute(6)->by($request->ip()));
        Livewire::component('booking-form', BookingForm::class);
    }
}
