<?php

declare(strict_types=1);

use App\Http\Controllers\PublicApi\V1\AvailabilityController;
use App\Http\Controllers\PublicApi\V1\HotelController;
use App\Http\Controllers\PublicApi\V1\ReservationController;
use App\Http\Controllers\PublicApi\V1\SpaceBookingController;
use App\Http\Controllers\PublicApi\V1\SpaceController;
use App\Http\Middleware\ResolveHotelFromPublicApiKey;
use Illuminate\Support\Facades\Route;

/*
 * Public API v1 for the website of each hotel. The hotel is identified by the `X-Hotel-Api-Key` header,
 * never by a `hotel_id` sent by the client. Reading and creating have separate rate limits.
 * `OPTIONS` is matched too so browsers can run their CORS preflight.
 */
Route::prefix('v1/public')->name('api.v1.public.')->middleware(ResolveHotelFromPublicApiKey::class)->group(function () {
    Route::middleware('throttle:public-api-read')->group(function () {
        Route::match(['GET', 'OPTIONS'], '/hotel', [HotelController::class, 'show'])->name('hotel');
        Route::match(['GET', 'OPTIONS'], '/availability', [AvailabilityController::class, 'index'])->name('availability');
        Route::match(['GET', 'OPTIONS'], '/spaces', [SpaceController::class, 'index'])->name('spaces');
    });

    Route::middleware('throttle:public-api-write')->group(function () {
        Route::match(['POST', 'OPTIONS'], '/reservations', [ReservationController::class, 'store'])->name('reservations.store');
        Route::match(['POST', 'OPTIONS'], '/space-bookings', [SpaceBookingController::class, 'store'])->name('space-bookings.store');
    });
});
