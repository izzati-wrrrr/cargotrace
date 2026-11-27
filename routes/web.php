<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\CarrierController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExceptionController;
use App\Http\Controllers\GeocodeController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PreferenceController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\ShipmentController;
use App\Http\Controllers\TrackingController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\EnsureActive;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'));

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:5,1');
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:10,1');
});

// EnsureActive: akun yang dinonaktifkan admin langsung dikeluarkan dari sesinya.
Route::middleware(['auth', EnsureActive::class])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/preferences/currency', [PreferenceController::class, 'currency'])->name('preferences.currency');

    // Notifikasi: setiap pengguna hanya mengakses notifikasinya sendiri.
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/{id}/open', [NotificationController::class, 'open'])->name('notifications.open');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.readAll');

    // Shipments: hak akses tiap aksi dicek oleh ShipmentPolicy di controller.
    Route::resource('shipments', ShipmentController::class);
    Route::post('/shipments/{shipment}/status', [ShipmentController::class, 'updateStatus'])->name('shipments.status');
    Route::post('/shipments/{shipment}/eta', [ShipmentController::class, 'updateEta'])->name('shipments.eta');
    Route::post('/shipments/{shipment}/events', [TrackingController::class, 'store'])->name('shipments.events.store');
    Route::post('/shipments/{shipment}/exceptions', [ExceptionController::class, 'store'])->name('shipments.exceptions.store');
    Route::post('/exceptions/{exception}/status', [ExceptionController::class, 'updateStatus'])->name('exceptions.status');

    Route::get('/tracking', [TrackingController::class, 'index'])->name('tracking.index');

    // Admin dan operator.
    Route::middleware('role:admin,operator')->group(function () {
        Route::get('/exceptions', [ExceptionController::class, 'index'])->name('exceptions.index');
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/export', [ReportController::class, 'export'])->middleware('throttle:10,1')->name('reports.export');
    });

    // User, carrier, lokasi, audit log, dan pengaturan: hanya admin (slide 5).
    Route::middleware('role:admin')->group(function () {
        Route::resource('users', UserController::class)->except(['show', 'destroy']);
        Route::resource('carriers', CarrierController::class)->except(['show']);

        // Pencarian koordinat (API eksternal). Dibatasi 10 kali per menit per pengguna.
        Route::get('/locations/geocode', GeocodeController::class)->middleware('throttle:10,1')->name('locations.geocode');
        Route::resource('locations', LocationController::class)->except(['show']);

        Route::get('/audit-log', [AuditLogController::class, 'index'])->name('audit.index');

        Route::get('/settings', [SettingController::class, 'edit'])->name('settings.edit');
        Route::put('/settings', [SettingController::class, 'update'])->name('settings.update');
        Route::put('/settings/currency', [SettingController::class, 'updateCurrency'])->name('settings.currency');
        Route::post('/settings/rates', [SettingController::class, 'refreshRates'])->middleware('throttle:3,1')->name('settings.rates');
    });
});