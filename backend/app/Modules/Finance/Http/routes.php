<?php

use App\Modules\Finance\Http\Controllers\AdvanceController;
use App\Modules\Finance\Http\Controllers\ExpenseController;
use App\Modules\Finance\Http\Controllers\FinanceController;
use App\Modules\Finance\Http\Controllers\FinanceInsightsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'can:access-admin-panel'])->prefix('finance')->name('finance.')->group(function () {
    Route::get('/activity', [FinanceController::class, 'activity']);
    Route::get('/dashboard', [FinanceController::class, 'report']);
    Route::get('/options', [FinanceController::class, 'options']);
    Route::post('/entries', [FinanceController::class, 'store']);
    Route::put('/entries/{entry}', [FinanceController::class, 'update']);
    Route::delete('/entries/{entry}', [FinanceController::class, 'destroy']);
});

// Dépenses, avances & rentabilité. Collaborators (Commercial /
// SeniorCommercial) see and enter only their own operations - scoped in
// FinanceAccess; validation and the reports are for Admin / Manager.
Route::middleware(['auth:sanctum', 'role:Admin|Manager|SeniorCommercial|Commercial'])->prefix('finance')->name('finance.')->group(function () {
    Route::get('/expense-options', [ExpenseController::class, 'options']);
    Route::get('/expenses', [ExpenseController::class, 'index']);
    Route::post('/expenses', [ExpenseController::class, 'store']);
    Route::get('/expenses/{expense}', [ExpenseController::class, 'show'])->whereNumber('expense');
    Route::put('/expenses/{expense}', [ExpenseController::class, 'update'])->whereNumber('expense');
    Route::post('/expenses/{expense}/receipt', [ExpenseController::class, 'uploadReceipt'])->whereNumber('expense');
    Route::get('/expenses/{expense}/receipt', [ExpenseController::class, 'receipt'])->whereNumber('expense');
    Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])->whereNumber('expense');
    Route::get('/advances', [AdvanceController::class, 'index']);
    Route::post('/advances', [AdvanceController::class, 'store']);
    Route::put('/advances/{advance}', [AdvanceController::class, 'update'])->whereNumber('advance');
    Route::delete('/advances/{advance}', [AdvanceController::class, 'destroy'])->whereNumber('advance');
    Route::get('/collaborators', [FinanceInsightsController::class, 'collaborators']);
    Route::get('/collaborators/{user}', [FinanceInsightsController::class, 'collaborator'])->whereNumber('user');

    Route::middleware('role:Admin|Manager')->group(function () {
        Route::patch('/expenses/{expense}/status', [ExpenseController::class, 'setStatus'])->whereNumber('expense');
        Route::patch('/expenses/{expense}/rebill', [ExpenseController::class, 'setRebill'])->whereNumber('expense');
        Route::patch('/advances/{advance}/status', [AdvanceController::class, 'setStatus'])->whereNumber('advance');
        Route::get('/overview', [FinanceInsightsController::class, 'overview']);
        Route::get('/team-funnel', [FinanceInsightsController::class, 'teamFunnel']);
        Route::get('/profitability', [FinanceInsightsController::class, 'profitability']);
        Route::get('/profitability/{property}', [FinanceInsightsController::class, 'property'])->whereNumber('property');
        Route::get('/owner-statements', [FinanceInsightsController::class, 'statements']);
        Route::post('/owner-payments', [FinanceInsightsController::class, 'storePayment']);
        Route::delete('/owner-payments/{payment}', [FinanceInsightsController::class, 'destroyPayment'])->whereNumber('payment');
    });
    Route::middleware('role:Admin')->group(function () {
        Route::post('/categories', [ExpenseController::class, 'storeCategory']);
        Route::put('/categories/{category}', [ExpenseController::class, 'updateCategory'])->whereNumber('category');
    });
});
