<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AudioAnnouncementController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BorrowerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\LoanController;
use App\Http\Controllers\QrBorrowController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(Auth::check() ? 'dashboard' : 'login'));

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1');
});

Route::get('/borrow', [QrBorrowController::class, 'index'])->name('qr-borrow.index');
Route::post('/borrow', [QrBorrowController::class, 'store'])->name('qr-borrow.store')->middleware('throttle:6,1');
Route::get('/borrow/status/{token}', [QrBorrowController::class, 'show'])->name('qr-borrow.status-page');
Route::get('/borrow/status/{token}/check', [QrBorrowController::class, 'status'])
    ->name('qr-borrow.status')->middleware('throttle:90,1');

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/live', [DashboardController::class, 'live'])->name('dashboard.live');
    Route::post('/dashboard/scan', [DashboardController::class, 'manualScan'])->name('dashboard.scan');
    Route::post('/audio-announcements/{event}', [AudioAnnouncementController::class, 'store'])
        ->name('audio-announcements.store')->middleware('throttle:10,1');
    Route::get('/audio-announcements/{event}/play', [AudioAnnouncementController::class, 'play'])
        ->name('audio-announcements.play');
    Route::delete('/audio-announcements/{event}', [AudioAnnouncementController::class, 'destroy'])
        ->name('audio-announcements.destroy')->middleware('throttle:10,1');

    Route::resource('items', ItemController::class)->except(['show']);
    Route::resource('borrowers', BorrowerController::class)->except(['show']);
    Route::post('/borrowers/{borrower}/ban', [BorrowerController::class, 'setBanStatus'])->name('borrowers.ban');

    Route::get('/loans', [LoanController::class, 'index'])->name('loans.index');
    Route::get('/loans/create', [LoanController::class, 'create'])->name('loans.create');
    Route::post('/loans', [LoanController::class, 'store'])->name('loans.store');
    Route::post('/loans/{loan}/return', [LoanController::class, 'return'])->name('loans.return');
    Route::post('/loans/{loan}/damage', [LoanController::class, 'markDamaged'])->name('loans.damage');
    Route::delete('/loans/{loan}', [LoanController::class, 'destroy'])->name('loans.destroy');

    Route::get('/activity', [ActivityController::class, 'index'])->name('activity.index');

    Route::get('/devices', [DeviceController::class, 'index'])->name('devices.index');
    Route::get('/devices/bridge-status', [DeviceController::class, 'bridgeStatus'])->name('devices.bridge');
    Route::post('/devices/{device}/heartbeat', [DeviceController::class, 'browserHeartbeat'])
        ->name('devices.heartbeat')->middleware('throttle:10,1');
    Route::post('/devices/{device}/mode', [DeviceController::class, 'setMode'])->name('devices.mode');
    Route::post('/devices/{device}/clear', [DeviceController::class, 'clearSession'])->name('devices.clear');
    Route::post('/devices/{device}/toggle', [DeviceController::class, 'toggle'])->name('devices.toggle');
    Route::post('/devices/{device}/simulate', [DeviceController::class, 'simulate'])->name('devices.simulate');
});
