<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('suggestions:remind')
    ->weekly()->mondays()->at('10:00')
    ->onOneServer();

Schedule::command('budget:balance-notification')
    ->monthly()->at('08:00')
    ->onOneServer();

Schedule::command('model:prune')
    ->daily()->at('03:00')
    ->onOneServer();

// Before anything bills the previous month, which reads the closed snapshot
Schedule::command('active-users:close-month')
    ->monthlyOn(1, '00:15')
    ->timezone(config()->string('timatic.preferred_timezone'))
    ->onOneServer();
