<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\OperationsController;
use App\Http\Controllers\ParkingController;
use App\Http\Controllers\ParkingSpaceController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\ServiceOrderController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VehicleController;
use App\Models\Parking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    return to_route($request->user()?->can('view-dashboard') ? 'dashboard' : 'parkings.index');
})->name('home');
Route::get('/parkings', [ParkingController::class, 'index'])->name('parkings.index');
Route::get('/parkings/{parking}/map', fn (Parking $parking) => view('map', compact('parking')))->name('map');
Route::get('/bookings/create', [ReservationController::class, 'create'])->name('bookings.create');
Route::post('/bookings', [ReservationController::class, 'store'])
    ->middleware('throttle:12,1')
    ->name('bookings.store');
Route::view('/guest', 'reservations.lookup')->name('guest.lookup');
Route::post('/guest', [ReservationController::class, 'lookup'])->middleware('throttle:6,1');
Route::middleware('can:access-reservation,reservation')->group(function () {
    Route::get('/r/{reservation:number}', [ReservationController::class, 'show'])->name('reservations.show');
    Route::post('/r/{reservation:number}/pay', [ReservationController::class, 'pay'])
        ->middleware('throttle:10,1')
        ->name('reservations.pay');
    Route::post('/r/{reservation:number}/cancel', [ReservationController::class, 'cancel'])
        ->name('reservations.cancel');
    Route::patch('/r/{reservation:number}', [ReservationController::class, 'revise'])
        ->name('reservations.revise');
});
Route::post('/bookings/{booking}/services', [ServiceOrderController::class, 'order'])
    ->middleware('throttle:12,1')
    ->name('services.order');

Route::middleware('guest')->group(function () {
    Route::get('/register', [AuthController::class, 'registerForm'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:register')
        ->name('register.store');
    Route::get('/login', [AuthController::class, 'loginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/profile', [ProfileController::class, 'index'])->name('profile');
    Route::put('/profile', [ProfileController::class, 'update']);
    Route::get('/services', [ServiceOrderController::class, 'index'])->name('services.index');
    Route::patch('/service-orders/{order}', [ServiceOrderController::class, 'change'])
        ->name('services.change');
    Route::get('/payments', [ReservationController::class, 'payments'])
        ->middleware('can:use-booking')
        ->name('payments');
    Route::get('/management', [DashboardController::class, 'index'])
        ->middleware('can:view-dashboard')
        ->name('dashboard');
    Route::middleware('can:manage-users')
        ->prefix('management')
        ->group(function () {
            Route::post('/services', [ServiceOrderController::class, 'catalog'])->name('services.add');
            Route::put('/services/{service}', [ServiceOrderController::class, 'catalog'])
                ->name('services.edit');
        });
    Route::middleware('can:manage-parkings')
        ->prefix('management')
        ->group(function () {
            Route::patch('/discounts/{user}', [OperationsController::class, 'discount'])
                ->name('ops.discount');
            Route::get('/spaces', [OperationsController::class, 'spaces'])->name('ops.spaces');
            Route::get('/reservations', [OperationsController::class, 'reservations'])
                ->name('ops.reservations');
            Route::post('/reservations/{reservation:number}', [
                ReservationController::class,
                'decision',
            ])->name('ops.decision');
            Route::get('/audit', [OperationsController::class, 'audit'])->name('ops.audit');
            Route::get('/residents', [ProfileController::class, 'requests'])->name('residents');
            Route::patch('/residents/{user}', [ProfileController::class, 'review'])->name('residents.review');
            Route::get('/spaces/{space}/blocks', [OperationsController::class, 'blocks'])
                ->name('blocks.index');
            Route::post('/spaces/{space}/blocks', [OperationsController::class, 'block'])
                ->name('blocks.store');
            Route::delete('/blocks/{block}', [OperationsController::class, 'unblock'])
                ->name('blocks.release');
            Route::get('/proof/{vehicle}', [VehicleController::class, 'proof'])->name('vehicles.proof');
            Route::get('/settings', [OperationsController::class, 'settings'])->name('ops.settings');
            Route::put('/settings', [OperationsController::class, 'configure']);
        });
    Route::resource('parkings', ParkingController::class)
        ->only(['create', 'store', 'edit', 'update', 'destroy'])
        ->middleware('can:manage-parkings');

    Route::resource('parkings.spaces', ParkingSpaceController::class)->only('index')->scoped();
    Route::resource('parkings.spaces', ParkingSpaceController::class)
        ->only(['create', 'store', 'edit', 'update', 'destroy'])
        ->scoped()
        ->middleware('can:manage-parkings');

    Route::patch('/vehicles/{vehicle}/accessibility', [VehicleController::class, 'review'])
        ->middleware('can:review-accessibility')
        ->name('vehicles.review');
    Route::resource('vehicles', VehicleController::class)->except('show')->middleware('can:use-booking');

    Route::patch('/bookings/{booking}/cancel', [BookingController::class, 'cancel'])->name('bookings.cancel');
    Route::resource('bookings', BookingController::class)
        ->except(['destroy', 'create', 'store'])
        ->middleware('can:use-booking');
    Route::resource('bookings', BookingController::class)->only('destroy')->middleware('can:manage-parkings');
    Route::resource('users', UserController::class)->except('show')->middleware('can:manage-users');
});

require __DIR__.'/shifts.php';
