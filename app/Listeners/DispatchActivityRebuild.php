<?php

namespace App\Listeners;

use App\Events\EventCreated;
use App\Events\EventDeleted;
use App\Jobs\RebuildActivities;

class DispatchActivityRebuild
{
    public function handle(EventCreated|EventDeleted $changed): void
    {
        $event = $changed->getEvent();
        $start = $event->started_at ?? $event->ended_at->copy()->subMinutes(15);

        for ($date = $start->copy()->startOfDay(); $date->lessThanOrEqualTo($event->ended_at); $date = $date->addDay()) {
            RebuildActivities::dispatch((int) $event->user_id, $date->toDateString())->afterCommit();
        }
    }
}
