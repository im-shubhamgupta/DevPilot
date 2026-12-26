<?php

use Illuminate\Support\Facades\Route;
use Modules\GitReview\Http\Controllers\CompareController;
use Modules\GitReview\Http\Controllers\LogController;
use Modules\GitReview\Http\Controllers\RepositoryController;

// Prefix /api/git-review/v1 and middleware (api, auth:sanctum, throttle) come from GitReviewServiceProvider.

Route::get('logs', [LogController::class, 'index']);
Route::get('repositories', [RepositoryController::class, 'index']);
Route::get('repositories/available', [RepositoryController::class, 'available']);
Route::post('repositories', [RepositoryController::class, 'store']);
Route::delete('repositories/{repository}', [RepositoryController::class, 'destroy'])->whereNumber('repository');
Route::get('repositories/{repository}/branches', [RepositoryController::class, 'branches'])->whereNumber('repository');
Route::get('repositories/{repository}/compare', [CompareController::class, 'compare'])->whereNumber('repository');
Route::get('repositories/{repository}/diff', [CompareController::class, 'diff'])->whereNumber('repository');
