<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\ParkingController;
use App\Http\Controllers\ParkingSpaceController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VehicleController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', fn (Request $request) => to_route($request->user() ? 'parkings.index' : 'login'));

Route::middleware('guest')->group(function () {
    Route::get('/register', [AuthController::class, 'registerForm'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register')->name('register.store');
    Route::get('/login', [AuthController::class, 'loginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::resource('parkings', ParkingController::class)->only('index');
    Route::resource('parkings', ParkingController::class)->only(['create', 'store', 'edit', 'update'])->middleware('can:manage-parkings');
    Route::resource('parkings', ParkingController::class)->only('destroy')->middleware('can:delete-parkings');

    Route::resource('parkings.spaces', ParkingSpaceController::class)->only('index')->scoped();
    Route::resource('parkings.spaces', ParkingSpaceController::class)->only(['create', 'store', 'edit', 'update'])->scoped()->middleware('can:manage-parkings');
    Route::resource('parkings.spaces', ParkingSpaceController::class)->only('destroy')->scoped()->middleware('can:delete-parkings');

    Route::patch('/vehicles/{vehicle}/accessibility', [VehicleController::class, 'review'])->middleware('can:review-accessibility')->name('vehicles.review');
    Route::resource('vehicles', VehicleController::class)->except('show');

    Route::patch('/bookings/{booking}/cancel', [BookingController::class, 'cancel'])->name('bookings.cancel');
    Route::resource('bookings', BookingController::class)->except('destroy');
    Route::resource('bookings', BookingController::class)->only('destroy')->middleware('can:manage-users');
    Route::resource('users', UserController::class)->except('show')->middleware('can:manage-users');
});
