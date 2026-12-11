
<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AiPredictionController;
use App\Http\Controllers\Api\DeviceController;
use App\Http\Middleware\AuthenticateDevice;

// Local time endpoint (no device token required)
Route::get('/time', function () {
    return response()->json([
        'success' => true,
        'timezone' => config('app.timezone'),
        'datetime' => now()->toDateTimeString(),
        'timestamp' => now()->timestamp,
    ]);
});

// Protected ESP32 device endpoints
Route::middleware('auth:sanctum')
    ->prefix('ai')
    ->group(function () {
        Route::post('/predictions', [AiPredictionController::class, 'store']);
        Route::get('/predictions', [AiPredictionController::class, 'index']);
        Route::get('/predictions/{prediction}', [AiPredictionController::class, 'show']);
    });

Route::middleware(AuthenticateDevice::class)
    ->prefix('device')
    ->group(function () {
        Route::post('/heartbeat', [DeviceController::class, 'heartbeat']);
        Route::post('/motion', [DeviceController::class, 'motion']);
        Route::post('/relay', [DeviceController::class, 'relay']);
        Route::get('/commands', [DeviceController::class, 'commands']);
        Route::get('/settings', [DeviceController::class, 'settings']);

        Route::post('/commands/{commandId}/ack', [
            DeviceController::class,
            'acknowledgeCommand'
        ]);
    });
