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

        // Activities of an accepted suggestion stay: the entry blocks their period, so they are never rebuilt
        $existingActivities = Activity::query()
            ->with('events:id')
            ->whereDoesntHave('entrySuggestion', fn ($query) => $query->withTrashed()->has('entry'))
            ->where('user_id', $this->userId)
            ->where('ended_at', '>=', $day)
            ->where('ended_at', '<', $day->copy()->addDay())
            ->orderBy('started_at')
            ->get();

        $rebuiltActivities = $activityProjector->project($events, $entries, $this->previousSequenceBookings($events));
        $rebuiltSuggestions = $suggestionProjector->project($rebuiltActivities, $dismissedSuggestions, $day);

        $db->transaction(function () use ($rebuiltActivities, $existingActivities, $rebuiltSuggestions, $existingSuggestions) {
            $this->reuseActivitiesWithSameEvents($rebuiltActivities, $existingActivities);
            $this->saveSuggestions($rebuiltSuggestions, $existingSuggestions);
            $this->saveActivities($rebuiltActivities);

            // What is left of the existing state has no rebuilt counterpart
            Activity::query()->whereKey($existingActivities->modelKeys())->delete();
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
     * Takes every reused activity out of $existingActivities.
     *
     * @param  Collection<int, Activity>  $rebuiltActivities
     * @param  Collection<int, Activity>  $existingActivities
     */
    private function reuseActivitiesWithSameEvents(Collection $rebuiltActivities, Collection $existingActivities): void
    {
        foreach ($rebuiltActivities->sortBy('started_at') as $rebuiltActivity) {
            $sameIndex = $existingActivities->search(fn (Activity $existing) => $this->hasSameEvents($existing, $rebuiltActivity));

            if ($sameIndex !== false) {
                /** @var Activity $existingActivity */
                $existingActivity = $existingActivities->pull($sameIndex);
                $this->takeOverRow($rebuiltActivity, $existingActivity);
            }

            $rebuiltActivity->entry_suggestion_id = null;
        }
    }

    /**
     * A similar existing suggestion keeps its id, so a client that loaded it can still book it.
     * Takes every reused suggestion out of $existingSuggestions.
     *
     * @param  Collection<int, EntrySuggestion>  $rebuiltSuggestions
     * @param  Collection<int, EntrySuggestion>  $existingSuggestions
     */
    private function saveSuggestions(Collection $rebuiltSuggestions, Collection $existingSuggestions): void
    {
        foreach ($rebuiltSuggestions as $rebuiltSuggestion) {
            $similarIndex = $existingSuggestions->search(fn (EntrySuggestion $existing) => $existing->isSimilarTo($rebuiltSuggestion));

            if ($similarIndex === false) {
                $rebuiltSuggestion->save();
                $savedSuggestion = $rebuiltSuggestion;
            } else {
                /** @var EntrySuggestion $savedSuggestion */
                $savedSuggestion = $existingSuggestions->pull($similarIndex);
                $savedSuggestion->forceFill($rebuiltSuggestion->getAttributes())->save();
            }

            $rebuiltSuggestion->activities->each(fn (Activity $activity) => $activity->entry_suggestion_id = $savedSuggestion->id);
        }
    }

    /**
     * save() only writes changed columns, so an unchanged activity costs no write.
     *
     * @param  Collection<int, Activity>  $activities
     */
    private function saveActivities(Collection $activities): void
    {
        $activities->each(function (Activity $activity) {
            $activity->save();

            if ($activity->wasRecentlyCreated) {
                $activity->events()->sync($activity->events->pluck('id'));
            }
        });
    }

    private function hasSameEvents(Activity $existing, Activity $rebuilt): bool
    {
        return $existing->events->pluck('id')->sort()->values()->all() === $rebuilt->events->pluck('id')->sort()->values()->all();
    }

    /**
     * The rebuilt activity becomes an update of the existing row, so only what changed is written.
     */
    private function takeOverRow(Activity $rebuilt, Activity $existing): void
    {
        $rebuiltAttributes = $rebuilt->getAttributes();

        $rebuilt->setRawAttributes($existing->getAttributes(), sync: true);
        $rebuilt->exists = true;
        $rebuilt->forceFill($rebuiltAttributes);
    }
}
