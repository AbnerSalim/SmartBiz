
<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->name('login.store');

    Route::get('/register', [RegisteredUserController::class, 'create'])
        ->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])
        ->name('register.store');
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->name('dashboard');

    Route::get('/devices', [DashboardController::class, 'deviceManagement'])
        ->name('devices');

    Route::get('/energy-analytics', [DashboardController::class, 'energyAnalytics'])
        ->name('energy.analytics');

    Route::get('/motion-history', [DashboardController::class, 'motionHistory'])
        ->name('motion.history');

    Route::get('/settings', [DashboardController::class, 'settings'])
        ->name('settings');

    Route::get('/dashboard/status', [DashboardController::class, 'status'])
        ->name('dashboard.status');

    Route::post('/controls/light', [DashboardController::class, 'controlLight'])
        ->name('controls.light');

    Route::post('/controls/mode', [DashboardController::class, 'updateMode'])
        ->name('controls.mode');

    Route::post('/controls/schedule', [DashboardController::class, 'saveSchedule'])
        ->name('controls.schedule');

    Route::post('/settings', [DashboardController::class, 'saveSystemSettings'])
        ->name('settings.update');
});
