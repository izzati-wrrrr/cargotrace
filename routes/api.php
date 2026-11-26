<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CarrierController as ApiCarrierController;
use App\Http\Controllers\Api\ExceptionController as ApiExceptionController;
use App\Http\Controllers\Api\LocationController as ApiLocationController;
use App\Http\Controllers\Api\ShipmentController as ApiShipmentController;
use App\Http\Controllers\Api\TrackingController as ApiTrackingController;
use App\Http\Middleware\EnsureActiveApi;
use Illuminate\Support\Facades\Route;

// Alamat otomatis berawalan /api. Nama route diberi awalan "api." supaya tidak bentrok dengan route web.
Route::name('api.')->group(function () {

    // Tanpa token. Dibatasi ketat untuk menahan tebak-tebakan password.
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1')->name('register');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1')->name('login');

    // Dengan token (Sanctum).
    Route::middleware(['auth:sanctum', EnsureActiveApi::class, 'throttle:60,1'])->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/user', [AuthController::class, 'user'])->name('user');

        // Hak akses tiap aksi dicek oleh ShipmentPolicy; customer hanya melihat shipment miliknya.
        Route::apiResource('shipments', ApiShipmentController::class);
        Route::post('/shipments/{shipment}/status', [ApiShipmentController::class, 'status'])->name('shipments.status');
        Route::patch('/shipments/{shipment}/eta', [ApiShipmentController::class, 'eta'])->name('shipments.eta');

        Route::get('/shipments/{shipment}/tracking', [ApiTrackingController::class, 'index'])->name('shipments.tracking.index');
        Route::post('/shipments/{shipment}/tracking', [ApiTrackingController::class, 'store'])->name('shipments.tracking.store');

        Route::get('/shipments/{shipment}/exceptions', [ApiExceptionController::class, 'index'])->name('shipments.exceptions.index');
        Route::post('/shipments/{shipment}/exceptions', [ApiExceptionController::class, 'store'])->name('shipments.exceptions.store');
        Route::patch('/exceptions/{exception}', [ApiExceptionController::class, 'update'])->name('exceptions.update');

        Route::get('/carriers', [ApiCarrierController::class, 'index'])->name('carriers.index');
        Route::get('/locations', [ApiLocationController::class, 'index'])->name('locations.index');

        // Membuat carrier dan lokasi: hanya admin (slide 5).
        Route::middleware('role:admin')->group(function () {
            Route::post('/carriers', [ApiCarrierController::class, 'store'])->name('carriers.store');
            Route::post('/locations', [ApiLocationController::class, 'store'])->name('locations.store');
        });
    });
});