<?php

use App\Http\Controllers\Api\DeviceController;
use App\Http\Controllers\Api\ScanController;
use Illuminate\Support\Facades\Route;

Route::middleware(['device.token', 'throttle:120,1'])->group(function (): void {
    Route::get('/device/state', [DeviceController::class, 'state']);
    Route::post('/device/mode', [DeviceController::class, 'setMode']);
    Route::post('/device/session/clear', [DeviceController::class, 'clearSession']);
    Route::post('/device/heartbeat', [DeviceController::class, 'heartbeat']);
    Route::post('/scans', [ScanController::class, 'store']);
    Route::get('/ping', [ScanController::class, 'test']);
});
