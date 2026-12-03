<?php

use Illuminate\Support\Facades\Route;
use Sd\TimeClock\Http\Controllers\AdjustmentController;
use Sd\TimeClock\Http\Controllers\CredentialController;
use Sd\TimeClock\Http\Controllers\CsrfTokenController;
use Sd\TimeClock\Http\Controllers\DeviceController;
use Sd\TimeClock\Http\Controllers\DeviceStatusController;
use Sd\TimeClock\Http\Controllers\EmployeeController;
use Sd\TimeClock\Http\Controllers\PunchController;
use Sd\TimeClock\Http\Controllers\ReportController;
use Sd\TimeClock\Http\Middleware\AuthorizeAdmin;
use Sd\TimeClock\Http\Middleware\EnsureDeviceIsEnrolled;

// Loaded by TimeClockServiceProvider inside the configured prefix and middleware.

Route::post('punch', PunchController::class)
    ->middleware(EnsureDeviceIsEnrolled::class)
    ->name('punch');

// Kiosk: is this browser an enrolled device? No login needed.
Route::get('device', DeviceStatusController::class)->name('device.status');

// Kiosk: fresh CSRF token for a page left open past the session lifetime.
Route::get('csrf-token', CsrfTokenController::class)->name('csrf-token');

Route::middleware(['auth', AuthorizeAdmin::class])->group(function () {
    Route::post('devices/enroll', [DeviceController::class, 'enroll'])->name('devices.enroll');
    Route::get('devices', [DeviceController::class, 'index'])->name('devices.index');
    Route::patch('devices/{device}', [DeviceController::class, 'update'])->whereNumber('device')->name('devices.update');
    Route::post('devices/{device}/revoke', [DeviceController::class, 'revoke'])->whereNumber('device')->name('devices.revoke');

    Route::get('credentials', [CredentialController::class, 'index'])->name('credentials.index');
    Route::put('credentials/{user}', [CredentialController::class, 'update'])->whereNumber('user')->name('credentials.update');
    Route::post('credentials/{user}/unlock', [CredentialController::class, 'unlock'])->whereNumber('user')->name('credentials.unlock');

    Route::get('employees', [EmployeeController::class, 'index'])->name('employees.index');

    Route::get('report', [ReportController::class, 'index'])->name('report');
    Route::get('report/export', [ReportController::class, 'export'])->name('report.export');

    // Audited corrections: append-only, author = the authenticated admin.
    Route::post('adjustments', [AdjustmentController::class, 'store'])->name('adjustments.store');
    Route::get('adjustments', [AdjustmentController::class, 'index'])->name('adjustments.index');
});
