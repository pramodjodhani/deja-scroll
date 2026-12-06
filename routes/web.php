<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

/*
| JSON endpoints for the React app. They use the normal web session
| (cookie + CSRF), so they live here rather than in routes/api.php.
*/
Route::prefix('app-api')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware('auth')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);

        Route::post('/feed/next', [FeedController::class, 'next']);
        Route::post('/items/{item}/star', [FeedController::class, 'star']);
        Route::post('/items/{item}/hide', [FeedController::class, 'hide']);

        Route::get('/settings', [SettingsController::class, 'index']);
        Route::post('/sync/notion', [SettingsController::class, 'syncNotion']);
        Route::post('/sync/x', [SettingsController::class, 'syncX']);
    });
});

// X OAuth needs real browser redirects.
Route::middleware('auth')->group(function () {
    Route::get('/connect/x', [SettingsController::class, 'connectX'])->name('x.connect');
    Route::get('/connect/x/callback', [SettingsController::class, 'xCallback'])->name('x.callback');
});

// Everything else is the React app (it handles /, /settings and the login screen).
Route::view('/{any?}', 'app')
    ->where('any', '^(?!app-api|api|connect|up).*$')
    ->name('app');
