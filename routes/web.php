<?php

declare(strict_types=1);

use App\Http\Controllers\App\DashboardController;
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
    });
