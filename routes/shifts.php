<?php

use App\Http\Controllers\ShiftController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/shifts', [ShiftController::class, 'index'])->name('shifts.index');
    Route::middleware('can:manage-parkings')->group(function () {
        Route::post('/shifts', [ShiftController::class, 'save'])->name('shifts.store');
        Route::put('/shifts/{shift}', [ShiftController::class, 'save'])->name('shifts.update');
        Route::delete('/shifts/{shift}', [ShiftController::class, 'destroy'])->name('shifts.destroy');
        Route::put('/service-settings', [ShiftController::class, 'settings'])->name('shifts.settings');
    });
});
