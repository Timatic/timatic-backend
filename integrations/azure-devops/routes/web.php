<?php

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;
use Timatic\AzureDevOps\Http\Controllers\WebhookController;

Route::middleware('web')->group(function () {
    Route::post('integrations/azure-devops/webhook/{integration}', WebhookController::class)
        ->withoutMiddleware(PreventRequestForgery::class)
        ->name('azure-devops.webhook');
});
