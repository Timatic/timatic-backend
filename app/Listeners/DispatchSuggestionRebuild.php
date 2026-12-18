<?php

namespace App\Listeners;

use App\Events\ActivitiesRebuilt;
use App\Events\EntryDeleted;
use App\Events\EntrySaved;
use App\Jobs\RebuildSuggestions;
use Carbon\CarbonInterface;

class DispatchSuggestionRebuild
{
    /**
     * The delay lets a burst of changes collapse into one rebuild that reads them all.
     */
    private const int REBUILD_DELAY_SECONDS = 60;

    public function handle(ActivitiesRebuilt|EntrySaved|EntryDeleted $changed): void
    {
        if ($changed instanceof ActivitiesRebuilt) {
            RebuildSuggestions::dispatch($changed->userId, $changed->date)->delay(self::REBUILD_DELAY_SECONDS);

            return;
        }

        $entry = $changed->getEntry();
        $this->dispatchRebuilds((int) $entry->user_id, $entry->started_at, $entry->ended_at);

        if ($entry->wasChanged(['started_at', 'ended_at'])) {
            $this->dispatchRebuilds((int) $entry->user_id, $entry->getOriginal('started_at'), $entry->getOriginal('ended_at'));
        }
    }

    private function dispatchRebuilds(int $userId, CarbonInterface $start, CarbonInterface $end): void
    {
        for ($date = $start->copy()->startOfDay(); $date->lessThanOrEqualTo($end); $date = $date->addDay()) {
            RebuildSuggestions::dispatch($userId, $date->toDateString())->delay(self::REBUILD_DELAY_SECONDS);
        }
    }
}
