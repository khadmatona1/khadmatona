<?php

use App\Modules\SocialPublishing\Http\Controllers\SocialConnectionController;
use App\Modules\SocialPublishing\Http\Controllers\SocialPostController;
use App\Modules\SocialPublishing\Http\Controllers\SocialPropertyController;
use App\Modules\SocialPublishing\Http\Controllers\SocialSettingsController;
use Illuminate\Support\Facades\Route;

// Settings and the Meta connection: Admin-only.
Route::middleware(['auth:sanctum', 'role:Admin'])->prefix('social')->group(function () {
    Route::put('/settings', [SocialSettingsController::class, 'update']);

    Route::post('/connection/authorize', [SocialConnectionController::class, 'authorizeUrl'])->middleware('throttle:10,1');
    Route::post('/connection/callback', [SocialConnectionController::class, 'callback'])->middleware('throttle:10,1');
    Route::post('/connection/page', [SocialConnectionController::class, 'selectPage'])->middleware('throttle:10,1');
    Route::post('/connection/verify', [SocialConnectionController::class, 'verify'])->middleware('throttle:10,1');
    Route::delete('/connection', [SocialConnectionController::class, 'destroy']);
});

// Publishing a listing: Admins, plus collaborators the Admin granted the
// per-user 'manage-social-posts' permission (e.g. a community manager).
Route::middleware(['auth:sanctum', 'role_or_permission:Admin|manage-social-posts'])->prefix('social')->group(function () {
    // Read-only status (never includes a token) so the publish panel can render.
    Route::get('/settings', [SocialSettingsController::class, 'show']);
    Route::get('/properties/{propertyId}', [SocialPropertyController::class, 'show'])->whereNumber('propertyId');
    Route::put('/properties/{propertyId}/preferences', [SocialPropertyController::class, 'updatePreferences'])->whereNumber('propertyId');
    Route::post('/properties/{propertyId}/publish', [SocialPropertyController::class, 'publish'])->whereNumber('propertyId')->middleware('throttle:30,1');
    Route::post('/publications/{publication}/retry', [SocialPropertyController::class, 'retry'])->middleware('throttle:30,1');

    // Free Instagram posts: planning calendar, composer, scheduler.
    Route::get('/posts', [SocialPostController::class, 'index']);
    Route::post('/posts', [SocialPostController::class, 'store'])->middleware('throttle:30,1');
    Route::post('/posts/upload-ticket', [SocialPostController::class, 'uploadTicket'])->middleware('throttle:60,1');
    Route::post('/posts/upload', [SocialPostController::class, 'upload'])->middleware('throttle:60,1');
    Route::get('/posts/{post}', [SocialPostController::class, 'show'])->whereNumber('post');
    Route::put('/posts/{post}', [SocialPostController::class, 'update'])->whereNumber('post')->middleware('throttle:30,1');
    Route::delete('/posts/{post}', [SocialPostController::class, 'destroy'])->whereNumber('post');
    Route::post('/posts/{post}/retry', [SocialPostController::class, 'retry'])->whereNumber('post')->middleware('throttle:30,1');
});
