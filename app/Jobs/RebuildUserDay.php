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
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;

class RebuildUserDay implements ShouldBeUniqueUntilProcessing, ShouldQueue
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

        $activities = $activityProjector->project($events, $entries, $this->previousSequenceBookings($events));
        $suggestions = $suggestionProjector->project($activities, $dismissedSuggestions, $day);

        $db->transaction(function () use ($activities, $suggestions, $day, $db) {
            $this->deleteProjectedState($day);
            $this->saveProjectedState($activities, $suggestions, $db);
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

    private function deleteProjectedState(CarbonInterface $day): void
    {
        EntrySuggestion::query()
            ->where('user_id', $this->userId)
            ->where('date', $day->toDateString())
            ->whereDoesntHave('entry', fn (Builder $query) => $query->withTrashed())
            ->whereNull('deleted_at')
            ->forceDelete();

        Activity::query()
            ->whereDoesntHave('entrySuggestion', fn ($query) => $query->withTrashed()->has('entry'))
            ->where('user_id', $this->userId)
            ->where('ended_at', '>=', $day)
            ->where('ended_at', '<', $day->copy()->addDay())
            ->delete();
    }

    /**
     * @param  Collection<int, Activity>  $activities
     * @param  Collection<int, EntrySuggestion>  $suggestions
     */
    private function saveProjectedState(Collection $activities, Collection $suggestions, DatabaseManager $db): void
    {
        $activities->each(function (Activity $activity) {
            $activity->save();
            $activity->events()->sync($activity->events->pluck('id'));
        });

        $suggestions->each(function (EntrySuggestion $suggestion) use ($db) {
            $suggestion->save();
            Activity::whereKey($suggestion->activities->pluck('id'))
                ->update(['entry_suggestion_id' => $suggestion->id]);

            // Kept on the suggestion so a booking still teaches its sequence after the events are pruned.
            $db->table('entry_suggestion_sequences')->insert($suggestion->activities
                ->flatMap(fn (Activity $activity) => $activity->events)
                ->filter(fn (Event $event) => $event->external_id !== null)
                ->map(fn (Event $event) => [
                    'entry_suggestion_id' => $suggestion->id,
                    'source_id' => $event->source_id,
                    'external_id' => $event->external_id,
                ])
                ->unique()
                ->values()
                ->all());
        });
    }
}
