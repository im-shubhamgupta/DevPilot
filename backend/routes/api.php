<?php

use App\Http\Controllers\Api\V1\Admin\LoginLogController;
use App\Http\Controllers\Api\V1\Admin\SettingsController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DbCheckController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\Logbook\FolderController;
use App\Http\Controllers\Api\V1\Logbook\NoteController;
use App\Http\Controllers\Api\V1\Logbook\SearchController;
use App\Http\Controllers\Api\V1\Logbook\TagController;
use App\Http\Controllers\Api\V1\Logbook\TreeController;
use App\Http\Controllers\Api\V1\ProjectController;
use App\Http\Middleware\TrackLoginActivity;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('health', HealthController::class)->middleware('throttle:60,1');

    // Local-only DB debug check; no throttle, because the rate limiter itself needs the database.
    Route::get('db-check', DbCheckController::class);

    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

    Route::middleware(['auth:sanctum', 'throttle:api', TrackLoginActivity::class])->group(function () {
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::post('auth/logout', [AuthController::class, 'logout']);

        Route::get('projects', [ProjectController::class, 'index']);
        Route::post('projects', [ProjectController::class, 'store']);

        Route::prefix('admin')->middleware('can:admin')->group(function () {
            Route::get('login-logs', LoginLogController::class);
            Route::get('settings', [SettingsController::class, 'about']);
            Route::post('settings/unlock', [SettingsController::class, 'unlock']);
            Route::get('settings/confidential', [SettingsController::class, 'confidential']);
            Route::post('settings/lock', [SettingsController::class, 'lock']);
        });

        // Logbook (notes) — every route requires project membership.
        Route::prefix('projects/{project}/logbook')
            ->middleware('can:view,project')
            ->scopeBindings()
            ->group(function () {
                Route::get('tree', TreeController::class);
                Route::get('search', SearchController::class);
                Route::get('tags', TagController::class);
                Route::get('resolve', [NoteController::class, 'resolve']);

                Route::post('notes', [NoteController::class, 'store']);
                Route::get('notes/{logbookNote}', [NoteController::class, 'show']);
                Route::put('notes/{logbookNote}', [NoteController::class, 'update']);
                Route::patch('notes/{logbookNote}/move', [NoteController::class, 'move']);
                Route::delete('notes/{logbookNote}', [NoteController::class, 'destroy']);
                Route::get('notes/{logbookNote}/backlinks', [NoteController::class, 'backlinks']);

                Route::post('folders', [FolderController::class, 'store']);
                Route::patch('folders/move', [FolderController::class, 'move']);
                Route::delete('folders', [FolderController::class, 'destroy']);
            });
    });
});
