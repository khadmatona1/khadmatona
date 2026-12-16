<?php

use App\Modules\WhatsApp\Http\Controllers\BotSettingsController;
use App\Modules\WhatsApp\Http\Controllers\ConversationController;
use App\Modules\WhatsApp\Http\Controllers\CrmController;
use App\Modules\WhatsApp\Http\Controllers\CrmExtrasController;
use App\Modules\WhatsApp\Http\Controllers\Dialog360WebhookController;
use App\Modules\WhatsApp\Http\Controllers\MessageController;
use App\Modules\WhatsApp\Http\Controllers\MessageMediaController;
use App\Modules\WhatsApp\Http\Controllers\NumberController;
use App\Modules\WhatsApp\Http\Controllers\QuickReplyController;
use App\Modules\WhatsApp\Http\Controllers\ShopBotController;
use App\Modules\WhatsApp\Http\Controllers\StartConversationController;
use App\Modules\WhatsApp\Http\Controllers\StatusController;
use App\Modules\WhatsApp\Http\Controllers\TemplateController;
use App\Modules\WhatsApp\Http\Controllers\WebhookController;
use App\Modules\WhatsApp\Http\Controllers\YCloudWebhookController;
use Illuminate\Support\Facades\Route;

// Meta's webhook - public, no session. GET is Meta's one-time subscription
// handshake (verify token), POST carries messages/statuses and is
// authenticated by the payload signature (X-Hub-Signature-256).
Route::middleware('throttle:whatsapp-webhooks')->group(function () {
    Route::get('/webhooks/whatsapp', [WebhookController::class, 'verify'])->name('webhooks.whatsapp.verify');
    Route::post('/webhooks/whatsapp', [WebhookController::class, 'receive'])
        ->middleware('whatsapp.signature')
        ->name('webhooks.whatsapp.receive');

    // A number connected through 360dialog (coexistence): authenticated by
    // the secret token in the URL, one per number.
    Route::post('/webhooks/whatsapp/360dialog/{token}', Dialog360WebhookController::class)
        ->where('token', '[A-Za-z0-9]{32,64}')
        ->name('webhooks.whatsapp.360dialog');

    // A number connected through YCloud: token in the URL + YCloud-Signature.
    Route::post('/webhooks/whatsapp/ycloud/{token}', YCloudWebhookController::class)
        ->where('token', '[A-Za-z0-9]{32,64}')
        ->name('webhooks.whatsapp.ycloud');
});

// The lead bot's PDF, downloaded by WhatsApp when the bot sends it: public,
// the 48-character token is the secret.
Route::middleware('throttle:60,1')->get('/whatsapp/bot-file/{token}/{name}.pdf', [BotSettingsController::class, 'file'])
    ->where(['token' => '[A-Za-z0-9]{48}', 'name' => '[a-z0-9-]{1,100}'])
    ->name('whatsapp.bot-file');
// The AI agent's voice replies, same idea.
Route::middleware('throttle:120,1')->get('/whatsapp/bot-file/{token}/{name}.ogg', [BotSettingsController::class, 'voiceFile'])
    ->where(['token' => '[A-Za-z0-9]{48}', 'name' => '[a-z0-9-]{1,100}'])
    ->name('whatsapp.bot-voice');

// Inbox. Admin sees every conversation; a Commercial/SeniorCommercial only
// those assigned to them (ConversationFilter/ConversationPolicy).
Route::middleware(['auth:sanctum', 'role:Admin|Commercial|SeniorCommercial'])->prefix('whatsapp')->group(function () {
    Route::get('/status', StatusController::class);
    Route::get('/templates', TemplateController::class);

    Route::get('/conversations', [ConversationController::class, 'index']);
    Route::post('/conversations/start', StartConversationController::class)->middleware('throttle:30,1');
    Route::get('/conversations/{conversation}', [ConversationController::class, 'show']);
    Route::post('/conversations/{conversation}/read', [ConversationController::class, 'read']);

    Route::get('/conversations/{conversation}/messages', [MessageController::class, 'index']);
    Route::post('/conversations/{conversation}/messages', [MessageController::class, 'store'])->middleware('throttle:60,1');
    Route::post('/conversations/{conversation}/templates', [MessageController::class, 'storeTemplate'])->middleware('throttle:30,1');

    Route::get('/messages/{message}/media', MessageMediaController::class);

    // CRM: pipeline status + callback reminder, photos/videos, étiquettes.
    Route::get('/crm/counts', [CrmController::class, 'counts']);
    Route::put('/conversations/{conversation}/crm', [CrmController::class, 'updateStatus'])->middleware('throttle:60,1');
    Route::post('/conversations/{conversation}/media', [CrmController::class, 'sendMedia'])->middleware('throttle:30,1');
    Route::post('/media/upload-ticket', [CrmController::class, 'uploadTicket'])->middleware('throttle:60,1');
    Route::post('/media/upload', [CrmController::class, 'upload'])->middleware('throttle:30,1');

    Route::get('/quick-replies', [QuickReplyController::class, 'index']);
    Route::post('/quick-replies', [QuickReplyController::class, 'store'])->middleware('throttle:30,1');
    Route::put('/quick-replies/{quickReply}', [QuickReplyController::class, 'update'])->whereNumber('quickReply');
    Route::delete('/quick-replies/{quickReply}', [QuickReplyController::class, 'destroy'])->whereNumber('quickReply');
    Route::post('/conversations/{conversation}/quick-replies/{quickReply}', [QuickReplyController::class, 'send'])
        ->whereNumber('quickReply')->middleware('throttle:30,1');

    // CRM extras: tags, linked property (+ its card), internal notes, spam blocking.
    Route::put('/conversations/{conversation}/details', [CrmExtrasController::class, 'updateDetails'])->middleware('throttle:60,1');
    Route::get('/crm/tags', [CrmExtrasController::class, 'tags']);
    Route::get('/conversations/{conversation}/notes', [CrmExtrasController::class, 'notes']);
    Route::post('/conversations/{conversation}/notes', [CrmExtrasController::class, 'storeNote'])->middleware('throttle:60,1');
    Route::delete('/notes/{note}', [CrmExtrasController::class, 'destroyNote'])->whereNumber('note');
    Route::post('/conversations/{conversation}/block', [CrmExtrasController::class, 'block'])->middleware('throttle:30,1');
    Route::get('/crm/properties', [CrmExtrasController::class, 'properties']);
    Route::post('/conversations/{conversation}/property-card', [CrmExtrasController::class, 'sendProperty'])->middleware('throttle:30,1');
});

Route::middleware(['auth:sanctum', 'role:Admin'])->prefix('whatsapp')->group(function () {
    Route::patch('/conversations/{conversation}', [ConversationController::class, 'update']);

    // Each commercial's own WhatsApp Business number.
    Route::get('/numbers', [NumberController::class, 'index']);
    Route::post('/numbers', [NumberController::class, 'store']);
    Route::put('/numbers/{number}', [NumberController::class, 'update'])->whereNumber('number');
    Route::delete('/numbers/{number}', [NumberController::class, 'destroy'])->whereNumber('number');
    Route::post('/numbers/{number}/webhook', [NumberController::class, 'configureWebhook'])->whereNumber('number')->middleware('throttle:10,1');

    Route::get('/crm/team', [CrmExtrasController::class, 'team']);
    Route::get('/crm/export', [CrmExtrasController::class, 'export'])->middleware('throttle:10,1');
    Route::get('/blacklist', [CrmExtrasController::class, 'blacklist']);

    // The owner's "Bot WhatsApp" page: on/off, hours, texts, PDF.
    Route::get('/lead-bot', [BotSettingsController::class, 'show']);
    Route::put('/lead-bot', [BotSettingsController::class, 'update'])->middleware('throttle:30,1');
    Route::post('/lead-bot/pdf', [BotSettingsController::class, 'uploadPdf'])->middleware('throttle:10,1');
    Route::delete('/lead-bot/pdf', [BotSettingsController::class, 'deletePdf']);

    // The shop AI bot (Fertiman, Biofert...), one per brand.
    Route::get('/shop-bot/{brand}', [ShopBotController::class, 'show'])->where('brand', '[a-z]+');
    Route::put('/shop-bot/{brand}', [ShopBotController::class, 'update'])->where('brand', '[a-z]+')->middleware('throttle:30,1');
    Route::delete('/blacklist/{entry}', [CrmExtrasController::class, 'unblock'])->whereNumber('entry');
});
