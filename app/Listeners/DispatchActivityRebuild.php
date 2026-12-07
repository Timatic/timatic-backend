<?php

namespace App\Listeners;

use App\Events\EntryDeleted;
use App\Events\EntrySaved;
use App\Events\EventCreated;
use App\Jobs\RebuildUserDay;
use Carbon\CarbonInterface;

class DispatchActivityRebuild
{
    /**
     * The delay lets a burst of events collapse into one rebuild that reads them all.
     */
    private const int REBUILD_DELAY_SECONDS = 60;

    public function handle(EventCreated|EntrySaved|EntryDeleted $changed): void
    {
        if ($changed instanceof EventCreated) {
            $event = $changed->getEvent();
            $this->dispatchRebuilds((int) $event->user_id, $event->started_at ?? $event->ended_at->copy()->subMinutes(15), $event->ended_at);

            return;
        }

        $entry = $changed->getEntry();
        $this->dispatchRebuilds((int) $entry->user_id, $entry->started_at, $entry->ended_at);

        if ($entry->wasChanged(['started_at', 'ended_at'])) {
            $this->dispatchRebuilds((int) $entry->user_id, $entry->getOriginal('started_at'), $entry->getOriginal('ended_at'));
        }
    }

    private function dispatchRebuilds(int $userId, ?CarbonInterface $start, ?CarbonInterface $end): void
    {
        // An entry without a user or times touches no user-day
        if ($userId === 0 || $start === null || $end === null) {
            return;
        }

        for ($date = $start->copy()->startOfDay(); $date->lessThanOrEqualTo($end); $date = $date->addDay()) {
            RebuildUserDay::dispatch($userId, $date->toDateString())->delay(self::REBUILD_DELAY_SECONDS);
        }
    }
}
