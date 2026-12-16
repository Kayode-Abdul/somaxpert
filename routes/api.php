<?php

use App\Http\Controllers\Api\DesktopAuthController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\TestOrderController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public / desktop APIs
|--------------------------------------------------------------------------
| Existing unversioned routes stay for desktop clients already in the field.
| /api/v1/* mirrors the stable JSON surface for new consumers without
| breaking sync paths under /api/sync/*.
*/

$registerDesktopAuth = function () {
    Route::post('/desktop/login', [DesktopAuthController::class, 'login'])
        ->middleware('throttle:sync-auth');
};

$registerInstrumentIngest = function () {
    Route::middleware(['desktop.ingest', 'throttle:60,1'])->group(function () {
        Route::get('/instruments/watch-config', [\App\Http\Controllers\InstrumentInboxController::class, 'watchConfig']);
        Route::post('/instruments/desktop-ingest', [\App\Http\Controllers\InstrumentInboxController::class, 'desktopIngest']);
    });
};

$registerSanctumLabApi = function (string $namePrefix = 'api.') {
    Route::middleware(['auth:sanctum', 'lab.subscription', 'throttle:api'])->name($namePrefix)->group(function () {
        Route::post('/logout', [DesktopAuthController::class, 'logout']);

        Route::get('/user', [DesktopAuthController::class, 'user'])->name('user');

        Route::apiResource('patients', PatientController::class);
        Route::apiResource('test-orders', TestOrderController::class);
    });
};

// Legacy (unversioned) — keep forever for installed desktops
$registerDesktopAuth();
$registerInstrumentIngest();
$registerSanctumLabApi('api.');

// Versioned public API (additive aliases)
Route::prefix('v1')->group(function () use ($registerDesktopAuth, $registerInstrumentIngest, $registerSanctumLabApi) {
    $registerDesktopAuth();
    $registerInstrumentIngest();
    $registerSanctumLabApi('api.v1.');
});

// Offline Desktop Sync Engine (intentionally unversioned protocol surface)
Route::prefix('sync')->group(function () {
    Route::middleware(['throttle:sync-auth'])->group(function () {
        Route::post('/login', [\App\Http\Controllers\Api\SyncController::class, 'login']);
        Route::post('/activate', [\App\Http\Controllers\Api\SyncController::class, 'activate']);
    });

    Route::middleware(['auth:sanctum', 'throttle:sync'])->group(function () {
        Route::post('/push', [\App\Http\Controllers\Api\SyncController::class, 'push']);
        Route::get('/pull', [\App\Http\Controllers\Api\SyncController::class, 'pull']);
        Route::post('/push-media', [\App\Http\Controllers\Api\SyncController::class, 'pushMedia']);
        Route::get('/pull-media', [\App\Http\Controllers\Api\SyncController::class, 'pullMedia']);
    });
});
