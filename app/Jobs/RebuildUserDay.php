<?php

namespace App\Jobs;

use App\DataTransferObjects\PreviousSequenceBooking;
use App\Models\Activity;
use App\Models\Entry;
use App\Models\EntrySuggestion;
use App\Models\Event;
use App\Queries\PreviousBookingsOfSequences;
use App\Services\ActivityProjector;
use App\Services\SuggestionProjector;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\DatabaseManager;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;

class RebuildUserDay implements ShouldBeUnique, ShouldQueue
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

    public function handle(ActivityProjector $activityProjector, SuggestionProjector $suggestionProjector, DatabaseManager $db): void
    {
        $day = Carbon::parse($this->date, config('timatic.preferred_timezone'))->startOfDay();

        $events = Event::query()
            ->with('eventType')
            ->where('user_id', $this->userId)
            ->where('ended_at', '>=', $day)
            ->where('ended_at', '<', $day->copy()->addDay())
            ->get();

        $entries = Entry::query()
            ->where('user_id', $this->userId)
            ->where('started_at', '<', $day->copy()->addDay())
            ->where('ended_at', '>', $day)
            ->get();

        $dismissedSuggestions = EntrySuggestion::onlyTrashed()
            ->whereDoesntHave('entry')
            ->where('user_id', $this->userId)
            ->where('date', $day->toDateString())
            ->get();

        $existingSuggestions = EntrySuggestion::query()
            ->whereDoesntHave('entry')
            ->where('user_id', $this->userId)
            ->where('date', $day->toDateString())
            ->orderBy('id')
            ->get();

        $activities = $activityProjector->project($events, $entries, $this->previousSequenceBookings($events));
        $rebuiltSuggestions = $suggestionProjector->project($activities, $dismissedSuggestions, $day);

        $db->transaction(function () use ($activities, $rebuiltSuggestions, $existingSuggestions, $day) {
            $this->replaceActivities($activities, $day);

            // A similar existing suggestion keeps its id, so a client that loaded it can still book it
            foreach ($rebuiltSuggestions as $rebuiltSuggestion) {
                $similarIndex = $existingSuggestions->search(fn (EntrySuggestion $existing) => $existing->isSimilarTo($rebuiltSuggestion));

                if ($similarIndex === false) {
                    $this->insertSuggestion($rebuiltSuggestion);
                } else {
                    /** @var EntrySuggestion $existingSuggestion */
                    $existingSuggestion = $existingSuggestions->pull($similarIndex);
                    $this->updateSuggestion($existingSuggestion, $rebuiltSuggestion);
                }
            }

            EntrySuggestion::query()->whereKey($existingSuggestions->modelKeys())->forceDelete();
        });
    }

    /**
     * @param  Collection<int, Event>  $events
     * @return Collection<int, PreviousSequenceBooking>
     */
    private function previousSequenceBookings(Collection $events): Collection
    {
        $eventsWithoutMapping = $events
            ->filter(fn (Event $event) => $event->customer_id === null || $event->budget_id === null)
            ->filter(fn (Event $event) => $event->external_id !== null);

        if ($eventsWithoutMapping->isEmpty()) {
            return new Collection;
        }

        return PreviousBookingsOfSequences::query($this->userId, $eventsWithoutMapping)
            ->get()
            ->map(fn (Entry $entry) => new PreviousSequenceBooking(
                sourceId: $entry->getAttribute('source_id'),
                externalId: $entry->getAttribute('external_id'),
                customerId: $entry->customer_id,
                budgetId: $entry->budget_id,
                isInternal: $entry->is_internal,
                startedAt: $entry->started_at,
            ))
            ->toBase();
    }

    /**
     * @param  Collection<int, Activity>  $activities
     */
    private function replaceActivities(Collection $activities, CarbonInterface $day): void
    {
        Activity::query()
            ->where('user_id', $this->userId)
            ->where('ended_at', '>=', $day)
            ->where('ended_at', '<', $day->copy()->addDay())
            ->delete();

        $activities->each(function (Activity $activity) {
            $activity->save();
            $activity->events()->sync($activity->events->pluck('id'));
        });
    }

    private function insertSuggestion(EntrySuggestion $rebuiltSuggestion): void
    {
        $rebuiltSuggestion->save();

        Activity::query()->whereKey($rebuiltSuggestion->activities->pluck('id'))
            ->update(['entry_suggestion_id' => $rebuiltSuggestion->id]);
    }

    private function updateSuggestion(EntrySuggestion $existingSuggestion, EntrySuggestion $rebuiltSuggestion): void
    {
        $existingSuggestion->forceFill($rebuiltSuggestion->getAttributes())->save();

        Activity::query()->whereKey($rebuiltSuggestion->activities->pluck('id'))
            ->update(['entry_suggestion_id' => $existingSuggestion->id]);
    }
}
