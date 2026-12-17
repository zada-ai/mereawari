<?php

use Illuminate\Support\Facades\Route;
use Modules\WhatsApp\Http\Controllers\Api\WebhookController;

/*
| WhatsApp Cloud API webhook under api/v1 — CSRF already excepted via api/*.
*/
Route::prefix('api/v1/whatsapp')
    ->middleware(['api'])
    ->group(function () {
        Route::get('/webhook', [WebhookController::class, 'verify'])
            ->name('whatsapp.api.webhook.verify');

        Route::post('/webhook', [WebhookController::class, 'handle'])
            ->middleware('whatsapp_meta_signature')
            ->name('whatsapp.api.webhook.handle');

        Route::match(['get', 'post'], '/webhook/pingzaar', [WebhookController::class, 'handlePingzaar'])
            ->name('whatsapp.api.webhook.pingzaar');
    });
