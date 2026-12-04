<?php

use App\Http\Controllers\ReservationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Reservation Routes
|--------------------------------------------------------------------------
|
| These routes handle the Reservation Management System feature.
| Loaded via ReservationServiceProvider (no changes to web.php needed).
|
*/

Route::middleware('auth')->group(function () {
    // Legacy endpoint alias preserved without conflicting with web.php route names so route caching works.
    Route::post('/reservations/{food}', [ReservationController::class, 'store'])
        ->name('reservations.store.legacy');
});
