<?php

use App\Modules\Orders\Http\Controllers\OrderController;
use Illuminate\Support\Facades\Route;

// Orders CRM (Fertiman, Biofert). Public order intake (landing page) lives in its own controller.
Route::middleware(['auth:sanctum', 'role:Admin|Commercial|SeniorCommercial'])->prefix('shop/orders')->group(function () {
    Route::get('/', [OrderController::class, 'index']);
    Route::get('/counts', [OrderController::class, 'counts']);
    Route::post('/', [OrderController::class, 'store'])->middleware('throttle:60,1');
    Route::get('/{shopOrder}', [OrderController::class, 'show'])->whereNumber('shopOrder');
    Route::patch('/{shopOrder}', [OrderController::class, 'update'])->whereNumber('shopOrder')->middleware('throttle:120,1');
});
