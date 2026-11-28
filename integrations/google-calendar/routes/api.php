<?php

use App\Http\Middleware\EncapsulateRequestBodyWithData;
use App\Http\Middleware\ImpersonateUsers;
use App\Models\Event;
use Illuminate\Support\Facades\Route;
use Timatic\GoogleCalendar\Http\Controllers\StoreMeetCallController;

/*
 * The browser extension knows that its user sat in a Meet call and for how long, the calendar knows
 * what that call was about. So a call comes in here, not at the plain events endpoint, and becomes
 * an event once the calendar has been asked.
 */
Route::middleware(['api', 'auth:api', EncapsulateRequestBodyWithData::class, ImpersonateUsers::class])->group(function () {
    Route::post('events/google-meet', StoreMeetCallController::class)
        ->can('create', Event::class)
        ->name('events.google-meet.store');
});
