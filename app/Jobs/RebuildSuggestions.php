<?php

namespace App\Jobs;

use App\Models\Activity;
use App\Models\Entry;
use App\Models\EntrySuggestion;
use App\Models\Event;
use App\Models\SuggestionBlock;
use App\Queries\PreviousBookingsOfSequences;
use App\Services\EventAttribution;
use App\Services\PlannedSuggestionBlockProjector;
use App\Services\SuggestionBlockProjector;
use App\Services\SuggestionProjector;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\DatabaseManager;
use Illuminate\Foundation\Queue\Queueable;

class RebuildSuggestions implements ShouldBeUniqueUntilProcessing, ShouldQueue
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

    public function handle(
        SuggestionBlockProjector $blockProjector,
        PlannedSuggestionBlockProjector $plannedBlockProjector,
        SuggestionProjector $suggestionProjector,
        DatabaseManager $db,
    ): void {
        $day = Carbon::parse($this->date, config('timatic.preferred_timezone'))->startOfDay();
        $nextDay = $day->copy()->addDay();

        [$plannedEvents, $observedEvents] = Event::query()
            ->with('eventType')
            ->where('user_id', $this->userId)
            ->where('ended_at', '>=', $day)
            ->where('ended_at', '<', $nextDay)
            ->get()
            ->partition(fn (Event $event) => $event->eventType?->is_planned === true)
            ->all();

        $activities = Activity::query()
            ->with('events')
            ->where('user_id', $this->userId)
            ->where('ended_at', '>=', $day)
            ->where('ended_at', '<', $nextDay)
            ->get();

        $entries = Entry::query()
            ->with('entrySuggestion.suggestionBlocks.events')
            ->where('user_id', $this->userId)
            ->where('started_at', '<', $nextDay)
            ->where('ended_at', '>', $day)
            ->get();

        $dismissedSuggestions = EntrySuggestion::onlyTrashed()
            ->whereDoesntHave('entry')
            ->where('user_id', $this->userId)
            ->where('date', $day->toDateString())
            ->get();

        $attribution = new EventAttribution($plannedEvents, PreviousBookingsOfSequences::bookings($this->userId, $plannedEvents));
        $blocks = $blockProjector->project($activities, $entries)
            ->concat($plannedBlockProjector->project($plannedEvents, $observedEvents, $activities, $entries, $attribution));
        $suggestions = $suggestionProjector->project($blocks, $dismissedSuggestions, $day);

        $db->transaction(function () use ($suggestions, $day) {
            EntrySuggestion::query()
                ->where('user_id', $this->userId)
                ->where('date', $day->toDateString())
                ->whereDoesntHave('entry')
                ->whereNull('deleted_at')
                ->forceDelete();

            $suggestions->each(function (EntrySuggestion $suggestion) {
                $suggestion->save();
                $suggestion->suggestionBlocks->each(function (SuggestionBlock $block) use ($suggestion) {
                    $block->entry_suggestion_id = $suggestion->id;
                    $block->save();
                    $block->events()->sync($block->events->pluck('id'));
                });
            });
        });
    }
}
