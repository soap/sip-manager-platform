<?php

use App\Modules\Softphone\Http\Controllers\ExtensionUserController;
use App\Modules\Softphone\Http\Controllers\SoftphoneDeviceController;
use App\Modules\Tenancy\Http\Middleware\SetTenantContext;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', SetTenantContext::class])->prefix('t/{tenant:slug}')->name('tenant.')->group(function () {
    Route::patch('extensions/{extension}/user', [ExtensionUserController::class, 'update'])->whereNumber('extension')->name('extensions.user');
    Route::get('softphone-devices', [SoftphoneDeviceController::class, 'index'])->name('softphone-devices.index');
    Route::delete('softphone-devices/{device}', [SoftphoneDeviceController::class, 'destroy'])->whereAlphaNumeric('device')->name('softphone-devices.destroy');
});
