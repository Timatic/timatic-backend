<?php

use App\Http\Middleware\EncapsulateRequestBodyWithData;
use App\Http\Middleware\ImpersonateUsers;
use App\Models\Event;
use Illuminate\Support\Facades\Route;
use Timatic\GoogleCalendar\Http\Controllers\StoreMeetCallController;

Route::middleware(['api', 'auth:api', EncapsulateRequestBodyWithData::class, ImpersonateUsers::class])->group(function () {
    Route::post('events/google-meet', StoreMeetCallController::class)
        ->can('create', Event::class)
        ->name('events.google-meet.store');
});
