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

        $activities = $activityProjector->project($events, $entries, $this->previousSequenceBookings($events));
        $suggestions = $suggestionProjector->project($activities, $dismissedSuggestions, $day);

        $db->transaction(function () use ($activities, $suggestions, $day) {
            $suggestions = $this->keepIdsOfOpenSuggestions($suggestions, $day);
            $this->deleteProjectedState($day, $suggestions);
            $this->saveProjectedState($activities, $suggestions);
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
     * An open suggestion projected again keeps its id, so a client that loaded it can still book it.
     * Suggestions sharing a key are paired in projection order.
     *
     * @param  Collection<int, EntrySuggestion>  $suggestions
     * @return Collection<int, EntrySuggestion>
     */
    private function keepIdsOfOpenSuggestions(Collection $suggestions, CarbonInterface $day): Collection
    {
        $openSuggestions = EntrySuggestion::query()
            ->where('user_id', $this->userId)
            ->where('date', $day->toDateString())
            ->whereDoesntHave('entry')
            ->orderBy('id')
            ->get();

        return $suggestions->map(function (EntrySuggestion $suggestion) use ($openSuggestions) {
            $index = $openSuggestions->search(fn (EntrySuggestion $open) => $open->hasSameKeyAs($suggestion));

            if ($index === false) {
                return $suggestion;
            }

            /** @var EntrySuggestion $openSuggestion */
            $openSuggestion = $openSuggestions->pull($index);

            return $openSuggestion
                ->forceFill($suggestion->getAttributes())
                ->setRelation('activities', $suggestion->activities);
        });
    }

    /**
     * @param  Collection<int, EntrySuggestion>  $keptSuggestions
     */
    private function deleteProjectedState(CarbonInterface $day, Collection $keptSuggestions): void
    {
        EntrySuggestion::query()
            ->where('user_id', $this->userId)
            ->where('date', $day->toDateString())
            ->whereDoesntHave('entry')
            ->whereNull('deleted_at')
            ->whereKeyNot($keptSuggestions->pluck('id')->filter()->all())
            ->forceDelete();

        Activity::query()
            ->where('user_id', $this->userId)
            ->where('ended_at', '>=', $day)
            ->where('ended_at', '<', $day->copy()->addDay())
            ->delete();
    }

    /**
     * @param  Collection<int, Activity>  $activities
     * @param  Collection<int, EntrySuggestion>  $suggestions
     */
    private function saveProjectedState(Collection $activities, Collection $suggestions): void
    {
        $activities->each(function (Activity $activity) {
            $activity->save();
            $activity->events()->sync($activity->events->pluck('id'));
        });

        $suggestions->each(function (EntrySuggestion $suggestion) {
            $suggestion->save();
            Activity::whereKey($suggestion->activities->pluck('id'))
                ->update(['entry_suggestion_id' => $suggestion->id]);
        });
    }
}
