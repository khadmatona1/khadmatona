<?php

use App\Modules\AdsManager\Http\Controllers\CallLeadController;
use App\Modules\AdsManager\Http\Controllers\CampaignController;
use App\Modules\AdsManager\Http\Controllers\ConnectionController;
use App\Modules\AdsManager\Http\Controllers\GoogleConnectionController;
use App\Modules\AdsManager\Http\Controllers\LeadWebhookController;
use App\Modules\AdsManager\Http\Controllers\PerformanceController;
use App\Modules\AdsManager\Http\Controllers\ProspectController;
use App\Modules\AdsManager\Http\Controllers\TikTokConnectionController;
use App\Modules\AdsManager\Http\Middleware\VerifyAdsWebhookSignature;
use Illuminate\Support\Facades\Route;

// Lead Ads webhook (public, signed by Meta).
Route::middleware('throttle:120,1')->group(function () {
    Route::get('/webhooks/meta-ads', [LeadWebhookController::class, 'verify']);
    Route::post('/webhooks/meta-ads', [LeadWebhookController::class, 'receive'])->middleware(VerifyAdsWebhookSignature::class);
});

// Ads Manager. Fine-grained rights (Admin / MediaBuyer / Manager / agents) are in AdsAccess.
Route::middleware(['auth:sanctum', 'role:Admin|MediaBuyer|Manager|Commercial|SeniorCommercial'])->prefix('ads')->group(function () {
    Route::get('/prospects/meta', [ProspectController::class, 'meta']);
    Route::get('/prospects', [ProspectController::class, 'index']);
    Route::get('/prospects/{prospect}', [ProspectController::class, 'show'])->whereNumber('prospect');
    Route::put('/prospects/{prospect}', [ProspectController::class, 'update'])->whereNumber('prospect');
    Route::get('/call-leads', [CallLeadController::class, 'index']);
    Route::post('/call-leads/assign', [CallLeadController::class, 'assign']);
    Route::post('/call-leads/{prospect}/outcome', [CallLeadController::class, 'outcome'])->whereNumber('prospect');
    Route::get('/conversations/{conversation}/prospect', [ProspectController::class, 'byConversation'])->whereNumber('conversation');

    Route::get('/connection', [ConnectionController::class, 'status']);
    Route::get('/connection/auth-url', [ConnectionController::class, 'authUrl']);
    Route::post('/connection/callback', [ConnectionController::class, 'callback']);
    Route::post('/connection/token', [ConnectionController::class, 'token']);
    Route::post('/connection/refresh', [ConnectionController::class, 'refresh']);
    Route::put('/connection/settings', [ConnectionController::class, 'settings']);
    Route::delete('/connection', [ConnectionController::class, 'disconnect']);
    Route::post('/sync', [ConnectionController::class, 'sync']);
    Route::get('/options', [ConnectionController::class, 'options']);
    Route::post('/lead-forms', [ConnectionController::class, 'createLeadForm']);
    Route::get('/logs', [ConnectionController::class, 'logs']);

    Route::get('/google/connection', [GoogleConnectionController::class, 'status']);
    Route::get('/google/connection/auth-url', [GoogleConnectionController::class, 'authUrl']);
    Route::post('/google/connection/callback', [GoogleConnectionController::class, 'callback']);
    Route::post('/google/connection/refresh', [GoogleConnectionController::class, 'refresh']);
    Route::put('/google/connection/accounts', [GoogleConnectionController::class, 'accounts']);
    Route::delete('/google/connection', [GoogleConnectionController::class, 'disconnect']);
    Route::post('/google/sync', [GoogleConnectionController::class, 'sync']);

    Route::get('/tiktok/connection', [TikTokConnectionController::class, 'status']);
    Route::get('/tiktok/connection/auth-url', [TikTokConnectionController::class, 'authUrl']);
    Route::post('/tiktok/connection/callback', [TikTokConnectionController::class, 'callback']);
    Route::post('/tiktok/connection/refresh', [TikTokConnectionController::class, 'refresh']);
    Route::put('/tiktok/connection/accounts', [TikTokConnectionController::class, 'accounts']);
    Route::delete('/tiktok/connection', [TikTokConnectionController::class, 'disconnect']);
    Route::post('/tiktok/sync', [TikTokConnectionController::class, 'sync']);

    Route::get('/dashboard', [PerformanceController::class, 'dashboard']);
    Route::get('/creatives', [PerformanceController::class, 'creatives']);
    Route::get('/agents', [PerformanceController::class, 'agents']);
    Route::get('/alerts', [PerformanceController::class, 'alerts']);
    Route::get('/finance', [PerformanceController::class, 'finance']);

    Route::get('/campaigns', [CampaignController::class, 'index']);
    Route::post('/campaigns', [CampaignController::class, 'store']);
    Route::get('/campaigns/{campaign}', [CampaignController::class, 'show'])->whereNumber('campaign');
    Route::patch('/campaigns/{campaign}/status', [CampaignController::class, 'status'])->whereNumber('campaign');
    Route::patch('/campaigns/{campaign}/budget', [CampaignController::class, 'budget'])->whereNumber('campaign');
    Route::patch('/campaigns/{campaign}/allocation', [CampaignController::class, 'allocation'])->whereNumber('campaign');
    Route::post('/campaigns/{campaign}/duplicate', [CampaignController::class, 'duplicate'])->whereNumber('campaign');
    Route::patch('/ads/{ad}/status', [CampaignController::class, 'adStatus'])->whereNumber('ad');
    Route::post('/ads/{ad}/duplicate', [CampaignController::class, 'duplicateAd'])->whereNumber('ad');
    Route::get('/requests', [CampaignController::class, 'requests']);
    Route::post('/requests/{changeRequest}/decide', [CampaignController::class, 'decide'])->whereNumber('changeRequest');
});
