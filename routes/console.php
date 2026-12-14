<?php

use App\Services\ReservationService;
use App\Services\ServiceDispatcher;
use Illuminate\Support\Facades\Schedule;

Schedule::call(fn () => app(ReservationService::class)->expire())
    ->name('expire-parking-reservations')
    ->everyMinute()
    ->withoutOverlapping();
Schedule::call(fn () => app(ServiceDispatcher::class)->dispatchWaiting())
    ->name('dispatch-services')
    ->everyMinute()
    ->withoutOverlapping();
