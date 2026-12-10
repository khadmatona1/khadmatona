<?php

use App\Modules\Contract\Http\Controllers\ContractController;
use App\Modules\Contract\Http\Controllers\DossierController;
use App\Modules\Contract\Http\Controllers\PublicContractController;
use Illuminate\Support\Facades\Route;

// Client side: secret signing link (48 chars) and the QR authenticity check.
Route::get('/public/contracts/sign/{token}', [PublicContractController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:public-read');
Route::post('/public/contracts/sign/{token}', [PublicContractController::class, 'sign'])
    ->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:10,60');
Route::get('/public/contracts/verify/{code}', [PublicContractController::class, 'verify'])
    ->where('code', '[A-Za-z0-9]{6,20}')->middleware('throttle:public-read');

// Back office: Admin/Manager see every contract, commercials their own.
Route::middleware(['auth:sanctum', 'role:Admin|Manager|SeniorCommercial|Commercial'])->group(function () {
    Route::get('/contracts/options', [ContractController::class, 'options']);
    Route::put('/contracts/settings', [ContractController::class, 'saveSettings'])->middleware('role:Admin');
    Route::get('/contracts/alerts', [ContractController::class, 'alerts']);
    Route::get('/contracts/stats', [ContractController::class, 'stats']);
    Route::get('/contracts/dossiers', [DossierController::class, 'index']);
    Route::get('/contracts/dossiers/{property}', [DossierController::class, 'show'])->whereNumber('property');
    Route::post('/contracts/dossiers/{property}/documents', [DossierController::class, 'upload'])->whereNumber('property');
    Route::get('/contracts/documents/{document}', [DossierController::class, 'download']);
    Route::delete('/contracts/documents/{document}', [DossierController::class, 'destroy']);
    Route::get('/contracts', [ContractController::class, 'index']);
    Route::post('/contracts', [ContractController::class, 'store']);
    Route::get('/contracts/{contract}', [ContractController::class, 'show']);
    Route::put('/contracts/{contract}', [ContractController::class, 'update']);
    Route::delete('/contracts/{contract}', [ContractController::class, 'destroy']);
    Route::post('/contracts/{contract}/printed', [ContractController::class, 'printed']);
    Route::post('/contracts/{contract}/send', [ContractController::class, 'send']);
    Route::post('/contracts/{contract}/scan', [ContractController::class, 'scan']);
    Route::get('/contracts/{contract}/scan', [ContractController::class, 'downloadScan']);
    Route::get('/contracts/{contract}/signers/{signer}/{file}', [ContractController::class, 'signerFile'])
        ->where('file', 'signature|identity-front|identity-back');
});
