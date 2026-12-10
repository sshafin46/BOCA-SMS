<?php

use Boca\Sms\Http\Controllers\AdminController;
use Boca\Sms\Http\Controllers\AuthController;
use Boca\Sms\Http\Controllers\InboxController;
use Boca\Sms\Http\Controllers\SendController;
use Boca\Sms\Http\Controllers\TemplateController;
use Boca\Sms\Http\Controllers\WebhookController;
use Boca\Sms\Http\Middleware\VerifyPmpToken;
use Boca\Sms\Http\Middleware\VerifyTwilioSignature;
use Illuminate\Support\Facades\Route;

$prefix = trim(config('sms.route_prefix', 'sms'), '/');

// Module assets (CSS, JS, font, logo) served from the package.
Route::get("$prefix/assets/{file}", [AuthController::class, 'asset'])->name('sms.asset');

// Demo login, only when SMS_DEMO_LOGIN=true.
if (config('sms.demo_login')) {
    Route::middleware('web')->prefix($prefix)->group(function () {
        Route::get('login', [AuthController::class, 'show'])->name('sms.login');
        Route::post('login', [AuthController::class, 'login'])->name('sms.login.post');
    });
}

// Staff pages.
Route::middleware(config('sms.middleware', ['web', 'sms.auth']))->prefix($prefix)->name('sms.')->group(function () {
    Route::get('/', [InboxController::class, 'index'])->name('inbox');
    Route::get('c/{conversation}', [InboxController::class, 'show'])->name('conversation');
    Route::post('c/{conversation}/send', [InboxController::class, 'send'])->name('conversation.send');
    Route::post('c/{conversation}/action', [InboxController::class, 'action'])->name('conversation.action');
    Route::post('simulate-inbound', [InboxController::class, 'simulate'])->name('simulate');

    Route::get('send', [SendController::class, 'single'])->name('send');
    Route::post('send', [SendController::class, 'sendSingle'])->name('send.post');
    Route::get('send/bulk', [SendController::class, 'bulk'])->name('bulk');
    Route::post('send/bulk', [SendController::class, 'bulkPost'])->name('bulk.post');

    Route::get('templates', [TemplateController::class, 'index'])->name('templates');
    Route::get('templates/new', [TemplateController::class, 'create'])->name('templates.create');
    Route::get('templates/{template}', [TemplateController::class, 'edit'])->name('templates.edit');
    Route::post('templates/{template}', [TemplateController::class, 'update'])->name('templates.update');

    Route::get('automations', [AdminController::class, 'automations'])->name('automations');
    Route::post('automations', [AdminController::class, 'automationsUpdate'])->name('automations.update');
    Route::get('logs', [AdminController::class, 'logs'])->name('logs');
    Route::post('logs/retry', [AdminController::class, 'retry'])->name('logs.retry');
    Route::get('logs/export.csv', [AdminController::class, 'csv'])->name('logs.csv');
    Route::get('dashboard', [AdminController::class, 'dashboard'])->name('dashboard');
    Route::get('settings', [AdminController::class, 'settings'])->name('settings');
    Route::post('settings', [AdminController::class, 'settingsUpdate'])->name('settings.update');

    Route::post('logout', [AuthController::class, 'logout'])->name('logout');
});

// Called by Twilio and other systems: no session, no CSRF.
Route::prefix($prefix)->name('sms.')->group(function () {
    Route::post('webhooks/twilio/inbound', [WebhookController::class, 'inbound'])->middleware(VerifyTwilioSignature::class)->name('webhooks.inbound');
    Route::post('webhooks/twilio/status', [WebhookController::class, 'status'])->middleware(VerifyTwilioSignature::class)->name('webhooks.status');
    Route::post('api/rx-status', [WebhookController::class, 'rxStatus'])->middleware(VerifyPmpToken::class)->name('api.rx-status');
});
