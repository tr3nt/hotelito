<?php

declare(strict_types=1);

use App\Http\Controllers\App\DashboardController;
use App\Http\Controllers\App\GuestController;
use App\Http\Controllers\App\PaymentController;
use App\Http\Controllers\App\ReservationController;
use App\Http\Controllers\App\RoomController;
use App\Http\Controllers\App\RoomTypeController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Middleware\EnsureUserHasActiveHotel;
use Illuminate\Support\Facades\Route;

// Public site and authentication.
Route::inertia('/', 'Landing')->name('landing');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

// Hotel panel. The tenant is resolved from the authenticated user's session.
Route::prefix('app')
    ->name('app.')
    ->middleware(['auth', EnsureUserHasActiveHotel::class])
    ->group(function () {
        Route::redirect('/', '/app/dashboard');

        Route::get('/dashboard', DashboardController::class)->name('dashboard');

        Route::resource('room-types', RoomTypeController::class)
            ->only(['index', 'store', 'update', 'destroy'])
            ->parameters(['room-types' => 'roomType']);

        Route::patch('/rooms/{room}/status', [RoomController::class, 'updateStatus'])->name('rooms.status.update');
        Route::resource('rooms', RoomController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        Route::get('/guests/search', [GuestController::class, 'search'])->name('guests.search');
        Route::get('/guests/{guest}/stays', [GuestController::class, 'stays'])->name('guests.stays');
        Route::resource('guests', GuestController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        Route::get('/reservations/available-rooms', [ReservationController::class, 'availableRooms'])
            ->name('reservations.available-rooms');
        Route::patch('/reservations/{reservation}/status', [ReservationController::class, 'updateStatus'])
            ->name('reservations.status.update');
        Route::resource('reservations', ReservationController::class)
            ->only(['index', 'store', 'update']);

        Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
        Route::post('/reservations/{reservation}/payments', [PaymentController::class, 'store'])
            ->name('reservations.payments.store');
        Route::delete('/payments/{payment}', [PaymentController::class, 'destroy'])->name('payments.destroy');
    });
