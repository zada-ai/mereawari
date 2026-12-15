<?php

use Illuminate\Support\Facades\Route;
use Modules\WhatsApp\Http\Controllers\Admin\ConfigurationController;
use Modules\WhatsApp\Http\Controllers\Admin\ConversationController;
use Modules\WhatsApp\Http\Controllers\Admin\ConversationFlowController;
use Modules\WhatsApp\Http\Controllers\Admin\MessageLogController;
use Modules\WhatsApp\Http\Controllers\Admin\ReportController;
use Modules\WhatsApp\Http\Controllers\Admin\SessionController;
use Modules\WhatsApp\Http\Controllers\Admin\TemplateController;

$adminMiddleware = ['web', 'auth:sanctum', config('jetstream.auth_session')];

// Configuration stays reachable when the addon is off so admins can re-enable it.
Route::prefix('whatsapp')
    ->middleware(array_merge($adminMiddleware, ['permission:whatsapp_configuration']))
    ->group(function () {
        Route::prefix('admin')->group(function () {
            Route::get('/configuration', [ConfigurationController::class, 'index'])
                ->name('whatsapp.admin.configuration');
            Route::post('/configuration', [ConfigurationController::class, 'update'])
                ->name('whatsapp.admin.configuration.update');
        });
    });

Route::prefix('whatsapp')
    ->middleware(array_merge($adminMiddleware, ['whatsapp_addon']))
    ->group(function () {
        Route::prefix('admin')->group(function () {
            Route::middleware('permission:whatsapp_sessions')->group(function () {
                Route::get('/sessions', [SessionController::class, 'index'])->name('whatsapp.admin.sessions.index');
                Route::get('/sessions/list', [SessionController::class, 'list'])->name('whatsapp.admin.sessions.list');
                Route::get('/sessions/{id}', [SessionController::class, 'show'])->name('whatsapp.admin.sessions.show');
            });

            Route::middleware('permission:whatsapp_conversations')->group(function () {
                Route::get('/conversations', [ConversationController::class, 'index'])->name('whatsapp.admin.conversations.index');
                Route::get('/conversations/list', [ConversationController::class, 'list'])->name('whatsapp.admin.conversations.list');
                Route::get('/conversations/{id}', [ConversationController::class, 'show'])->name('whatsapp.admin.conversations.show');
                Route::get('/conversations/{id}/messages', [ConversationController::class, 'messages'])->name('whatsapp.admin.conversations.messages');
                Route::post('/conversations/{id}/takeover', [ConversationController::class, 'takeover'])->name('whatsapp.admin.conversations.takeover');
                Route::post('/conversations/{id}/resume', [ConversationController::class, 'resume'])->name('whatsapp.admin.conversations.resume');
                Route::post('/conversations/{id}/reply', [ConversationController::class, 'reply'])->name('whatsapp.admin.conversations.reply');
            });

            Route::middleware('permission:whatsapp_message_logs')->group(function () {
                Route::get('/message-logs', [MessageLogController::class, 'index'])->name('whatsapp.admin.message-logs.index');
                Route::get('/message-logs/list', [MessageLogController::class, 'list'])->name('whatsapp.admin.message-logs.list');
            });

            Route::middleware('permission:whatsapp_templates')->group(function () {
                Route::get('/templates', [TemplateController::class, 'index'])->name('whatsapp.admin.templates.index');
                Route::get('/templates/list', [TemplateController::class, 'list'])->name('whatsapp.admin.templates.list');
                Route::post('/templates', [TemplateController::class, 'store'])->name('whatsapp.admin.templates.store');
                Route::post('/templates/sync', [TemplateController::class, 'sync'])->name('whatsapp.admin.templates.sync');
                Route::post('/templates/{id}', [TemplateController::class, 'update'])->name('whatsapp.admin.templates.update');
                Route::delete('/templates/{id}', [TemplateController::class, 'destroy'])->name('whatsapp.admin.templates.delete');
            });

            Route::middleware('permission:whatsapp_reports')->group(function () {
                Route::get('/reports', [ReportController::class, 'index'])->name('whatsapp.admin.reports.index');
                Route::get('/reports/data', [ReportController::class, 'data'])->name('whatsapp.admin.reports.data');
            });

            Route::middleware('permission:whatsapp_flow_editor')->group(function () {
                Route::get('/flows', [ConversationFlowController::class, 'index'])->name('whatsapp.admin.flows.index');
                Route::get('/flows/steps', [ConversationFlowController::class, 'steps'])->name('whatsapp.admin.flows.steps');
                Route::post('/flows/steps/{step}', [ConversationFlowController::class, 'updateStep'])->name('whatsapp.admin.flows.steps.update');
                Route::post('/flows/steps/{step}/translations/{language}', [ConversationFlowController::class, 'updateTranslation'])->name('whatsapp.admin.flows.translations.update');
            });
        });
    });
