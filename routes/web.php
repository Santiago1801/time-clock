<?php

use Illuminate\Support\Facades\Route;
use Sd\TimeClock\Http\Controllers\CredentialController;
use Sd\TimeClock\Http\Controllers\DeviceController;
use Sd\TimeClock\Http\Controllers\PunchController;
use Sd\TimeClock\Http\Middleware\AuthorizeAdmin;
use Sd\TimeClock\Http\Middleware\EnsureDeviceIsEnrolled;

// Loaded by TimeClockServiceProvider inside the configured prefix and middleware.

Route::post('punch', PunchController::class)
    ->middleware(EnsureDeviceIsEnrolled::class)
    ->name('punch');

Route::middleware(['auth', AuthorizeAdmin::class])->group(function () {
    Route::post('devices/enroll', [DeviceController::class, 'enroll'])->name('devices.enroll');
    Route::get('devices', [DeviceController::class, 'index'])->name('devices.index');
    Route::patch('devices/{device}', [DeviceController::class, 'update'])->whereNumber('device')->name('devices.update');
    Route::post('devices/{device}/revoke', [DeviceController::class, 'revoke'])->whereNumber('device')->name('devices.revoke');

    Route::put('credentials/{user}', [CredentialController::class, 'update'])->whereNumber('user')->name('credentials.update');
    Route::post('credentials/{user}/unlock', [CredentialController::class, 'unlock'])->whereNumber('user')->name('credentials.unlock');
});
