<?php

namespace App\Jobs;

use App\Events\ActivitiesRebuilt;
use App\Models\Activity;
use App\Models\Event;
use App\Queries\PreviousBookingsOfSequences;
use App\Services\ActivityProjector;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\DatabaseManager;
use Illuminate\Foundation\Queue\Queueable;

class RebuildActivities implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $userId,
        public readonly string $date,
    ) {}

    public function uniqueId(): string
    {
        return $this->userId.':'.$this->date;
    }

    public function handle(ActivityProjector $activityProjector, DatabaseManager $db): void
    {
        $day = Carbon::parse($this->date, config('timatic.preferred_timezone'))->startOfDay();
        $nextDay = $day->copy()->addDay();

        $events = Event::query()
            ->with('eventType')
            ->where('user_id', $this->userId)
            ->where('ended_at', '>=', $day)
            ->where('ended_at', '<', $nextDay)
            ->get();

        $activities = $activityProjector->project($events, PreviousBookingsOfSequences::bookings($this->userId, $events));

        $db->transaction(function () use ($activities, $day, $nextDay) {
            Activity::query()
                ->where('user_id', $this->userId)
                ->where('ended_at', '>=', $day)
                ->where('ended_at', '<', $nextDay)
                ->delete();

            $activities->each(function (Activity $activity) {
                $activity->save();
                $activity->events()->sync($activity->events->pluck('id'));
            });
        });

        ActivitiesRebuilt::dispatch($this->userId, $this->date);
    }
}
