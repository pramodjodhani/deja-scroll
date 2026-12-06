<?php

use App\Http\Controllers\IngestController;
use App\Http\Middleware\IngestToken;
use Illuminate\Support\Facades\Route;

// Used by the browser extension. Authenticated with DEJA_INGEST_TOKEN.
Route::middleware([IngestToken::class, 'throttle:60,1'])->group(function () {
    Route::get('/ping', [IngestController::class, 'ping']);
    Route::post('/ingest', [IngestController::class, 'store']);
});
